<?php


/**
 * Tests for the calendar module's availability and ICS functions.
 *
 * The event type and unavailable-time content objects are placed straight into
 * the content_load() cache.  Unavailable times also need a minimal row in
 * content / content__schedule_unavailable_time so that
 * content_get_content_for_faculty_id() finds them.  Those rows use high cids
 * and are removed again in tearDown().
 */
class CalendarTest extends FlightPathTestCase {

  const EVENT_CID = 990000;
  const UNAVAIL_CID = 990001;

  protected function tearDown(): void {
    db_query("DELETE FROM content WHERE cid IN (?, ?)", array(self::EVENT_CID, self::UNAVAIL_CID));
    db_query("DELETE FROM content__schedule_unavailable_time WHERE cid = ?", array(self::UNAVAIL_CID));
    unset($GLOBALS['content_cache']);
    parent::tearDown();
  }

  /**
   * Put a schedule_event_type object into the content cache.
   */
  private function setEventType(string $faculty_id, int $duration, int $buffer, int $lead_hours): void {
    $c = new stdClass();
    $c->cid = self::EVENT_CID;
    $c->type = 'schedule_event_type';
    $c->field__faculty_id = array('value' => $faculty_id);
    $c->field__event_duration_minutes = array('value' => $duration);
    $c->field__event_buffer_minutes = array('value' => $buffer);
    $c->field__prevent_less_than_hours = array('value' => $lead_hours);
    $c->field__enabled = array('value' => 'enabled');
    $c->delete_flag = 0;
    $GLOBALS['content_cache'][self::EVENT_CID] = $c;
  }

  /**
   * Add a "default hours" unavailable time for the faculty member.
   */
  private function setDefaultHours(string $faculty_id, array $days, int $start_hour, int $stop_hour): void {
    db_query("INSERT INTO content (cid, vid, type, title, published, delete_flag) VALUES (?, ?, 'schedule_unavailable_time', 'calendar test', 1, 0)",
             array(self::UNAVAIL_CID, self::UNAVAIL_CID));
    db_query("INSERT INTO content__schedule_unavailable_time (cid, vid, field__faculty_id) VALUES (?, ?, ?)",
             array(self::UNAVAIL_CID, self::UNAVAIL_CID, $faculty_id));

    $c = new stdClass();
    $c->cid = self::UNAVAIL_CID;
    $c->type = 'schedule_unavailable_time';
    $c->field__faculty_id = array('value' => $faculty_id);
    $c->field__ics_url = array('value' => '');
    $c->field__time_selector = array('value' => 'default');
    $c->field__days = array('value' => $days);
    $c->field__day_start_hour = array('value' => $start_hour);
    $c->field__day_stop_hour = array('value' => $stop_hour);
    $GLOBALS['content_cache'][self::UNAVAIL_CID] = $c;
  }

  /**
   * Returns the offered slots for one day as "9:00am-9:30am" strings.
   */
  private function slotsForDay(string $faculty_id, int $year, int $month, int $day): array {
    $rtn = calendar_get_available_faculty_schedule($faculty_id, self::EVENT_CID, $month, $year);
    $slots = $rtn[$year][$month][$day] ?? array();
    return array_values(array_map(fn($s) => $s['begin_hm'] . '-' . $s['end_hm'], $slots));
  }


  /**
   * with a stop hour of 5pm, the last slot offered must end at 5pm.
   */
  public function testDefaultHoursStopHourIsNotOffered(): void {
    $fid = 'CALTEST_M8';
    $this->setEventType($fid, 15, 15, 1);
    $this->setDefaultHours($fid, array(1), 9, 17);  // Mondays, 9am-5pm

    // Monday, Oct 14 2030 (far enough in the future that lead time doesn't matter).
    $slots = $this->slotsForDay($fid, 2030, 10, 14);

    $this->assertSame('9:00am-9:30am', $slots[0]);
    $this->assertSame('4:30pm-5:00pm', end($slots), 'Last slot should end at the 5pm stop hour');
    $this->assertNotContains('5:00pm-5:30pm', $slots);
    $this->assertCount(16, $slots);  // 9:00am .. 4:30pm, every 30 minutes
  }

  /**
   * a stop hour of 11pm still offers the 10:30pm-11:00pm slot.
   */
  public function testDefaultHoursStopHourElevenPm(): void {
    $fid = 'CALTEST_M8';
    $this->setEventType($fid, 15, 15, 1);
    $this->setDefaultHours($fid, array(1), 9, 23);

    $slots = $this->slotsForDay($fid, 2030, 10, 14);

    $this->assertSame('10:30pm-11:00pm', end($slots));
    $this->assertNotContains('11:00pm-11:30pm', $slots);
  }

