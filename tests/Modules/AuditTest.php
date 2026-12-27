<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests for the audit module's per-school settings lookups.
 */
class AuditTest extends FlightPathTestCase {

  const SCHOOL_ID = 987;
  const TEST_STUDENT_CWID = 'TEST-AUDIT-918273';

  const OTHER_STUDENT_CWID = 'TEST-AUDIT-OTHER-564738';

  protected function tearDown(): void {
    variable_set("audit_approval_types~~school_" . self::SCHOOL_ID, "");
    variable_set("school_override__audit_approval_types~~school_" . self::SCHOOL_ID, "");
    db_query('DELETE FROM audit_approvals WHERE student_cwid IN (?, ?)', array(self::TEST_STUDENT_CWID, self::OTHER_STUDENT_CWID));
    db_query('DELETE FROM advising_comments WHERE student_cwid IN (?, ?)', array(self::TEST_STUDENT_CWID, self::OTHER_STUDENT_CWID));
    unset($_SESSION['fp_form_errors']);
    unset($GLOBALS['fp_set_title']);
    parent::tearDown();
  }

  /**
   * Makes the current user a faculty member with the given permissions.
   *
   * @param array $permissions
   *   Permission names, in addition to access_logged_in_content.
   */
  private function becomeFaculty(array $permissions): void {
    global $user;
    $user->uid = 987656;
    $user->cwid = 'TEST-AUDIT-FACULTY';
    $user->is_student = FALSE;
    $user->is_faculty = TRUE;
    $user->permissions = array_merge(array('access_logged_in_content'), $permissions);
  }

  /**
   * Returns an approval type which is defined for the test student's school.
   *
   * @return string
   */
  private function getDefinedApprovalType(): string {
    $types = audit_get_approval_types(db_get_school_id_for_student_cwid(self::TEST_STUDENT_CWID));
    $this->assertNotEmpty($types);

    return (string) array_key_first($types);
  }

  /**
   * Counts the audit comments saved for a student.
   *
   * @param string $student_cwid
   *
   * @return int
   */
  private function countAuditComments(string $student_cwid): int {
    return intval(db_result(db_query("SELECT COUNT(*) FROM advising_comments WHERE student_cwid = ? AND access_type = 'audit private'", array($student_cwid))));
  }

  /**
   * The comment form carries the student and faculty ids as server-side
   * "value" elements, so form_basic_validate() refuses a submission which
   * changes either of them.
   */
  public function testCommentFormRefusesChangedStudentOrFacultyCwid(): void {
    $form = audit_comment_form(self::TEST_STUDENT_CWID, 'FAC-RENDERED');

    $this->assertSame('value', $form['student_cwid']['type']);
    $this->assertSame('value', $form['faculty_cwid']['type']);

    // Unchanged values pass.
    unset($_SESSION['fp_form_errors']);
    form_basic_validate($form, array('values' => array('student_cwid' => self::TEST_STUDENT_CWID, 'faculty_cwid' => 'FAC-RENDERED', 'comment' => 'x')));
    $this->assertFalse(form_has_errors());

    // A changed student id, or a changed faculty id, is refused.
    form_basic_validate($form, array('values' => array('student_cwid' => self::OTHER_STUDENT_CWID, 'faculty_cwid' => 'FAC-RENDERED', 'comment' => 'x')));
    $this->assertTrue(form_has_errors());

    unset($_SESSION['fp_form_errors']);
    form_basic_validate($form, array('values' => array('student_cwid' => self::TEST_STUDENT_CWID, 'faculty_cwid' => 'FAC-SOMEONE-ELSE', 'comment' => 'x')));
    $this->assertTrue(form_has_errors());
  }

