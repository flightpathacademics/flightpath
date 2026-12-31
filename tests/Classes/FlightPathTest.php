<?php

/**
 * Integration tests for the core FlightPath advising workflow.
 *
 * These tests intentionally exercise FlightPath with the real test database
 * and real FlightPath classes rather than mocking Student, DegreePlan,
 * Course, or the database layer.
 *
 * The goal here is not to test every individual method in FlightPath.
 * Those lower-level behaviors are covered by the class-specific tests.
 * Instead, these tests protect the important interactions that occur when
 * FlightPath builds an advising result:
 *
 *   1. Load the selected student and degree plan.
 *   2. Load substitutions and unassignments.
 *   3. Flag outdated substitutions.
 *   4. Assign taken courses to semesters.
 *   5. Assign taken courses to degree requirements/groups.
 *
 * The assertions below deliberately focus on observable advising state:
 * which degree was loaded, where representative courses were assigned,
 * how transfer equivalencies are represented, how substitutions affect
 * courses, and whether manual unassignments survive advising processing.
 *
 * AdvisingScreen is intentionally not exercised here. It adds another layer
 * of display and business logic, including display-state tracking. That
 * behavior will be characterized separately so that these tests remain
 * focused on the FlightPath advising/calculation layer.
 *
 * The test fixture uses synthetic data only. Student 999999999 and the
 * COSC degree data referenced below exist specifically for automated tests.
 */
class FlightPathTest extends FlightPathTestCase
{
  /**
   * Build a FlightPath object through the same major advising-processing
   * stages needed by these integration tests.
   *
   * FlightPath::init() loads the student and degree plan from the advising
   * context. We then explicitly load substitutions and unassignments because
   * those loaders are normally invoked by the higher-level advising screen
   * workflow. Finally, we run the core assignment stages that turn the
   * student's raw academic record into advising state.
   *
   * Keeping this setup in one helper is intentional: every test below should
   * exercise the same advising pipeline rather than quietly testing a
   * different subset of initialization steps.
   */
  protected function buildAdvisingFlightPath(): FlightPath
  {
    $GLOBALS["fp_advising"] = [
      "advising_major_code" => "COSC",
      "advising_track_degree_ids" => "",
      "advising_student_cwid" => "999999999",
      "advising_term_code" => "",
      "available_advising_term_codes" => "",
      "advising_what_if" => "no",
      "what_if_major_code" => "",
      "what_if_track_degree_ids" => "",
      "what_if_catalog_year" => "",
      "advising_update_student_settings_flag" => "",
    ];

    $fp = new FlightPath();
    $fp->init();

    $student = $fp->student;
    $student->load_student();
    $student->load_student_substitutions();
    $student->load_unassignments();

    $fp->student = $student;

    $fp->flag_outdated_substitutions();
    $fp->assign_courses_to_semesters();
    $fp->assign_courses_to_groups();

    return $fp;
  }


  /**
   * Verify that the advising context selects the expected test student,
   * degree, and catalog year.
   *
   * This protects the basic inputs to the advising calculation. If the
   * wrong degree or catalog year is loaded, later course-assignment tests
   * could still pass while producing an advising result for the wrong
   * academic program.
   */
  public function testAdvisingLoadsCorrectDegree()
  {
    $fp = $this->buildAdvisingFlightPath();

    $this->assertSame("999999999", (string) $fp->student->student_cwid);
    $this->assertSame(5450264, (int) $fp->degree_plan->degree_id);
    $this->assertSame(2020, (int) $fp->degree_plan->catalog_year);
  }


  /**
   * Verify several representative forms of course-to-degree assignment.
   *
   * The three courses intentionally cover different assignment outcomes:
   *
   * - A course assigned directly to the first semester.
   * - A course assigned directly to a later semester.
   * - A course satisfying a degree requirement group rather than a specific
   *   semester.
   *
   * Together these assertions provide a small characterization of the
   * semester/group assignment logic without trying to assert the entire
   * advising result course-by-course.
   */
  public function testAdvisingAssignsRepresentativeCourses()
  {
    $fp = $this->buildAdvisingFlightPath();
    $courses = $fp->student->list_courses_taken;

    // Direct course assignment to the first semester.
    $course = $courses->find_specific_course(264383, 201040, FALSE, TRUE, NULL, 5450264);
    $this->assertNotFalse($course);
    $this->assertSame(0, (int) $course->assigned_to_semester_num);
    $this->assertSame(5450264, (int) $course->assigned_to_degree_ids_array[5450264]);

    // A course assigned to a later semester.
    $course = $courses->find_specific_course(509710, 201240, FALSE, TRUE, NULL, 5450264);
    $this->assertNotFalse($course);
    $this->assertSame(2, (int) $course->assigned_to_semester_num);
    $this->assertSame(5450264, (int) $course->assigned_to_degree_ids_array[5450264]);

    // A course assigned to a group rather than a specific semester.
    $course = $courses->find_specific_course(4926, 201040, FALSE, TRUE, NULL, 5450264);
    $this->assertNotFalse($course);
    $this->assertSame(5450264, (int) $course->assigned_to_degree_ids_array[5450264]);
    $this->assertContains("4992826_5450264", $course->assigned_to_group_ids_array);
  }