  /**
   * a stop hour of 12am (midnight) must not block the whole day.
   */
  public function testDefaultHoursMidnightStop(): void {
    $fid = 'CALTEST_M8';
    $this->setEventType($fid, 15, 15, 1);
    $this->setDefaultHours($fid, array(1), 9, 0);

    $slots = $this->slotsForDay($fid, 2030, 10, 14);

    $this->assertNotEmpty($slots);
    $this->assertSame('9:00am-9:30am', $slots[0]);
    $this->assertContains('10:30pm-11:00pm', $slots);
  }

  /**
   * the lead time ("prevent less than X hours") must compare real instants.
   * Slot times are wall-clock times in the faculty member's timezone, while "now"
   * is real time.  With a 1-hour lead, the first slot offered should be about
   * 1 hour from now, not 1 hour + the UTC offset.
   *
   * The faculty id has no user record, so the timezone is the system default
   * (America/Chicago in the unit test db).
   */
  public function testLeadTimeUsesFacultyTimezone(): void {
    $fid = 'CALTEST_M10';
    $this->setEventType($fid, 15, 15, 1);  // 30-minute grid, 1 hour lead
    $tz = new DateTimeZone(fp_get_user_timezone(db_get_user_id_from_cwid($fid)));
    $this->assertNotSame(0, $tz->getOffset(new DateTime('now')), 'Test needs a non-UTC faculty timezone');

    $earliest = time() + 3600;
    $local = new DateTime('@' . $earliest);
    $local->setTimezone($tz);
    $year = intval($local->format('Y'));
    $month = intval($local->format('n'));

    // Collect all slots (as real UTC instants) for this month and next.
    $real_starts = array();
    foreach (array(array($year, $month), $month == 12 ? array($year + 1, 1) : array($year, $month + 1)) as $ym) {
      $rtn = calendar_get_available_faculty_schedule($fid, self::EVENT_CID, $ym[1], $ym[0]);
      foreach ($rtn as $y => $months) foreach ($months as $m => $days) foreach ($days as $d => $slots) {
        foreach ($slots as $slot) {
          // begin_slot_ts is the faculty's wall-clock time stored as if it were UTC.
          $dt = new DateTime(gmdate('Y-m-d H:i:s', $slot['begin_slot_ts']), $tz);
          $real_starts[] = $dt->getTimestamp();
        }
      }
    }
    $this->assertNotEmpty($real_starts);
    $first = min($real_starts);

    $this->assertGreaterThanOrEqual($earliest, $first, 'A slot inside the lead time was offered');
    // Allow up to two 30-minute grid steps (the 11:30pm slot is never offered).
    $this->assertLessThan($earliest + 3600 + 120, $first, 'First slot is much later than the lead time');
  }


  /**
   * text in SUMMARY / LOCATION / DESCRIPTION must be escaped per RFC 5545
   * (backslash, semicolon, comma, newlines) so it can't inject new ICS properties.
   */
  public function testIcsInvitationEscapesText(): void {
    $title = "Meeting between Eve\nATTENDEE;CN=x:mailto:x@evil.test\r\nURL:https://evil.test/login\rX and Dr. Smith";
    $location = "Room 3; Bldg A, C:\\temp";
    $description = "Line one\r\nC:\\temp, a; b";
    $ics = calendar_get_ics_invitation_string($title, $location, $description, "20301014T160000Z", "20301014T161500Z");

    // Unfold (RFC 5545 3.1) and split into content lines.
    $unfolded = preg_replace("/\r?\n[ \t]/", "", $ics);
    $lines = preg_split("/\r?\n/", $unfolded);

    foreach ($lines as $line) {
      $this->assertStringNotContainsString("\r", $line);
      $this->assertDoesNotMatchRegularExpression('/^(ATTENDEE|URL)/', $line, 'Injected property line found');
    }

    $props = array();
    foreach ($lines as $line) {
      list($name, $value) = explode(':', $line, 2);
      $props[$name] = $value;
    }

    $this->assertSame('Meeting between Eve\\nATTENDEE\\;CN=x:mailto:x@evil.test\\nURL:https://evil.test/login\\nX and Dr. Smith', $props['SUMMARY']);
    $this->assertSame('Room 3\\; Bldg A\\, C:\\\\temp', $props['LOCATION']);
    $this->assertSame('Line one\\nC:\\\\temp\\, a\\; b', $props['DESCRIPTION']);
  }