  /**
   * The submit handler saves the comment under the ids the form was rendered
   * with (never the submitted copies), and re-checks that the user may access
   * that student's audit.
   */
  public function testCommentSubmitUsesRenderedIdsAndChecksAccess(): void {
    $this->becomeFaculty(array('view_student_audits', 'view_any_advising_session'));

    $form = audit_comment_form(self::TEST_STUDENT_CWID, 'FAC-RENDERED');
    $form_state = array('values' => array(
      'student_cwid' => ' ' . self::OTHER_STUDENT_CWID,
      'faculty_cwid' => 'FAC-SOMEONE-ELSE',
      'comment' => 'A PHPUnit audit comment',
    ));

    audit_comment_form_submit($form, $form_state);

    $this->assertSame(1, $this->countAuditComments(self::TEST_STUDENT_CWID));
    $this->assertSame(0, $this->countAuditComments(self::OTHER_STUDENT_CWID));
    $this->assertSame('FAC-RENDERED', (string) db_result(db_query("SELECT faculty_cwid FROM advising_comments WHERE student_cwid = ?", array(self::TEST_STUDENT_CWID))));

    // Without access to the student's audit, nothing is saved.
    $this->becomeFaculty(array('view_any_advising_session'));
    $this->assertFalse(audit_comment_form_submit($form, $form_state));
    $this->assertSame(1, $this->countAuditComments(self::TEST_STUDENT_CWID));
  }

  /**
   * The approval type and value are filled in by JavaScript, so the submit
   * handler only accepts a defined type and one of the approval options.  This
   * keeps arbitrary text (such as HTML) out of audit_approvals.
   */
  public function testApprovalSubmitAcceptsOnlyDefinedTypesAndOptions(): void {
    $this->becomeFaculty(array('view_student_audits', 'view_any_advising_session', 'edit_audit_approvals'));
    $type = $this->getDefinedApprovalType();

    $submit = function ($approval_type, $approval_value) {
      return audit_hidden_approval_form_submit(array(), array('values' => array(
        'approval_student_cwid' => self::TEST_STUDENT_CWID,
        'approval_type' => $approval_type,
        'approval_value' => $approval_value,
        'approval_comment' => '',
      )));
    };

    $this->assertFalse($submit($type, '<script>alert(1)</script>'));
    $this->assertFalse($submit('<b>not_a_type</b>', 'complete'));
    $this->assertFalse($submit($type, array('complete')));
    $this->assertFalse(audit_get_approval_record(self::TEST_STUDENT_CWID, $type));
    $this->assertSame(0, $this->countAuditComments(self::TEST_STUDENT_CWID));

    // A defined type with a real option is saved, along with its automated comment.
    $submit($type, 'complete');
    $record = audit_get_approval_record(self::TEST_STUDENT_CWID, $type);
    $this->assertSame('complete', $record['approval_value']);
    $this->assertSame('TEST-AUDIT-FACULTY', $record['faculty_cwid']);
    $this->assertSame(1, $this->countAuditComments(self::TEST_STUDENT_CWID));
  }

  /**
   * The edit-approval popup takes the approval type and student from the URL,
   * so its access callback checks the permission, access to that student's
   * audit, and that the type is defined.
   */
  public function testEditApprovalPopupAccessChecksPermissionStudentAndType(): void {
    $type = $this->getDefinedApprovalType();

    $this->becomeFaculty(array('view_student_audits', 'view_any_advising_session'));
    $this->assertFalse(audit_can_edit_approval($type, self::TEST_STUDENT_CWID));

    $this->becomeFaculty(array('edit_audit_approvals'));
    $this->assertFalse(audit_can_edit_approval($type, self::TEST_STUDENT_CWID));

    $this->becomeFaculty(array('edit_audit_approvals', 'view_student_audits', 'view_any_advising_session'));
    $this->assertTrue(audit_can_edit_approval($type, self::TEST_STUDENT_CWID));
    $this->assertFalse(audit_can_edit_approval('<img src=x>', self::TEST_STUDENT_CWID));
    $this->assertFalse(audit_can_edit_approval($type, ''));
    $this->assertFalse(audit_can_edit_approval('', self::TEST_STUDENT_CWID));
  }