  /**
   * Verify that a transfer course is converted to its student-specific
   * local equivalency and then participates in normal degree assignment.
   *
   * The fixture represents transfer course 42946 as equivalent to local
   * course 988445 (CSCI 3010). The important integration path is:
   *
   *   transfer record -> local equivalency -> Course object ->
   *   degree/semester assignment
   *
   * The lookup intentionally identifies the course by its transfer-course
   * metadata rather than using find_specific_course() with the local course
   * ID, because that method's transfer mode compares against the underlying
   * transfer course ID.
   */
  public function testAdvisingProcessesTransferEquivalency()
  {
    $fp = $this->buildAdvisingFlightPath();
    $courses = $fp->student->list_courses_taken;

    $transfer_course = FALSE;

    for ($i = 0; $i < $courses->get_size(); $i++) {
      $course = $courses->get_element($i);

      if (
          $course->bool_transfer == TRUE
          && is_object($course->course_transfer)
          && (int) $course->course_transfer->course_id === 42946
          ) {
            $transfer_course = $course;
            break;
          }
    }

    $this->assertNotFalse($transfer_course);
    $this->assertSame(988445, (int) $transfer_course->course_id);
    $this->assertSame("CSCI", $transfer_course->subject_code);
    $this->assertSame("3010", $transfer_course->course_num);
    $this->assertSame("201660", (string) $transfer_course->term_code);
    $this->assertSame(1, (int) $transfer_course->assigned_to_semester_num);
    $this->assertContains(5450264, $transfer_course->assigned_to_degree_ids_array);
  }

  /**
   * Verify that substitutions are loaded and applied to the advising result.
   *
   * The fixture contains four substitutions, all belonging to the COSC
   * degree, and none should be marked outdated during this test.
   *
   * This test also protects two important substitution behaviors:
   *
   * - A full-course substitution marks the replacement course as a
   *   substitution for the degree.
   * - A split substitution preserves any hours that were not consumed by
   *   the substitution. In the fixture, the original two-credit CHEM 1007
   *   course is split into a 0.65-hour substituted course and a 0.35-hour
   *   remainder. A second two-hour substitution also exists, so the final
   *   advising state contains two substituted CHEM 1007 records plus the
   *   0.35-hour remainder.
   *
   * The remainder assertion is particularly important because losing those
   * hours would silently change the student's degree-audit result.
   */
  public function testAdvisingProcessesSubstitutions()
  {
    $fp = $this->buildAdvisingFlightPath();
    $student = $fp->student;

    $this->assertSame(4, $student->list_substitutions->get_size());

    for ($i = 0; $i < $student->list_substitutions->get_size(); $i++) {
      $substitution = $student->list_substitutions->get_element($i);

      $this->assertSame(5450264, (int) $substitution->db_required_degree_id);
      $this->assertFalse($substitution->bool_outdated);
    }

    // BIOL 1003 is the full-course substitution.
    $course = $student->list_courses_taken->find_specific_course(580574, 201060, FALSE, FALSE, NULL, 5450264);

    $this->assertNotFalse($course);
    $this->assertTrue($course->get_bool_substitution(5450264));


    // CHEM 1007 was split by two substitutions.  The original
    // two-credit course becomes .65 substituted + .35 remaining.
    $chem_courses = [];

    for ($i = 0; $i < $student->list_courses_taken->get_size(); $i++) {
      $course = $student->list_courses_taken->get_element($i);

      if ($course->course_id == 895323 && $course->term_code == 200940) {
        $chem_courses[] = $course;
      }
    }

    $this->assertCount(3, $chem_courses);

    $substitution_hours = [];
    $remaining_hours = [];

    foreach ($chem_courses as $course) {
      if ($course->get_bool_substitution(5450264)) {
        $substitution_hours[] = (float) $course->get_hours_awarded(5450264);
      }
      else {
        $remaining_hours[] = (float) $course->get_hours_awarded(5450264);
      }
    }

    sort($substitution_hours);
    sort($remaining_hours);

    $this->assertEquals([0.65, 2.0], $substitution_hours);
    $this->assertEquals([0.35], $remaining_hours);
  }