  /**
   * Confirms date-range generation includes both boundary dates and honors
   * non-daily intervals, which calendar navigation uses for date collections.
   */
  public function testDateRangeIncludesEndpointsAndHonorsStep(): void {
    $this->assertSame(
      array('2030-10-14', '2030-10-15', '2030-10-16'),
      calendar_get_date_range('2030-10-14', '2030-10-16')
    );
    $this->assertSame(
      array('08:00', '10:00', '12:00'),
      calendar_get_date_range('2030-10-14 08:00:00', '2030-10-14 12:00:00', '+2 hours', 'H:i')
    );
  }

  /**
   * Verifies long multibyte invitation text folds into RFC-compatible physical
   * lines and strips markup before the text is included in an ICS attachment.
   */
  public function testIcsSplitFoldsMultibyteTextWithoutMarkup(): void {
    $folded = calendar_ics_split('SUMMARY:', '<b>Planning</b> ' . str_repeat('é', 60));
    $lines = explode("\n", $folded);

    $this->assertGreaterThan(1, count($lines));
    $this->assertStringNotContainsString('<b>', $folded);
    $this->assertStringContainsString('Planning', $folded);
    $this->assertLessThanOrEqual(75 - strlen('SUMMARY:'), strlen($lines[0]));
    foreach (array_slice($lines, 1) as $line) {
      $this->assertLessThanOrEqual(75, strlen($line));
      $this->assertStringStartsWith("\t", $line);
    }
  }

  public function testIcsEscape(): void {
    $this->assertTrue(function_exists('calendar_ics_escape'));
    $this->assertSame('a\\\\b\\;c\\,d\\ne\\nf\\ng', calendar_ics_escape("a\\b;c,d\r\ne\nf\rg"));
    $this->assertSame('plain text', calendar_ics_escape('plain text'));
  }

  /**
   * Put an appointment object into the content cache.
   */
  private function setAppointment(int $cid, string $type, string $student_cwid, string $faculty_cwid): void {
    $c = new stdClass();
    $c->cid = $cid;
    $c->type = $type;
    $c->field__student_id = array('value' => $student_cwid);
    $c->field__faculty_id = array('value' => $faculty_cwid);
    $c->field__appointment_msg = array('value' => 'details', 'display_value' => 'details');
    $GLOBALS['content_cache'][$cid] = $c;
  }

  /**
   * Set the current user for an access check.
   */
  private function setCurrentUser(int $id, string $cwid, bool $is_student, bool $is_faculty): void {
    global $user;
    $user->id = $id;
    $user->cwid = $cwid;
    $user->is_student = $is_student;
    $user->is_faculty = $is_faculty;
  }

  /**
   * The appointment-completed page needs a logged-in user who is the appointment's
   * student or faculty member (FP-15).
   */
  public function testAppointmentCompletedPageOnlyForConnectedUsers(): void {
    global $user;
    $original_user = clone $user;
    $cid = 990002;

    try {
      $this->setAppointment($cid, 'appointment', '999999999', '9999998');

      // Anonymous.
      $this->setCurrentUser(0, '', FALSE, FALSE);
      $this->assertFalse(calendar_can_view_appointment_completed_page($cid));

      // The appointment's student and faculty member.
      $this->setCurrentUser(661, '999999999', TRUE, FALSE);
      $this->assertTrue(calendar_can_view_appointment_completed_page($cid));
      $this->assertTrue(calendar_can_view_appointment_completed_page((string) $cid));
      $this->setCurrentUser(16, '9999998', FALSE, TRUE);
      $this->assertTrue(calendar_can_view_appointment_completed_page($cid));

      // Someone else, and a faculty member who only shares the student's CWID.
      $this->setCurrentUser(660, '9999999', TRUE, FALSE);
      $this->assertFalse(calendar_can_view_appointment_completed_page($cid));
      $this->setCurrentUser(17, '999999999', FALSE, TRUE);
      $this->assertFalse(calendar_can_view_appointment_completed_page($cid));

      // Bad ids are refused.
      $this->setCurrentUser(661, '999999999', TRUE, FALSE);
      $this->assertFalse(calendar_can_view_appointment_completed_page(0));
      $this->assertFalse(calendar_can_view_appointment_completed_page('abc'));
    }
    finally {
      $user = $original_user;
    }
  }

  /**
   * Content which is not an appointment is never shown through this page.
   */
  public function testAppointmentCompletedPageRefusesOtherContentTypes(): void {
    global $user;
    $original_user = clone $user;
    $cid = 990003;

    try {
      $this->setAppointment($cid, 'engagement', '999999999', '9999998');
      $this->setCurrentUser(661, '999999999', TRUE, FALSE);
      $this->assertFalse(calendar_can_view_appointment_completed_page($cid));
    }
    finally {
      $user = $original_user;
    }
  }

