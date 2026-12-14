<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests for Alerts navigation, configuration, and session filtering.
 */
class AlertsTest extends FlightPathTestCase {

  private bool $tagsExisted;
  private mixed $originalTags;

  protected function setUp(): void {
    parent::setUp();

    if (!function_exists('alerts_menu')) {
      require_once __DIR__ . '/../../modules/alerts/alerts.module';
    }

    $this->tagsExisted = variable_exists('alerts_tags');
    $this->originalTags = variable_get('alerts_tags', '');
  }

  protected function tearDown(): void {
    if ($this->tagsExisted) {
      variable_set('alerts_tags', $this->originalTags);
    }
    else {
      variable_delete('alerts_tags');
    }

    unset($_SESSION['alerts_filter_status']);
    parent::tearDown();
  }

  /**
   * Confirms alert, activity, and administrative routes have the callbacks and
   * permissions that keep advisor workflows and system settings separated.
   */
  public function testMenuDefinesAlertAndAdministrationRoutes(): void {
    $items = alerts_menu();

    $this->assertSame('fp_render_form', $items['alerts']['page_callback']);
    $this->assertSame(array('alerts_advisees_alerts_form'), $items['alerts']['page_arguments']);
    $this->assertSame(array('view_advisee_alerts'), $items['alerts']['access_arguments']);
    $this->assertSame(MENU_TYPE_TAB, $items['alerts']['type']);
    $this->assertSame('alerts_display_advisee_activities_page', $items['advisee-activities']['page_callback']);
    $this->assertSame(array('can_view_advisee_activity_records'), $items['advisee-activities']['access_arguments']);
    $this->assertSame(array('administer_alerts'), $items['admin/config/alerts-settings']['access_arguments']);
  }

  /**
   * Ensures stored alert tags are presented in the setting field so staff can
   * safely review and maintain the classifications used when creating alerts.
   */
  public function testSettingsFormUsesStoredTags(): void {
    variable_set('alerts_tags', "Academics\nFinancial Aid");

    $form = alerts_settings_form();

    $this->assertSame('hidden', $form['school_id']['type']);
    $this->assertSame(0, $form['school_id']['value']);
    $this->assertSame('textarea', $form['alerts_tags']['type']);
    $this->assertSame("Academics\nFinancial Aid", $form['alerts_tags']['value']);
  }

  /**
   * Verifies the advisor-facing status filter is retained in the session after
   * submission, allowing the alerts listing to preserve the chosen view.
   */
  public function testAlertFilterSubmitStoresSelectedStatus(): void {
    $formState = array('values' => array('filter_status' => 'closed'));

    alerts_advisees_alerts_form_submit(array(), $formState);

    $this->assertSame('closed', $_SESSION['alerts_filter_status']);
  }

  /**
   * Confirms permission definitions include the distinct administration and
   * advisee-access capabilities used by alert routes and action controls.
   */
  public function testPermissionDefinesAdministrationAndAdviseeAccess(): void {
    $permissions = alerts_perm();

    $this->assertArrayHasKey('administer_alerts', $permissions);
    $this->assertArrayHasKey('view_advisee_alerts', $permissions);
    $this->assertArrayHasKey('can_edit_alerts', $permissions);
    $this->assertSame('Administer Alerts Settings', $permissions['administer_alerts']['title']);
  }