  /**
   * Verify that manually unassigned requirement groups remain attached to
   * their courses after the advising assignment process runs.
   *
   * ART 1001 has two unassigned groups in the fixture, while BIOL 1020 has
   * one. These represent student-specific advising state that must survive
   * the normal semester/group assignment workflow.
   *
   * This test checks both the group identifiers and their database record
   * IDs so that a regression that drops, merges, or replaces an unassignment
   * is visible.
   */
  public function testAdvisingPreservesUnassignments()
  {
    $fp = $this->buildAdvisingFlightPath();
    $courses = $fp->student->list_courses_taken;

    $course = $courses->find_specific_course(962172, 200860, FALSE, TRUE, NULL, 5450264);

    $this->assertNotFalse($course);
    $this->assertSame(2, $course->group_list_unassigned->get_size());

    $groups = [];

    for ($i = 0; $i < $course->group_list_unassigned->get_size(); $i++) {
      $group = $course->group_list_unassigned->get_element($i);
      $groups[$group->group_id] = (int) $group->db_unassign_group_id;
    }

    $this->assertSame(2, $groups["5187361_5450264"]);
    $this->assertSame(3, $groups["4992826_5450264"]);

    $course = $courses->find_specific_course(479538, 200940, FALSE, TRUE, NULL, 5450264);

    $this->assertNotFalse($course);
    $this->assertSame(1, $course->group_list_unassigned->get_size());

    $group = $course->group_list_unassigned->get_first();

    $this->assertSame("0", (string) $group->group_id);
    $this->assertSame(4, (int) $group->db_unassign_group_id);
  }



  public function testAdvisingCalculatesExpectedProgressHours()
  {
    $fp = $this->buildAdvisingFlightPath();
    $degree_plan = $fp->degree_plan;

    // Build the advising screen before calculating progress because group
    // fulfillment requires fulfilled courses to have been marked as displayed.
    $screen = new AdvisingScreen("", $fp);
    $screen->view = "year";
    $screen->build_screen_elements();

    $degree_plan->calculate_progress_hours(FALSE, ["c" => "Core Requirements", "m" => "Major Requirements", "degree" => "Degree Progress"]);

    // Major requirements.
    $this->assertSame(42.0, (float) $degree_plan->gpa_calculations[0]["m"]["total_hours"]);
    $this->assertSame(17.65, (float) $degree_plan->gpa_calculations[0]["m"]["fulfilled_hours"]);

    // Overall degree progress.
    $this->assertSame(118.0, (float) $degree_plan->gpa_calculations[0]["degree"]["total_hours"]);
    $this->assertSame(48.65, (float) $degree_plan->gpa_calculations[0]["degree"]["fulfilled_hours"]);
  }