  /**
   * Confirms the route uses the record-level access callback instead of being public.
   */
  public function testAppointmentCompletedRouteUsesAccessCallback(): void {
    $items = calendar_menu();
    $item = $items['schedule-appointment-completed/%'];

    $this->assertSame('calendar_can_view_appointment_completed_page', $item['access_callback']);
    $this->assertSame(array(1), $item['access_arguments']);
  }

  /**
   * The Zoom/Teams link page builds the sign-in URL when it is viewed, and needs the same
   * permission as the appointment settings page it is linked from.
   */
  public function testLinkVideoAccountRouteRequiresAppointmentPermission(): void {
    $items = calendar_menu();
    $item = $items['user-settings/appointment-settings/link-video-account/%'];

    $this->assertSame('calendar_display_link_video_account_page', $item['page_callback']);
    $this->assertSame(array(3), $item['page_arguments']);
    $this->assertSame(array('can_accept_appointments'), $item['access_arguments']);
    $this->assertSame($items['user-settings/appointment-settings']['access_arguments'], $item['access_arguments']);
    $this->assertTrue(function_exists('calendar_display_link_video_account_page'));
  }

  /**
   * Booking routes need can_schedule_appointments_with_staff (FP-16).  Logged-out visitors are let
   * through only so the pages can ask them to log in.
   */
  public function testBookingRoutesNeedPermissionAndLetLoggedOutVisitorsSeeLoginMessage(): void {
    global $user;
    $original_user = clone $user;

    try {
      $items = calendar_menu();
      $this->assertSame('calendar_can_schedule_appointment', $items['schedule-appointment/%']['access_callback']);
      $this->assertSame('calendar_can_schedule_appointment', $items['schedule-appointment/%/confirm']['access_callback']);

      // Logged out: reaches the page, but may not book.
      $this->setCurrentUser(0, '', FALSE, FALSE);
      $user->permissions = array();
      $this->assertTrue(calendar_can_schedule_appointment());
      $this->assertFalse(calendar_user_may_schedule_appointment());

      // Logged in without the permission: refused.
      $this->setCurrentUser(661, '999999999', TRUE, FALSE);
      $user->permissions = array('access_logged_in_content');
      $this->assertFalse(calendar_can_schedule_appointment());
      $this->assertFalse(calendar_user_may_schedule_appointment());

      // Logged in with the permission.
      $user->permissions = array('access_logged_in_content', 'can_schedule_appointments_with_staff');
      $this->assertTrue(calendar_can_schedule_appointment());
      $this->assertTrue(calendar_user_may_schedule_appointment());
    }
    finally {
      $user = $original_user;
    }
  }

  /**
   * A logged-out visitor sees only a "please log in" message on both booking pages, and the confirm
   * form's handlers refuse them.
   */
  public function testLoggedOutVisitorCannotBook(): void {
    global $user;
    $original_user = clone $user;
    $saved_errors = $_SESSION['fp_form_errors'] ?? NULL;
    $saved_messages = $_SESSION['fp_messages'] ?? NULL;

    try {
      $this->setCurrentUser(0, '', FALSE, FALSE);
      $user->permissions = array();

      // User 1 is a faculty member in the test database.
      $page = calendar_display_schedule_appointment_page(1);
      $this->assertStringContainsString('Please log in to schedule an appointment.', $page);
      $this->assertStringContainsString('login', $page);

      $form = calendar_schedule_appointment_confirm_form(1);
      $this->assertSame(array('mark_login'), array_keys($form));
      $this->assertStringContainsString('Please log in to schedule an appointment.', $form['mark_login']['value']);

      $_SESSION['fp_form_errors'] = array();
      $state = array('values' => array('cwid' => '999999999', 'name' => 'Someone', 'faculty_user_id' => 1));
      calendar_schedule_appointment_confirm_form_validate(array(), $state);
      $this->assertTrue(form_has_errors());

      $before = intval(db_result(db_query("SELECT COUNT(*) FROM content WHERE type = 'appointment'")));
      calendar_schedule_appointment_confirm_form_submit(array(), $state);
      $this->assertSame($before, intval(db_result(db_query("SELECT COUNT(*) FROM content WHERE type = 'appointment'"))));
    }
    finally {
      $user = $original_user;
      if ($saved_errors === NULL) unset($_SESSION['fp_form_errors']); else $_SESSION['fp_form_errors'] = $saved_errors;
      if ($saved_messages === NULL) unset($_SESSION['fp_messages']); else $_SESSION['fp_messages'] = $saved_messages;
    }
  }