  /**
   * Values from the popup's URL are escaped in the title, the label and the
   * onSubmit attribute (which render.inc writes inside single quotes).
   */
  public function testEditApprovalPopupEscapesUrlValues(): void {
    $type = "x'\"><b>type";
    $student = "<img src=x onerror=alert(1)>'";

    $form = audit_popup_edit_approval_form($type, $student);

    $onsubmit = $form['#attributes']['onSubmit'];
    $this->assertStringNotContainsString("'", $onsubmit);
    $this->assertStringNotContainsString('<', $onsubmit);
    $this->assertStringNotContainsString('&', $onsubmit);
    $this->assertStringStartsWith('return auditPopupEditApprovalFormSubmit("', $onsubmit);

    $this->assertStringNotContainsString('<img', (string) $GLOBALS['fp_set_title']);
    $this->assertStringNotContainsString('<b>type', $form['approval']['label']);
  }

  public function testApprovalTypesUseOverriddenSchoolValue(): void {
    variable_set("audit_approval_types~~school_" . self::SCHOOL_ID, "custom_x ~ Custom School Approval");
    variable_set("school_override__audit_approval_types~~school_" . self::SCHOOL_ID, "yes");

    $types = audit_get_approval_types(self::SCHOOL_ID);
    $this->assertSame(array('custom_x'), array_keys($types));
    $this->assertSame('Custom School Approval', $types['custom_x']['title']);
  }

  public function testApprovalTypesFallBackToDefaultWithoutOverride(): void {
    variable_set("audit_approval_types~~school_" . self::SCHOOL_ID, "custom_x ~ Custom School Approval");
    variable_set("school_override__audit_approval_types~~school_" . self::SCHOOL_ID, "no");

    $types = audit_get_approval_types(self::SCHOOL_ID);
    $this->assertArrayNotHasKey('custom_x', $types);
  }

  /**
   * Ensures a school-specific approval definition retains its optional
   * explanation, which is shown alongside the approval title in the workflow.
   */
  public function testApprovalTypesRetainOptionalDescriptions(): void {
    variable_set("audit_approval_types~~school_" . self::SCHOOL_ID, "custom_x ~ Custom School Approval ~ Complete the local review\nblank_row ~ BLANK");
    variable_set("school_override__audit_approval_types~~school_" . self::SCHOOL_ID, "yes");

    $types = audit_get_approval_types(self::SCHOOL_ID);

    $this->assertSame('Custom School Approval', $types['custom_x']['title']);
    $this->assertSame('Complete the local review', $types['custom_x']['description']);
    $this->assertSame('BLANK', $types['blank_row']['title']);
  }

  /**
   * Verifies approval lookup isolates each student's record and approval type,
   * preventing an unrelated completion status from appearing in the popup.
   */
  public function testApprovalRecordReturnsOnlyMatchingStudentAndType(): void {
    db_query(
      'INSERT INTO audit_approvals (student_cwid, uid, faculty_cwid, approval_type, approval_value, posted) VALUES (?, ?, ?, ?, ?, ?)',
      array(self::TEST_STUDENT_CWID, 1, 'FAC-1', 'coursework', 'complete', time())
    );
    db_query(
      'INSERT INTO audit_approvals (student_cwid, uid, faculty_cwid, approval_type, approval_value, posted) VALUES (?, ?, ?, ?, ?, ?)',
      array(self::TEST_STUDENT_CWID, 1, 'FAC-1', 'major_gpa', 'in_progress', time())
    );

    $record = audit_get_approval_record(self::TEST_STUDENT_CWID, 'coursework');

    $this->assertSame(self::TEST_STUDENT_CWID, $record['student_cwid']);
    $this->assertSame('coursework', $record['approval_type']);
    $this->assertSame('complete', $record['approval_value']);
    $this->assertFalse(audit_get_approval_record(self::TEST_STUDENT_CWID, 'graduation_gpa'));
  }