  /**
   * Saves a draft across two advising terms, reloads it, and rejects an
   * identical browser refresh so the advising history cannot gain duplicates.
   *
   * A draft uses a unique test faculty identifier to avoid altering the
   * fixture student's real advising history while still exercising the same
   * multi-term persistence path used by advisors.
   */
  public function testDraftSessionRoundTripsAcrossTermsAndRejectsRefresh()
  {
    $facultyCwid = 'PHPUNIT-DRAFT';
    $termOne = '991001';
    $termTwo = '991002';
    $sessionIds = array();
    $termsVariableExisted = variable_exists('available_advising_term_codes');
    $originalTerms = variable_get('available_advising_term_codes', NULL);
    $postWasArray = is_array($_POST);
    $originalPost = $postWasArray ? $_POST : NULL;
    $previousPostMd5Existed = array_key_exists('fp_previous_advising_post_md5', $_SESSION);
    $previousPostMd5 = $_SESSION['fp_previous_advising_post_md5'] ?? NULL;

    try {
      variable_set('available_advising_term_codes', $termOne . ',' . $termTwo);
      unset($_SESSION['fp_previous_advising_post_md5']);
      $_POST = array(
        'advising_update_student_settings_flag' => '',
        'advcr_264383_0_0_3_roundtrip1_' . $termOne . '_5450264' => 'true',
        'advcr_509710_2_0_3_roundtrip2_' . $termTwo . '_5450264' => 'true',
      );

      $fp = $this->buildAdvisingFlightPath();
      $sessionIds = $fp->save_advising_session_from_post($facultyCwid, TRUE);

      $this->assertArrayHasKey($termOne, $sessionIds);
      $this->assertArrayHasKey($termTwo, $sessionIds);
      $this->assertGreaterThan(0, intval($sessionIds[$termOne]));
      $this->assertGreaterThan(0, intval($sessionIds[$termTwo]));
      $this->assertSame(2, intval(db_result(db_query('SELECT COUNT(*) FROM advised_courses WHERE advising_session_id IN (?, ?)', array($sessionIds[$termOne], $sessionIds[$termTwo])))));

      $this->assertSame(array(), $fp->save_advising_session_from_post($facultyCwid, TRUE));
      $this->assertSame(2, intval(db_result(db_query('SELECT COUNT(*) FROM advised_courses WHERE advising_session_id IN (?, ?)', array($sessionIds[$termOne], $sessionIds[$termTwo])))));

      $loaded = $this->buildAdvisingFlightPath();
      $loaded->load_advising_session_from_database($facultyCwid, '', FALSE, TRUE);
      $this->assertSame(2, $loaded->course_list_advised_courses->get_size());
    }
    finally {
      if (!empty($sessionIds)) {
        db_query('DELETE FROM advised_courses WHERE advising_session_id IN (?, ?)', array($sessionIds[$termOne], $sessionIds[$termTwo]));
        db_query('DELETE FROM advising_sessions WHERE advising_session_id IN (?, ?)', array($sessionIds[$termOne], $sessionIds[$termTwo]));
      }
      if ($termsVariableExisted) variable_set('available_advising_term_codes', $originalTerms); else variable_delete('available_advising_term_codes');
      if ($postWasArray) $_POST = $originalPost; else unset($_POST);
      if ($previousPostMd5Existed) $_SESSION['fp_previous_advising_post_md5'] = $previousPostMd5; else unset($_SESSION['fp_previous_advising_post_md5']);
    }
  }