  /**
   * For a logged-in student, the confirm form takes their name, CWID, email and phone from their
   * account, as server-side "value" elements, never as fields the browser could change.
   */
  public function testConfirmFormUsesTheLoggedInUsersOwnDetails(): void {
    global $user;
    $original_user = clone $user;

    try {
      $this->setEventType('1', 30, 0, 0);
      $GLOBALS['content_cache'][self::EVENT_CID]->title = 'Office visit';
      $_REQUEST['event_type_cid'] = self::EVENT_CID;
      $_REQUEST['date'] = '2030-01-15';
      $_REQUEST['begin_hm'] = '10:00am';

      $this->setCurrentUser(661, '999999999', TRUE, FALSE);
      $user->f_name = 'Test';
      $user->l_name = 'Student <b>';
      $user->email = 'student@example.edu';
      $user->attributes = array();
      $user->permissions = array('access_logged_in_content', 'can_schedule_appointments_with_staff');

      $info = calendar_get_scheduling_student_info();
      $this->assertSame('999999999', $info['cwid']);
      $this->assertSame('Test Student <b>', $info['name']);
      $this->assertSame('student@example.edu', $info['email']);

      $form = calendar_schedule_appointment_confirm_form(1);
      foreach (array('name', 'cwid', 'email', 'phone') as $key) {
        $this->assertSame('value', $form[$key]['type'], $key);
        $this->assertSame($info[$key], $form[$key]['value'], $key);
      }
      $this->assertStringContainsString('999999999', $form['mark_student_info']['value']);
      $this->assertStringContainsString('Student &lt;b&gt;', $form['mark_student_info']['value']);
      $this->assertStringNotContainsString('Student <b>', $form['mark_student_info']['value']);
      $this->assertArrayNotHasKey('mark_login', $form);
    }
    finally {
      $user = $original_user;
      unset($_REQUEST['event_type_cid'], $_REQUEST['date'], $_REQUEST['begin_hm']);
    }
  }

  /**
   * Booking only uses an event type which exists, is enabled, is not deleted, and belongs to the
   * faculty member being booked.  Otherwise the confirm form, the schedule page and validation all
   * refuse it, instead of building a broken form (with PHP warnings).
   */
  public function testBookingRefusesMissingOtherFacultysOrDisabledEventTypes(): void {
    global $user;
    $original_user = clone $user;
    $saved_errors = $_SESSION['fp_form_errors'] ?? NULL;
    $saved_messages = $_SESSION['fp_messages'] ?? NULL;

    try {
      $this->setEventType('1', 30, 0, 0);
      $this->assertIsObject(calendar_load_event_type_for_faculty(self::EVENT_CID, '1'));
      $this->assertFalse(calendar_load_event_type_for_faculty(0, '1'));
      $this->assertFalse(calendar_load_event_type_for_faculty(self::EVENT_CID, '2'));
      $this->assertFalse(calendar_load_event_type_for_faculty(self::EVENT_CID, ''));

      $GLOBALS['content_cache'][self::EVENT_CID]->field__enabled = array('value' => 'disabled');
      $this->assertFalse(calendar_load_event_type_for_faculty(self::EVENT_CID, '1'));

      $this->setEventType('1', 30, 0, 0);
      $GLOBALS['content_cache'][self::EVENT_CID]->delete_flag = 1;
      $this->assertFalse(calendar_load_event_type_for_faculty(self::EVENT_CID, '1'));

      $this->setEventType('1', 30, 0, 0);
      $GLOBALS['content_cache'][self::EVENT_CID]->type = 'schedule_appointment';
      $this->assertFalse(calendar_load_event_type_for_faculty(self::EVENT_CID, '1'));

      // A logged-in student following a link with an event type which does not exist.
      $this->setCurrentUser(661, '999999999', TRUE, FALSE);
      $user->permissions = array('access_logged_in_content', 'can_schedule_appointments_with_staff');
      $missing_cid = self::EVENT_CID + 7;
      $_REQUEST['event_type_cid'] = $missing_cid;
      $_REQUEST['date'] = '2030-01-15';
      $_REQUEST['begin_hm'] = '10:00am';

      $form = calendar_schedule_appointment_confirm_form(1);
      $this->assertArrayHasKey('mark_invalid', $form);
      $this->assertArrayNotHasKey('cwid', $form);
      $this->assertArrayNotHasKey('submit_btn', $form);

      foreach (array('2', '3') as $stage) {
        $_REQUEST['stage'] = $stage;
        $html = calendar_display_schedule_appointment_page(1);
        $this->assertStringContainsString('no longer available', $html, "stage $stage");
      }

      $_SESSION['fp_form_errors'] = array();
      $form_state = array('values' => array(
        'faculty_user_id' => 1,
        'event_type_cid' => $missing_cid,
        'schedule_date' => '2030-01-15',
        'schedule_begin_hm' => '10:00am',
        'utc_schedule_time_ts' => strtotime('2030-01-15 16:00:00 UTC'),
      ));
      calendar_schedule_appointment_confirm_form_validate($form, $form_state);
      $this->assertNotEmpty($_SESSION['fp_form_errors']);
    }
    finally {
      $user = $original_user;
      unset($_REQUEST['event_type_cid'], $_REQUEST['date'], $_REQUEST['begin_hm'], $_REQUEST['stage']);
      $_SESSION['fp_form_errors'] = $saved_errors;
      $_SESSION['fp_messages'] = $saved_messages;
    }
  }