  /**
   * Confirms advisors who opted in to advisee alert emails are emailed only when a new
   * alert is saved, not when other new content (such as an activity record) is saved for
   * one of their advisees, and not when an existing alert is saved again.
   *
   * The advisor's account is disabled, so fp_mail() logs the attempt to watchdog and then
   * declines to deliver it, letting the test count emails without sending any.
   */
  public function testNewAlertEmailIsSentOnlyForNewAlerts(): void {
    if (!function_exists('user_set_setting')) {
      require_once __DIR__ . '/../../modules/user/user.module';
    }
    if (!function_exists('advise_get_advisors_for_student')) {
      require_once __DIR__ . '/../../modules/advise/advise.module';
    }

    $suffix = substr(sha1(uniqid('', TRUE)), 0, 10);
    $studentId = 'ALERTSTU' . $suffix;
    $facultyId = 'ALERTFAC' . $suffix;
    $email = 'alerts_' . $suffix . '@example.test';

    $emailsSettingExisted = variable_exists('alerts_global_emails_enabled');
    $originalEmailsSetting = variable_get('alerts_global_emails_enabled', '');
    variable_set('alerts_global_emails_enabled', 'yes');

    db_query('INSERT INTO users (user_name, cwid, email, is_faculty, is_disabled) VALUES (?, ?, ?, 1, 1)', array('alerts_' . $suffix, $facultyId, $email));
    $userId = intval(db_insert_id());
    db_query('INSERT INTO advisor_student (faculty_id, student_id) VALUES (?, ?)', array($facultyId, $studentId));
    $startWid = intval(db_result(db_query('SELECT MAX(wid) FROM watchdog')));

    try {
      user_set_setting($userId, 'advisee_alert_send_email', 'yes');
      unset($GLOBALS['fp_load_user'][$userId]);

      $countEmails = function () use ($startWid, $email) {
        return intval(db_result(db_query(
          "SELECT COUNT(*) FROM watchdog WHERE wid > ? AND type = 'fp_mail' AND message LIKE ?",
          array($startWid, '%' . $email . '%')
        )));
      };

      // A new activity record for the advisee: no alert email.
      alerts_content_save($this->buildContent('activity_record', 'new', 'Activity ' . $suffix, $studentId));
      $this->assertSame(0, $countEmails());

      // An existing alert saved again: no alert email.
      alerts_content_save($this->buildContent('alert', 12345, 'Existing alert ' . $suffix, $studentId));
      $this->assertSame(0, $countEmails());

      // A new alert, before content_save() assigns its cid: one email.
      alerts_content_save($this->buildContent('alert', 'new', 'New alert ' . $suffix, $studentId));
      $this->assertSame(1, $countEmails());

      // A new alert flagged with is_new: a second email.
      $content = $this->buildContent('alert', 12346, 'Flagged alert ' . $suffix, $studentId);
      $content->is_new = TRUE;
      alerts_content_save($content);
      $this->assertSame(2, $countEmails());
    }
    finally {
      db_query("DELETE FROM watchdog WHERE wid > ? AND type IN ('fp_mail', 'fp_mail_not_send') AND (message LIKE ? OR variables LIKE ?)", array($startWid, '%' . $email . '%', '%' . $email . '%'));
      db_query('DELETE FROM advisor_student WHERE faculty_id = ? AND student_id = ?', array($facultyId, $studentId));
      db_query('DELETE FROM user_settings WHERE user_id = ?', array($userId));
      db_query('DELETE FROM users WHERE user_id = ?', array($userId));
      unset($GLOBALS['fp_load_user'][$userId]);

      if ($emailsSettingExisted) {
        variable_set('alerts_global_emails_enabled', $originalEmailsSetting);
      }
      else {
        variable_delete('alerts_global_emails_enabled');
      }
    }
  }

  /**
   * Builds a minimal content object, as content_save() passes it to hook_content_save.
   *
   * @param string $type
   *   The content type.
   * @param string|int $cid
   *   The content id, or 'new' for content not yet saved.
   * @param string $title
   *   The content title.
   * @param string $studentId
   *   The student the content belongs to.
   *
   * @return stdClass
   *   The content object.
   */
  private function buildContent(string $type, $cid, string $title, string $studentId): stdClass {
    $content = new stdClass();
    $content->type = $type;
    $content->cid = $cid;
    $content->title = $title;
    $content->field__student_id = array('value' => $studentId);
    return $content;
  }
}