  /**
   * A user without the can_advise_students permission cannot save an advising
   * session at all, unless a module allows them to make advising selections
   * (hook_advise_user_can_make_advising_selections).  Even then, they may only
   * save a DRAFT: never an active session, and never an unassignment.
   *
   * This is what keeps a student's own course planning from ever becoming an
   * official advising record.
   */
  public function testUserAllowedByModuleMaySaveDraftButNeverActiveSession()
  {
    global $user;

    $studentCwid = '999999999';
    $termOne = '991001';
    $originalUser = $user;
    $termsVariableExisted = variable_exists('available_advising_term_codes');
    $originalTerms = variable_get('available_advising_term_codes', NULL);
    $postWasArray = is_array($_POST);
    $originalPost = $postWasArray ? $_POST : NULL;
    $previousPostMd5Existed = array_key_exists('fp_previous_advising_post_md5', $_SESSION);
    $previousPostMd5 = $_SESSION['fp_previous_advising_post_md5'] ?? NULL;
    $hookCacheExisted = array_key_exists('hook_cache', $GLOBALS);
    $originalHookCache = $GLOBALS['hook_cache'] ?? NULL;
    $originalModules = $GLOBALS['fp_system_settings']['modules'];

    $countSessions = function () use ($studentCwid) {
      return intval(db_result(db_query('SELECT COUNT(*) FROM advising_sessions WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid))));
    };
    $countUnassignments = function () use ($studentCwid) {
      return intval(db_result(db_query('SELECT COUNT(*) FROM student_unassign_group WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid))));
    };

    try {
      variable_set('available_advising_term_codes', $termOne);
      $fp = $this->buildAdvisingFlightPath();

      // Become the student: no can_advise_students permission.
      $user = new stdClass();
      $user->uid = 987655;
      $user->cwid = $studentCwid;
      $user->is_student = TRUE;
      $user->permissions = array('access_logged_in_content', 'view_own_advising_session');

      $basePost = array(
        'advising_update_student_settings_flag' => '',
        'advcr_264383_0_0_3_gate1_' . $termOne . '_5450264' => 'true',
        'unassign_group' => '264383~' . $termOne . '~0~0~5450264',
      );

      // 1. No module allows it, so neither a draft nor an active session is saved.
      $_POST = $basePost + array('phpunit_gate' => 'one');
      unset($_SESSION['fp_previous_advising_post_md5']);
      $this->assertNull($fp->save_advising_session_from_post(0, TRUE));
      $_POST = $basePost + array('phpunit_gate' => 'two');
      $this->assertNull($fp->save_advising_session_from_post(0, FALSE));
      $this->assertSame(0, $countSessions());
      $this->assertSame(0, $countUnassignments());

      // 2. A module allows this student to make selections.
      $GLOBALS['fp_system_settings']['modules']['phpunit_savegate'] = array('name' => 'phpunit_savegate', 'enabled' => '1');
      unset($GLOBALS['hook_cache']);

      // An active session is still refused...
      $_POST = $basePost + array('phpunit_gate' => 'three');
      $this->assertNull($fp->save_advising_session_from_post(0, FALSE));
      $this->assertSame(0, $countSessions());

      // ...but a draft is saved, under the student's own CWID.
      $_POST = $basePost + array('phpunit_gate' => 'four');
      $sessionIds = $fp->save_advising_session_from_post(0, TRUE);
      $this->assertIsArray($sessionIds);
      $this->assertGreaterThan(0, intval($sessionIds[$termOne]));
      $session = advise_get_advising_session_from_advising_session_id($sessionIds[$termOne]);
      $this->assertSame($studentCwid, (string) $session['faculty_cwid']);
      $this->assertSame(1, intval($session['is_draft']));
      $this->assertSame(1, intval(db_result(db_query('SELECT COUNT(*) FROM advised_courses WHERE advising_session_id = ?', array($sessionIds[$termOne])))));
      $this->assertSame(0, intval(db_result(db_query('SELECT COUNT(*) FROM advising_sessions WHERE student_cwid = ? AND faculty_cwid = ? AND is_draft = 0', array($studentCwid, $studentCwid)))));

      // The unassignment in the POST was ignored, since it needs the actual permission.
      $this->assertSame(0, $countUnassignments());
    }
    finally {
      $user = $originalUser;
      $res = db_query('SELECT advising_session_id FROM advising_sessions WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid));
      while ($cur = db_fetch_array($res)) {
        db_query('DELETE FROM advised_courses WHERE advising_session_id = ?', array($cur['advising_session_id']));
      }
      db_query('DELETE FROM advising_sessions WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid));
      db_query('DELETE FROM student_unassign_group WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid));
      $GLOBALS['fp_system_settings']['modules'] = $originalModules;
      if ($hookCacheExisted) $GLOBALS['hook_cache'] = $originalHookCache; else unset($GLOBALS['hook_cache']);
      if ($termsVariableExisted) variable_set('available_advising_term_codes', $originalTerms); else variable_delete('available_advising_term_codes');
      if ($postWasArray) $_POST = $originalPost; else unset($_POST);
      if ($previousPostMd5Existed) $_SESSION['fp_previous_advising_post_md5'] = $previousPostMd5; else unset($_SESSION['fp_previous_advising_post_md5']);
    }
  }


  /**
   * Removing a substitution, or restoring a group or transfer-equivalency
   * unassignment, takes the record's id from the POST.  Only a record which
   * belongs to the student being advised may be changed: an advisor must not be
   * able to delete another student's substitution by guessing its id.
   */
  public function testRemovalsByIdOnlyAffectTheAdvisedStudent()
  {
    $studentCwid = '999999999';
    $otherStudentCwid = 'PHPUNIT-OTHER-STUDENT';
    $marker = 'PHPUNIT-REMOVE-BY-ID';
    $termOne = '991001';
    $sessionIds = array();
    $termsVariableExisted = variable_exists('available_advising_term_codes');
    $originalTerms = variable_get('available_advising_term_codes', NULL);
    $postWasArray = is_array($_POST);
    $originalPost = $postWasArray ? $_POST : NULL;
    $previousPostMd5Existed = array_key_exists('fp_previous_advising_post_md5', $_SESSION);
    $previousPostMd5 = $_SESSION['fp_previous_advising_post_md5'] ?? NULL;

    $tables = array('student_substitutions', 'student_unassign_group', 'student_unassign_transfer_eqv');
    $deleteFlag = function ($table, $id) {
      return intval(db_result(db_query("SELECT delete_flag FROM $table WHERE id = ?", array($id))));
    };

    try {
      variable_set('available_advising_term_codes', $termOne);

      // One row of each kind for another student, and one for the student being advised.
      $ids = array();
      foreach ($tables as $table) {
        foreach (array('other' => $otherStudentCwid, 'own' => $studentCwid) as $whose => $sid) {
          db_query("INSERT INTO $table (student_cwid, faculty_cwid, delete_flag) VALUES (?, ?, 0)", array($sid, $marker));
          $ids[$table][$whose] = db_insert_id();
        }
      }

      $fp = $this->buildAdvisingFlightPath();

      // 1. Aimed at the other student's rows: nothing changes.
      unset($_SESSION['fp_previous_advising_post_md5']);
      $_POST = array(
        'advising_update_student_settings_flag' => '',
        'removesubstitution' => $ids['student_substitutions']['other'] . '~x',
        'restore_unassign_group' => $ids['student_unassign_group']['other'] . '~x',
        'restore_transfer_eqv' => $ids['student_unassign_transfer_eqv']['other'] . '~x',
      );
      $sessionIds = array_merge($sessionIds, array_values((array) $fp->save_advising_session_from_post($marker, TRUE)));

      foreach ($tables as $table) {
        $this->assertSame(0, $deleteFlag($table, $ids[$table]['other']), "$table: another student's row must not be changed.");
      }

      // 2. Aimed at the advised student's own rows: they are removed/restored as before.
      $_POST = array(
        'advising_update_student_settings_flag' => '',
        'removesubstitution' => $ids['student_substitutions']['own'] . '~x',
        'restore_unassign_group' => $ids['student_unassign_group']['own'] . '~x',
        'restore_transfer_eqv' => $ids['student_unassign_transfer_eqv']['own'] . '~x',
      );
      $sessionIds = array_merge($sessionIds, array_values((array) $fp->save_advising_session_from_post($marker, TRUE)));

      foreach ($tables as $table) {
        $this->assertSame(1, $deleteFlag($table, $ids[$table]['own']), "$table: the advised student's row should be changed.");
        $this->assertSame(0, $deleteFlag($table, $ids[$table]['other']), "$table: another student's row must not be changed.");
      }
    }
    finally {
      foreach ($tables as $table) {
        db_query("DELETE FROM $table WHERE faculty_cwid = ?", array($marker));
      }
      $res = db_query('SELECT advising_session_id FROM advising_sessions WHERE faculty_cwid = ?', array($marker));
      while ($cur = db_fetch_array($res)) {
        db_query('DELETE FROM advised_courses WHERE advising_session_id = ?', array($cur['advising_session_id']));
      }
      db_query('DELETE FROM advising_sessions WHERE faculty_cwid = ?', array($marker));
      if ($termsVariableExisted) variable_set('available_advising_term_codes', $originalTerms); else variable_delete('available_advising_term_codes');
      if ($postWasArray) $_POST = $originalPost; else unset($_POST);
      if ($previousPostMd5Existed) $_SESSION['fp_previous_advising_post_md5'] = $previousPostMd5; else unset($_SESSION['fp_previous_advising_post_md5']);
    }
  }


  /**
   * Changing a student's degrees/tracks (student_degrees) or their saved track
   * settings (student_settings) needs the can_advise_students permission.  A
   * student cannot do it, not even while saving a draft that a module (such as
   * Student Planner) allows, and the "change_track" log entry is not written.
   *
   * (An advisor's degree change ends in fp_goto(), which exits, so that path
   * cannot be run here.)
   */
  public function testOnlyAdvisorsMayChangeDegreesTracksOrSettings()
  {
    global $user;

    $studentCwid = '999999999';
    $termOne = '991001';
    $originalUser = $user;
    $termsVariableExisted = variable_exists('available_advising_term_codes');
    $originalTerms = variable_get('available_advising_term_codes', NULL);
    $postWasArray = is_array($_POST);
    $originalPost = $postWasArray ? $_POST : NULL;
    $previousPostMd5Existed = array_key_exists('fp_previous_advising_post_md5', $_SESSION);
    $previousPostMd5 = $_SESSION['fp_previous_advising_post_md5'] ?? NULL;
    $hookCacheExisted = array_key_exists('hook_cache', $GLOBALS);
    $originalHookCache = $GLOBALS['hook_cache'] ?? NULL;
    $originalModules = $GLOBALS['fp_system_settings']['modules'];

    $readDegrees = function () use ($studentCwid) {
      $rows = array();
      $res = db_query('SELECT major_code, is_editable FROM student_degrees WHERE student_cwid = ? ORDER BY major_code, is_editable', array($studentCwid));
      while ($cur = db_fetch_array($res)) {
        $rows[] = $cur['major_code'] . '|' . $cur['is_editable'];
      }
      return $rows;
    };
    $readSettings = function () use ($studentCwid) {
      return db_fetch_array(db_query('SELECT settings, posted FROM student_settings WHERE student_cwid = ?', array($studentCwid)));
    };
    $countTrackLogs = function () use ($studentCwid) {
      return intval(db_result(db_query("SELECT COUNT(*) FROM watchdog WHERE type = 'change_track' AND message LIKE ?", array($studentCwid . ',PHPUNIT-TRACK%'))));
    };

    $originalDegrees = $readDegrees();
    $originalSettings = $readSettings();
    $originalEditable = array();
    $res = db_query("SELECT major_code FROM student_degrees WHERE student_cwid = ? AND is_editable = '1'", array($studentCwid));
    while ($cur = db_fetch_array($res)) {
      $originalEditable[] = $cur['major_code'];
    }

    try {
      variable_set('available_advising_term_codes', $termOne);
      $fp = $this->buildAdvisingFlightPath();

      // Become the student: no can_advise_students permission.
      $user = new stdClass();
      $user->uid = 987655;
      $user->cwid = $studentCwid;
      $user->is_student = TRUE;
      $user->permissions = array('access_logged_in_content', 'view_own_advising_session');

      $basePost = array(
        'advising_update_student_settings_flag' => 'true',
        'advising_update_student_degrees_flag' => 'true',
        'advising_track_degree_ids' => '5450264',
        'log_addition' => 'change_track~PHPUNIT-TRACK',
        'advcr_264383_0_0_3_track1_' . $termOne . '_5450264' => 'true',
      );

      // 1. No module allows it: nothing at all is written.
      unset($_SESSION['fp_previous_advising_post_md5']);
      $_POST = $basePost + array('phpunit_gate' => 'one');
      $this->assertNull($fp->save_advising_session_from_post(0, TRUE));
      $this->assertSame($originalDegrees, $readDegrees());
      $this->assertSame($originalSettings, $readSettings());
      $this->assertSame(0, $countTrackLogs());

      // 2. A module allows this student to make selections (as Student Planner does).  The draft is
      //    saved, but the degrees, tracks and settings are not changed.
      $GLOBALS['fp_system_settings']['modules']['phpunit_savegate'] = array('name' => 'phpunit_savegate', 'enabled' => '1');
      unset($GLOBALS['hook_cache']);

      $_POST = $basePost + array('phpunit_gate' => 'two');
      $sessionIds = $fp->save_advising_session_from_post(0, TRUE);
      $this->assertIsArray($sessionIds);
      $this->assertSame($originalDegrees, $readDegrees());
      $this->assertSame($originalSettings, $readSettings());
      $this->assertSame(0, $countTrackLogs());
    }
    finally {
      $user = $originalUser;

      // Put back the student's degrees and settings, in case the test failed after changing them.
      db_query("DELETE FROM student_degrees WHERE student_cwid = ? AND is_editable = '1'", array($studentCwid));
      foreach ($originalEditable as $majorCode) {
        db_query("INSERT INTO student_degrees (student_cwid, major_code, is_editable) VALUES (?, ?, '1')", array($studentCwid, $majorCode));
      }
      if ($originalSettings) {
        db_query('REPLACE INTO student_settings (student_cwid, settings, posted) VALUES (?, ?, ?)', array($studentCwid, $originalSettings['settings'], $originalSettings['posted']));
      }
      else {
        db_query('DELETE FROM student_settings WHERE student_cwid = ?', array($studentCwid));
      }
      db_query("DELETE FROM watchdog WHERE type = 'change_track' AND message LIKE ?", array($studentCwid . ',PHPUNIT-TRACK%'));
      db_query("DELETE FROM watchdog WHERE type = 'update_student_settings' AND uid = 987655");

      $res = db_query('SELECT advising_session_id FROM advising_sessions WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid));
      while ($cur = db_fetch_array($res)) {
        db_query('DELETE FROM advised_courses WHERE advising_session_id = ?', array($cur['advising_session_id']));
      }
      db_query('DELETE FROM advising_sessions WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid));
      $GLOBALS['fp_system_settings']['modules'] = $originalModules;
      if ($hookCacheExisted) $GLOBALS['hook_cache'] = $originalHookCache; else unset($GLOBALS['hook_cache']);
      if ($termsVariableExisted) variable_set('available_advising_term_codes', $originalTerms); else variable_delete('available_advising_term_codes');
      if ($postWasArray) $_POST = $originalPost; else unset($_POST);
      if ($previousPostMd5Existed) $_SESSION['fp_previous_advising_post_md5'] = $previousPostMd5; else unset($_SESSION['fp_previous_advising_post_md5']);
    }
  }


  /**
   * A user who may only make advising selections because a module allows it
   * (not because they hold can_advise_students) must not be able to save a
   * substitution, even if they also hold can_substitute.
   */
  public function testUserAllowedByModuleMayNotSaveSubstitution()
  {
    global $user;

    $studentCwid = '999999999';
    $termOne = '991001';
    $originalUser = $user;
    $termsVariableExisted = variable_exists('available_advising_term_codes');
    $originalTerms = variable_get('available_advising_term_codes', NULL);
    $postWasArray = is_array($_POST);
    $originalPost = $postWasArray ? $_POST : NULL;
    $previousPostMd5Existed = array_key_exists('fp_previous_advising_post_md5', $_SESSION);
    $previousPostMd5 = $_SESSION['fp_previous_advising_post_md5'] ?? NULL;
    $hookCacheExisted = array_key_exists('hook_cache', $GLOBALS);
    $originalHookCache = $GLOBALS['hook_cache'] ?? NULL;
    $originalModules = $GLOBALS['fp_system_settings']['modules'];

    try {
      variable_set('available_advising_term_codes', $termOne);
      $fp = $this->buildAdvisingFlightPath();

      // Become the student, with can_substitute but without can_advise_students.
      $user = new stdClass();
      $user->uid = 987655;
      $user->cwid = $studentCwid;
      $user->is_student = TRUE;
      $user->permissions = array('access_logged_in_content', 'view_own_advising_session', 'can_substitute');

      // A module allows this student to make selections (see phpunit_savegate_advise_user_can_make_advising_selections()).
      $GLOBALS['fp_system_settings']['modules']['phpunit_savegate'] = array('name' => 'phpunit_savegate', 'enabled' => '1');
      unset($GLOBALS['hook_cache']);

      unset($_SESSION['fp_previous_advising_post_md5']);
      $_POST = array(
        'advising_update_student_settings_flag' => '',
        'savesubstitution' => '264383~0~5450264~0~509710~' . $termOne . '~0~3~false~phpunit',
      );
      $sessionIds = $fp->save_advising_session_from_post(0, TRUE);

      // The draft itself is still allowed...
      $this->assertIsArray($sessionIds);
      // ...but the substitution was not saved.
      $this->assertSame(0, intval(db_result(db_query('SELECT COUNT(*) FROM student_substitutions WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid)))));
    }
    finally {
      $user = $originalUser;
      db_query('DELETE FROM student_substitutions WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid));
      $res = db_query('SELECT advising_session_id FROM advising_sessions WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid));
      while ($cur = db_fetch_array($res)) {
        db_query('DELETE FROM advised_courses WHERE advising_session_id = ?', array($cur['advising_session_id']));
      }
      db_query('DELETE FROM advising_sessions WHERE student_cwid = ? AND faculty_cwid = ?', array($studentCwid, $studentCwid));
      $GLOBALS['fp_system_settings']['modules'] = $originalModules;
      if ($hookCacheExisted) $GLOBALS['hook_cache'] = $originalHookCache; else unset($GLOBALS['hook_cache']);
      if ($termsVariableExisted) variable_set('available_advising_term_codes', $originalTerms); else variable_delete('available_advising_term_codes');
      if ($postWasArray) $_POST = $originalPost; else unset($_POST);
      if ($previousPostMd5Existed) $_SESSION['fp_previous_advising_post_md5'] = $previousPostMd5; else unset($_SESSION['fp_previous_advising_post_md5']);
    }
  }
}


/**
 * A hook implementation for the fake "phpunit_savegate" module, used by
 * testUserAllowedByModuleMaySaveDraftButNeverActiveSession().
 */
function phpunit_savegate_advise_user_can_make_advising_selections($student_cwid) {
  return ($student_cwid === '999999999');
}