  /**
   * The schema 1 update (and a fresh install) gives can_schedule_appointments_with_staff to
   * "authenticated user", but only on sites where no role has it yet.
   */
  public function testScheduleUpdateGrantsPermissionOnlyWhenNoRoleHasIt(): void {
    if (!function_exists('calendar_update')) {
      require_once __DIR__ . '/../../modules/calendar/calendar.install';
    }

    $saved = array();
    $res = db_query("SELECT rid FROM role_permissions WHERE perm = 'can_schedule_appointments_with_staff'");
    while ($cur = db_fetch_array($res)) {
      $saved[] = intval($cur['rid']);
    }

    try {
      db_query("DELETE FROM role_permissions WHERE perm = 'can_schedule_appointments_with_staff'");
      calendar_update(0, 1);
      $rids = array();
      $res = db_query("SELECT rid FROM role_permissions WHERE perm = 'can_schedule_appointments_with_staff'");
      while ($cur = db_fetch_array($res)) {
        $rids[] = intval($cur['rid']);
      }
      $this->assertSame(array(2), $rids);

      // A site which already gave it to some role is left alone.
      db_query("DELETE FROM role_permissions WHERE perm = 'can_schedule_appointments_with_staff'");
      db_query("INSERT INTO role_permissions (rid, perm) VALUES (3, 'can_schedule_appointments_with_staff')");
      $this->assertFalse(calendar_grant_schedule_permission_if_unassigned());
      calendar_update(0, 1);
      $this->assertSame(0, intval(db_result(db_query("SELECT COUNT(*) FROM role_permissions WHERE rid = 2 AND perm = 'can_schedule_appointments_with_staff'"))));

      // A later update does nothing.
      db_query("DELETE FROM role_permissions WHERE perm = 'can_schedule_appointments_with_staff'");
      calendar_update(1, 2);
      $this->assertSame(0, intval(db_result(db_query("SELECT COUNT(*) FROM role_permissions WHERE perm = 'can_schedule_appointments_with_staff'"))));

      $info = file_get_contents(__DIR__ . '/../../modules/calendar/calendar.info');
      $this->assertMatchesRegularExpression('/^schema\s*=\s*1\s*$/m', $info);
    }
    finally {
      db_query("DELETE FROM role_permissions WHERE perm = 'can_schedule_appointments_with_staff'");
      foreach ($saved as $rid) {
        db_query("INSERT INTO role_permissions (rid, perm) VALUES (?, 'can_schedule_appointments_with_staff')", array($rid));
      }
    }
  }

  /**
   * Only an appointment can be canceled, and only by someone who is allowed to cancel it.
   */
  public function testCancelAppointmentAccessChecksTypeAndRecord(): void {
    global $user;
    $this->setAppointment(self::EVENT_CID, 'appointment', 'CAL_STUDENT', 'CAL_FACULTY');
    $this->setAppointment(self::UNAVAIL_CID, 'engagement', 'CAL_STUDENT', 'CAL_FACULTY');
    $user->permissions = array('access_logged_in_content', 'can_cancel_own_appointments');

    $this->setCurrentUser(987665, 'CAL_STUDENT', TRUE, FALSE);
    $this->assertTrue(calendar_access_can_cancel_appointment(self::EVENT_CID));
    $this->assertFalse(calendar_access_can_cancel_appointment(self::UNAVAIL_CID));
    $this->assertFalse(calendar_access_can_cancel_appointment(2147480000));

    $this->setCurrentUser(987666, 'CAL_FACULTY', FALSE, TRUE);
    $this->assertTrue(calendar_access_can_cancel_appointment(self::EVENT_CID));

    $this->setCurrentUser(987667, 'CAL_OTHER', TRUE, FALSE);
    $this->assertFalse(calendar_access_can_cancel_appointment(self::EVENT_CID));

    // Not even the admin user can cancel something which is not an appointment.
    $this->setCurrentUser(1, 'ADMIN', FALSE, TRUE);
    $this->assertTrue(calendar_access_can_cancel_appointment(self::EVENT_CID));
    $this->assertFalse(calendar_access_can_cancel_appointment(self::UNAVAIL_CID));
  }