  /**
   * Confirms Audit navigation and the approval popup retain dedicated callbacks
   * and permissions for viewing, configuring, and editing approval records.
   */
  public function testMenuAndPermissionsDefineAuditCapabilities(): void {
    $items = audit_menu();
    $permissions = audit_perm();

    $this->assertSame('audit_display_audit', $items['audit']['page_callback']);
    $this->assertSame('audit_can_access_audit', $items['audit']['access_callback']);
    $this->assertSame(MENU_TYPE_TAB, $items['audit']['type']);
    $this->assertSame(array('administer_audit'), $items['admin/config/audit-settings']['access_arguments']);
    $this->assertSame(array('audit_popup_edit_approval_form', 'normal', 2, 3), $items['audit/popup-edit-approval/%/%']['page_arguments']);
    $this->assertTrue($items['audit/popup-edit-approval/%/%']['page_settings']['page_is_popup']);
    $this->assertSame('audit_can_edit_approval', $items['audit/popup-edit-approval/%/%']['access_callback']);
    $this->assertSame(array(2, 3), $items['audit/popup-edit-approval/%/%']['access_arguments']);
    $this->assertArrayHasKey('view_student_audits', $permissions);
    $this->assertArrayHasKey('edit_audit_approvals', $permissions);
  }

  /**
   * Ensures the fixed approval-state list retains each workflow option so an
   * approval can be marked complete, in progress, inapplicable, or unfinished.
   */
  public function testApprovalOptionsDefineCompleteWorkflowStates(): void {
    $this->assertSame(
      array(
        'not_complete' => 'Not Complete',
        'in_progress' => 'In Progress',
        'complete' => 'Complete',
        'not_applicable' => 'Not Applicable',
      ),
      audit_get_approval_options()
    );
  }

  /**
   * Verifies approval-type validation records an error for non-machine-readable
   * keys, preventing malformed settings from becoming persistent identifiers.
   */
  public function testSettingsValidationRejectsInvalidApprovalTypeKey(): void {
    $errorsExisted = array_key_exists('fp_form_errors', $_SESSION);
    $originalErrors = $_SESSION['fp_form_errors'] ?? NULL;
    $messagesExisted = array_key_exists('fp_messages', $_SESSION);
    $originalMessages = $_SESSION['fp_messages'] ?? NULL;
    try {
      $_SESSION['fp_form_errors'] = array();
      $_SESSION['fp_messages'] = array();
      audit_settings_form_validate(array(), array('values' => array(
        'audit_approval_types' => 'bad key ~ Bad Key',
      )));

      $this->assertTrue(form_has_errors());
      $this->assertSame('audit_approval_types', $_SESSION['fp_form_errors'][0]['name']);
      $this->assertStringContainsString('letters, numbers, and underscores', $_SESSION['fp_form_errors'][0]['msg']);
    }
    finally {
      if ($errorsExisted) $_SESSION['fp_form_errors'] = $originalErrors; else unset($_SESSION['fp_form_errors']);
      if ($messagesExisted) $_SESSION['fp_messages'] = $originalMessages; else unset($_SESSION['fp_messages']);
    }
  }

  /**
   * Confirms valid approval definitions do not create form errors, allowing
   * optional descriptions and blank separator lines in the configuration.
   */
  public function testSettingsValidationAcceptsValidApprovalTypeDefinitions(): void {
    $errorsExisted = array_key_exists('fp_form_errors', $_SESSION);
    $originalErrors = $_SESSION['fp_form_errors'] ?? NULL;
    try {
      $_SESSION['fp_form_errors'] = array();
      audit_settings_form_validate(array(), array('values' => array(
        'audit_approval_types' => "coursework ~ Coursework ~ Complete the required courses\n\nmajor_gpa ~ Major GPA",
      )));

      $this->assertFalse(form_has_errors());
    }
    finally {
      if ($errorsExisted) $_SESSION['fp_form_errors'] = $originalErrors; else unset($_SESSION['fp_form_errors']);
    }
  }
}