  /**
   * The cancel form keeps the appointment's id on the server, and submitting it checks access again
   * before anything is changed or sent.
   */
  public function testCancelAppointmentSubmitRechecksAccess(): void {
    global $user;
    $this->setAppointment(self::EVENT_CID, 'appointment', 'CAL_STUDENT', 'CAL_FACULTY');
    $GLOBALS['content_cache'][self::EVENT_CID]->published = 1;
    $GLOBALS['content_cache'][self::EVENT_CID]->field__appointment_datetime = array('value' => '2030-10-14 15:00:00', 'display_value' => '10/14/2030');

    $form = calendar_confirm_cancel_appointment_form(self::EVENT_CID);
    $this->assertSame('value', $form['cid']['type']);

    $user->permissions = array('access_logged_in_content', 'can_cancel_own_appointments');
    $this->setCurrentUser(987667, 'CAL_OTHER', TRUE, FALSE);
    unset($_SESSION['fp_messages']);
    $form = array('#redirect' => array('path' => 'calendar'));
    $form_state = array('values' => array('cid' => self::EVENT_CID, 'msg' => 'phpunit'));

    calendar_confirm_cancel_appointment_form_submit($form, $form_state);

    $this->assertSame(1, $GLOBALS['content_cache'][self::EVENT_CID]->published);
    $this->assertArrayNotHasKey('query', $form['#redirect']);
    $this->assertStringContainsString('do not have permission', json_encode($_SESSION['fp_messages'] ?? array()));
    $this->assertStringNotContainsString('was cancelled', json_encode($_SESSION['fp_messages'] ?? array()));
  }

  /**
   * Video meeting details become a link only for an https address, and everything is escaped.
   */
  public function testVideoMeetingHtmlEscapesDetails(): void {
    $zoom = json_decode(json_encode(array(
      'id' => 8123456789,
      'join_url' => 'https://example.zoom.us/j/8123456789?pwd=abc&x=1',
      'settings' => array('global_dial_in_numbers' => array(array('number' => '5551234567'))),
    )));
    $html = calendar_get_video_meeting_html($zoom);
    $this->assertStringContainsString("<a href='https://example.zoom.us/j/8123456789?pwd=abc&amp;x=1'>", $html);
    $this->assertStringContainsString('ID: 8123456789', $html);

    // In a calendar invitation, which is not HTML, the address is complete again.
    $ics = str_replace("\r\n\t", '', calendar_ics_split('DESCRIPTION:', $html));
    $this->assertStringContainsString('pwd=abc&x=1', $ics);
    $this->assertStringNotContainsString('&amp;', $ics);

    $teams = (object) array('video_provider' => 'teams', 'joinWebUrl' => 'https://teams.example.com/l/1');
    $html = calendar_get_video_meeting_html($teams);
    $this->assertStringContainsString('Microsoft Teams Meeting', $html);
    $this->assertStringContainsString("<a href='https://teams.example.com/l/1'>", $html);

    foreach (array('javascript:alert(1)', "https://x/' onmouseover='alert(1)", '<script>alert(1)</script>') as $attack) {
      foreach (array('zoom', 'teams') as $provider) {
        $details = json_decode(json_encode(array(
          'id' => $attack,
          'join_url' => $attack,
          'joinWebUrl' => $attack,
          'settings' => array('global_dial_in_numbers' => array(array('number' => $attack))),
        )));
        $html = calendar_get_video_meeting_html($details, $provider);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString("'", $html);
      }
    }

    $this->assertSame('', calendar_get_video_meeting_html(NULL));
    $this->assertSame('', calendar_get_video_meeting_html(array('join_url' => 'https://example.com')));
    $this->assertStringContainsString('Zoom Meeting', calendar_get_video_meeting_html(new stdClass()));
  }

  /**
   * The appointment form ignores video meeting details which came from the browser, and keeps the ones
   * which were already saved.
   */
  public function testAppointmentFormIgnoresSubmittedVideoData(): void {
    global $user;
    $user->f_name = 'Test';
    $user->l_name = 'Faculty';
    $user->settings = array();
    $values = array(
      'cid' => 'new',
      'student_id' => 'Test Student (999999999)',
      'appointment_datetime' => '2030-10-14 15:00:00',
      'appointment_duration_minutes' => 30,
      'video_provider' => '',
      'video_data' => '{"video_provider":"zoom","id":"1","join_url":"javascript:alert(1)"}',
    );

    $form_state = array('values' => $values);
    calendar_appointment_content_form_validate(array(), $form_state);
    $this->assertSame('', $form_state['values']['video_data']);
    $this->assertSame('999999999', $form_state['values']['student_id']);

    $this->setAppointment(self::EVENT_CID, 'appointment', '999999999', 'CAL_FACULTY');
    $GLOBALS['content_cache'][self::EVENT_CID]->field__video_data = array('value' => '{"id":"2"}');
    $values['cid'] = self::EVENT_CID;
    $form_state = array('values' => $values);
    calendar_appointment_content_form_validate(array(), $form_state);
    $this->assertSame('{"id":"2"}', $form_state['values']['video_data']);
    unset($_SESSION['fp_form_errors']);
  }

  /**
   * The appointment's time is worked out from the date and time which were checked, never from the browser.
   */
  public function testAppointmentTimeIsWorkedOutOnTheServer(): void {
    $savedTimezone = $GLOBALS['fp_system_settings']['system_timezone'] ?? NULL;
    global $user;
    $originalUser = clone $user;

    try {
      // A user without a timezone of their own.  India does not change its clocks during the year.
      $user->id = 990078;
      $GLOBALS['fp_system_settings']['system_timezone'] = 'Asia/Kolkata';
      $this->assertSame('Asia/Kolkata', fp_get_user_timezone());
      $this->assertSame(strtotime('2030-01-15 04:30:00 UTC'), calendar_get_utc_time_for_selected_slot('2030-01-15', '10:00am'));
    }
    finally {
      $user = $originalUser;
      $GLOBALS['fp_system_settings']['system_timezone'] = $savedTimezone;
    }

    $code = file_get_contents(__DIR__ . '/../../modules/calendar/calendar.module');
    $this->assertStringNotContainsString("['values']['utc_schedule_time_ts']", $code);
  }

  /**
   * Any user who accepts appointments may enter the address of a calendar feed, so it has to be on the public
   * internet, or on a server which was listed in settings.php.
   */
  public function testCalendarFeedsMustBeOnThePublicInternet(): void {
    unset($GLOBALS['fp_system_settings']['calendar_private_feed_hosts']);

    try {
      $this->assertSame('', calendar_get_ics_url_problem('https://8.8.8.8/calendar.ics'));
      foreach (array('', 'calendar.ics', 'file:///etc/passwd', 'ftp://8.8.8.8/x.ics', 'https:///x.ics') as $url) {
        $this->assertStringContainsString('must begin with https://', calendar_get_ics_url_problem($url), $url);
      }
      foreach (array('http://127.0.0.1/x.ics', 'http://localhost:8080/x.ics', 'https://192.168.1.5/x.ics', 'http://169.254.169.254/latest', 'http://[::1]/x.ics') as $url) {
        $this->assertStringContainsString('private network', calendar_get_ics_url_problem($url), $url);
      }

      $GLOBALS['fp_system_settings']['calendar_private_feed_hosts'] = array(' 192.168.1.5 ', '', array('x'));
      $this->assertSame(array('192.168.1.5'), calendar_get_private_feed_hosts());
      $this->assertSame('', calendar_get_ics_url_problem('https://192.168.1.5/x.ics'));
      $this->assertNotSame('', calendar_get_ics_url_problem('https://192.168.1.6/x.ics'));
    }
    finally {
      unset($GLOBALS['fp_system_settings']['calendar_private_feed_hosts']);
    }

    // The same rule applies when the feed is downloaded, since what the address points to may change later.  (See
    // MiscTest for tests of "public_only" itself.)
    $code = file_get_contents(__DIR__ . '/../../modules/calendar/calendar.module');
    $this->assertSame(1, substr_count($code, 'fp_url_get_contents('));
    $this->assertStringContainsString('fp_url_get_contents($ics, array("public_only" => TRUE, "allowed_hosts" => calendar_get_private_feed_hosts()))', $code);
  }

  /**
   * The feed's address is checked when the "unavailable time" is saved.  It may be blank.
   */
  public function testUnavailableTimeFormChecksTheFeedAddress(): void {
    $form = array('type' => array('value' => 'schedule_unavailable_time'), 'cid' => array('value' => 'new'));
    calendar_form_alter($form, 'content_edit_content_form');
    $this->assertContains('calendar_unavailable_time_content_form_validate', $form['#validate_handlers']);

    foreach (array('' => FALSE, 'https://8.8.8.8/x.ics' => FALSE, 'https://10.0.0.5/x.ics' => TRUE, 'x.ics' => TRUE) as $url => $bool_error) {
      $_SESSION['fp_form_errors'] = array();
      $form_state = array('values' => array('ics_url' => $url));
      calendar_unavailable_time_content_form_validate($form, $form_state);
      $this->assertSame($bool_error, count($_SESSION['fp_form_errors']) > 0, $url);
    }
    unset($_SESSION['fp_form_errors']);
  }
}
