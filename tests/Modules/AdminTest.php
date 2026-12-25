<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests for Admin navigation, permissions, and urgent-message configuration.
 */
class AdminTest extends FlightPathTestCase {

  private bool $urgentMessageExisted;
  private mixed $originalUrgentMessage;

  protected function setUp(): void {
    parent::setUp();

    if (!function_exists('admin_menu')) {
      require_once __DIR__ . '/../../modules/admin/admin.module';
    }
    require_once __DIR__ . '/../../modules/admin/admin.groups.inc';

    $this->urgentMessageExisted = variable_exists('urgent_msg');
    $this->originalUrgentMessage = variable_get('urgent_msg', '');
  }

  protected function tearDown(): void {
    if ($this->urgentMessageExisted) {
      variable_set('urgent_msg', $this->originalUrgentMessage);
    }
    else {
      variable_delete('urgent_msg');
    }

    parent::tearDown();
  }

  /**
   * Confirms the Admin Tools, console, watchdog, and urgent-message routes
   * retain the callbacks and permissions that separate sensitive functions.
   */
  public function testMenuDefinesProtectedAdministrationRoutes(): void {
    $items = admin_menu();

    $this->assertSame('admin_display_tools_screen', $items['admin-tools']['page_callback']);
    $this->assertSame(array('can_access_admin_tools'), $items['admin-tools']['access_arguments']);
    $this->assertSame('admin_display_main', $items['admin-tools/admin']['page_callback']);
    $this->assertSame(array('can_access_admin'), $items['admin-tools/admin']['access_arguments']);
    $this->assertSame('fp_render_form', $items['admin/config/urgent-message']['page_callback']);
    $this->assertSame(array('admin_urgent_message_form', 'system_settings'), $items['admin/config/urgent-message']['page_arguments']);
    $this->assertSame(array('display_watchdog'), $items['admin/config/watchdog']['access_arguments']);
  }

  /**
   * Ensures the urgent-message form returns the saved message administrators
   * intend to display globally, rather than replacing it with a blank value.
   */
  public function testUrgentMessageFormUsesStoredMessage(): void {
    variable_set('urgent_msg', 'Scheduled maintenance at 9 PM.');

    $form = admin_urgent_message_form();

    $this->assertSame('markup', $form['mark_top']['type']);
    $this->assertStringContainsString('all users', strip_tags($form['mark_top']['value']));
    $this->assertSame('textarea', $form['urgent_msg']['type']);
    $this->assertSame('Scheduled maintenance at 9 PM.', $form['urgent_msg']['value']);
  }

  /**
   * Confirms administration permissions distinguish console access, data entry,
   * publishing drafts, and sensitive watchdog-log visibility.
   */
  public function testPermissionDefinesAdministrationCapabilities(): void {
    $permissions = admin_perm();

    $this->assertArrayHasKey('can_access_admin_tools', $permissions);
    $this->assertArrayHasKey('can_edit_data_entry', $permissions);
    $this->assertArrayHasKey('can_apply_draft_changes', $permissions);
    $this->assertArrayHasKey('display_watchdog', $permissions);
    $this->assertSame('Access administrative console', $permissions['can_access_admin']['title']);
  }

  /**
   * Confirms the watchdog filter uses a GET Form API submission and reflects
   * its URL-based filter values.
   */
  public function testWatchdogFilterFormUsesGetValues(): void {
    $getWasArray = is_array($_GET);
    $originalGet = $getWasArray ? $_GET : NULL;
    if (!$getWasArray) $_GET = array();
    try {
      $_GET['type_filter'] = 'admin';
      $_GET['sev_filter'] = (string) WATCHDOG_ERROR;
      $_GET['start_datetime'] = '2026-11-01T08:30';
      $_GET['end_datetime'] = '2026-11-02T17:15';

      $form = fp_get_form('admin_watchdog_filter_form');

      $this->assertSame('GET', $form['#submit_method']);
      $this->assertSame('admin', $form['type_filter']['value']);
      $this->assertSame((string) WATCHDOG_ERROR, $form['sev_filter']['value']);
      $this->assertSame('datetime-local', $form['start_datetime']['type']);
      $this->assertSame('2026-11-01T08:30', $form['start_datetime']['value']);
      $this->assertSame('2026-11-02T17:15', $form['end_datetime']['value']);
      $this->assertSame('submit', $form['apply_btn']['type']);
      $this->assertSame('submit', $form['reset_btn']['type']);
    }
    finally {
      if ($getWasArray) $_GET = $originalGet; else unset($_GET);
    }
  }

  /**
   * Confirms watchdog filter submissions redirect to a canonical list URL.
   */
  public function testWatchdogFilterFormSubmitBuildsFilterRedirect(): void {
    $form = array();
    $formState = array(
      'values' => array(
        'apply_btn' => 'Apply',
        'reset_btn' => '',
        'type_filter' => 'admin',
        'sev_filter' => (string) WATCHDOG_ERROR,
        'start_datetime' => '2026-11-01T08:30',
        'end_datetime' => '2026-11-02T17:15',
      ),
    );

    admin_watchdog_filter_form_submit($form, $formState);

    $this->assertSame(
      array(
        'path' => 'admin/config/watchdog',
        'query' => 'type_filter=admin&sev_filter=' . WATCHDOG_ERROR . '&start_datetime=2026-11-01T08%3A30&end_datetime=2026-11-02T17%3A15',
      ),
      $form['#redirect']
    );

    $formState['values']['apply_btn'] = '';
    $formState['values']['reset_btn'] = 'Reset';
    admin_watchdog_filter_form_submit($form, $formState);

    $this->assertSame('', $form['#redirect']['query']);
  }

  /**
   * Confirms watchdog date filter values must be valid local datetimes.
   */
  public function testWatchdogDatetimeFilterValidation(): void {
    $start = admin_watchdog_datetime_to_timestamp('2026-11-01T08:30');
    $end = admin_watchdog_datetime_to_timestamp('2026-11-01T09:30');

    $this->assertIsInt($start);
    $this->assertIsInt($end);
    $this->assertGreaterThan($start, $end);
    $this->assertFalse(admin_watchdog_datetime_to_timestamp('2026-11-01 08:30'));
    $this->assertFalse(admin_watchdog_datetime_to_timestamp('not a datetime'));
  }

  /**
   * Confirms Admin's large-list difference helper retains duplicate source
   * values while excluding every value already present in the comparison list.
   */
  public function testArrayDiffHandlesDuplicateAcademicRecordIds(): void {
    $this->assertSame(
      array('degree-1', 'degree-1', 'degree-3'),
      admin_array_diff(array('degree-1', 'degree-2', 'degree-1', 'degree-3'), array('degree-2', 'degree-4'))
    );
    $this->assertSame(array(), admin_array_diff(array('degree-2'), array('degree-2')));
  }

  /**
   * Ensures the requested catalog year is preserved when valid, but an absent
   * or earlier value falls back to the configured earliest catalog year.
   */
  public function testCatalogYearUsesRequestOrConfiguredEarliestFallback(): void {
    global $current_student_id;
    $variableExisted = variable_exists('earliest_catalog_year');
    $originalVariable = variable_get('earliest_catalog_year', NULL);
    $requestWasArray = is_array($_REQUEST);
    $originalRequest = $requestWasArray ? $_REQUEST : NULL;
    if (!$requestWasArray) $_REQUEST = array();
    $currentStudentExisted = array_key_exists('current_student_id', $GLOBALS);
    $originalCurrentStudent = $GLOBALS['current_student_id'] ?? NULL;
    try {
      $current_student_id = '';
      variable_set('earliest_catalog_year', 2024);
      unset($_REQUEST['de_catalog_year']);
      $this->assertSame(2024, intval(admin_get_de_catalog_year()));
      $_REQUEST['de_catalog_year'] = 2023;
      $this->assertSame(2024, intval(admin_get_de_catalog_year()));
      $_REQUEST['de_catalog_year'] = 2026;
      $this->assertSame(2026, intval(admin_get_de_catalog_year()));
      $_REQUEST['de_catalog_year'] = 2023;
      $this->assertSame(2023, intval(admin_get_de_catalog_year(FALSE)));
    }
    finally {
      if ($variableExisted) variable_set('earliest_catalog_year', $originalVariable); else variable_delete('earliest_catalog_year');
      if ($requestWasArray) $_REQUEST = $originalRequest; else unset($_REQUEST);
      if ($currentStudentExisted) $GLOBALS['current_student_id'] = $originalCurrentStudent; else unset($GLOBALS['current_student_id']);
    }
  }

  /**
   * Verifies Admin menu token replacement retains catalog and watchdog filter
   * context, including rejecting array-shaped pagination input.
   */
  public function testMenuReplacementPatternsUseCatalogAndScalarFilters(): void {
    $requestWasArray = is_array($_REQUEST);
    $originalRequest = $requestWasArray ? $_REQUEST : NULL;
    if (!$requestWasArray) $_REQUEST = array();
    $getWasArray = is_array($_GET);
    $originalGet = $getWasArray ? $_GET : NULL;
    if (!$getWasArray) $_GET = array();
    try {
      $_REQUEST['de_catalog_year'] = 2031;
      $_GET['sev_filter'] = 'error';
      $_GET['type_filter'] = 'admin';
      $_GET['page'] = '4';
      $this->assertSame(
        'query?year=2031&severity=error&type=admin&page=4',
        admin_menu_handle_replacement_pattern('query?year=%DE_CATALOG_YEAR%&severity=%SEV_FILTER%&type=%TYPE_FILTER%&page=%PAGE%')
      );

      $_GET['page'] = array('unexpected');
      $this->assertSame(
        'query?page=',
        admin_menu_handle_replacement_pattern('query?page=%PAGE%')
      );
    }
    finally {
      if ($requestWasArray) $_REQUEST = $originalRequest; else unset($_REQUEST);
      if ($getWasArray) $_GET = $originalGet; else unset($_GET);
    }
  }

  /**
   * Confirms the course inventory cache can only be rebuilt by a user holding
   * its own permission, through a form which asks for the Apply Draft Changes
   * password.
   */
  public function testRebuildCourseInventoryCacheRequiresItsOwnPermissionAndPasscode(): void {
    $items = admin_menu();
    $this->assertSame('fp_render_form', $items['admin/rebuild-course-inventory-cache']['page_callback']);
    $this->assertSame(array('admin_rebuild_course_inventory_cache_form'), $items['admin/rebuild-course-inventory-cache']['page_arguments']);
    $this->assertSame(array('can_rebuild_course_inventory_cache'), $items['admin/rebuild-course-inventory-cache']['access_arguments']);

    $permissions = admin_perm();
    $this->assertArrayHasKey('can_rebuild_course_inventory_cache', $permissions);
    // It is not the same permission as applying draft changes.
    $this->assertNotSame($items['admin/apply-draft-changes']['access_arguments'], $items['admin/rebuild-course-inventory-cache']['access_arguments']);

    $form = admin_rebuild_course_inventory_cache_form();
    $this->assertSame('password', $form['passcode']['type']);
    $this->assertTrue($form['passcode']['required']);
    $this->assertSame('submit', $form['submit']['type']);

    $passcodeExisted = variable_exists('admin_transfer_passcode');
    $originalPasscode = variable_get('admin_transfer_passcode', NULL);
    try {
      variable_set('admin_transfer_passcode', 'phpunit-rebuild-pass');

      unset($_SESSION['fp_form_errors']);
      $form_state = array('values' => array('passcode' => 'not-the-password'));
      admin_rebuild_course_inventory_cache_form_validate($form, $form_state);
      $this->assertTrue(form_has_errors());
      $this->assertSame('passcode', $_SESSION['fp_form_errors'][0]['name']);

      unset($_SESSION['fp_form_errors']);
      $form_state = array('values' => array());
      admin_rebuild_course_inventory_cache_form_validate($form, $form_state);
      $this->assertTrue(form_has_errors());

      unset($_SESSION['fp_form_errors']);
      $form_state = array('values' => array('passcode' => 'phpunit-rebuild-pass'));
      admin_rebuild_course_inventory_cache_form_validate($form, $form_state);
      $this->assertFalse(form_has_errors());
    }
    finally {
      unset($_SESSION['fp_form_errors']);
      if ($passcodeExisted) variable_set('admin_transfer_passcode', $originalPasscode); else variable_delete('admin_transfer_passcode');
    }
  }

  /**
   * Confirms a rebuild throws away a cache file which belongs to some other
   * database and writes a new one from the courses table, and that the batch
   * operation refuses to do so for a user without the permission.
   *
   * The files path is pointed at a temporary directory, so the real cache file
   * (which a site served from this same working copy would be using) is never
   * touched.
   */
  public function testRebuildCourseInventoryCacheReplacesStaleFileFromDatabase(): void {
    global $user;

    // A course the rebuild is expected to cache.  It only caches recent catalog years (and 1900).
    $course_id = intval(db_result(db_query('SELECT course_id FROM courses
                                            WHERE delete_flag = 0 AND exclude = 0
                                            AND (catalog_year >= ? OR catalog_year = 1900)
                                            LIMIT 1', array(intval(date('Y')) - 9))));
    if ($course_id === 0) {
      $this->markTestSkipped('The test database has no courses in the catalog years which are cached.');
    }

    $originalUser = $user;
    $originalPath = $GLOBALS['fp_system_settings']['file_system_path'];
    $variableExisted = variable_exists('cache_course_inventory_last_generated');
    $originalVariable = variable_get('cache_course_inventory_last_generated', NULL);
    $sessionKeys = array('fp_cache_course_inventory_last_generated', 'fp_cache_course_inventory');
    $originalSession = array();
    foreach ($sessionKeys as $key) {
      if (array_key_exists($key, $_SESSION)) {
        $originalSession[$key] = $_SESSION[$key];
      }
    }
    $inventoryExisted = isset($GLOBALS['fp_course_inventory']);
    $originalInventory = $GLOBALS['fp_course_inventory'] ?? NULL;

    $tmp = sys_get_temp_dir() . '/fp_phpunit_inventory_' . uniqid();
    mkdir($tmp . '/custom/files/cache_data', 0777, TRUE);
    $file = $tmp . '/custom/files/cache_data/courses_serialized.info';
    $stale = array(1999999999 => array(0 => array('subject_id' => 'ZZZZ', 'course_num' => '9999')));
    file_put_contents($file, serialize($stale));

    try {
      $GLOBALS['fp_system_settings']['file_system_path'] = $tmp;
      $this->assertSame($tmp . '/custom/files', fp_get_files_path());
      variable_set('cache_course_inventory_last_generated', 1700000000);

      // A user without the permission cannot run the batch operation.  Nothing is changed.
      $user = new stdClass();
      $user->id = 987603;
      $user->cwid = 'PHPUNIT-ADMIN';
      $user->permissions = array('can_apply_draft_changes');
      $batch = array();
      admin_rebuild_course_inventory_cache_perform_batch_operation($batch);
      $this->assertTrue($batch['results']['finished']);
      $this->assertSame(serialize($stale), file_get_contents($file));
      $this->assertSame(1700000000, intval(variable_get('cache_course_inventory_last_generated', 0)));

      // With the permission, the stale file is replaced from the database, even though the stale
      // courses had already been loaded into this request.
      $user->permissions = array('can_rebuild_course_inventory_cache');
      $GLOBALS['fp_course_inventory'] = $stale;
      $before = time();
      $batch = array();
      admin_rebuild_course_inventory_cache_perform_batch_operation($batch);
      $this->assertTrue($batch['results']['finished']);
      $this->assertSame(1, $batch['results']['total']);
      $this->assertSame(1, $batch['results']['current']);

      clearstatcache();
      $inventory = unserialize(file_get_contents($file), array('allowed_classes' => FALSE));
      $this->assertIsArray($inventory);
      $this->assertArrayNotHasKey(1999999999, $inventory);
      $this->assertArrayHasKey($course_id, $inventory);
      $this->assertNotSame('', (string) $inventory[$course_id][0]['subject_id']);

      // Other sessions find out through the variable, which no longer matches theirs.
      $generated = intval(variable_get('cache_course_inventory_last_generated', 0));
      $this->assertGreaterThanOrEqual($before, $generated);
      $this->assertSame($generated, intval($_SESSION['fp_cache_course_inventory_last_generated']));
      $_SESSION['fp_cache_course_inventory_last_generated'] = 1700000000;
      $this->assertTrue(system_check_course_inventory_should_be_reloaded());

      // The helper reports failure if no file could be written.
      $GLOBALS['fp_system_settings']['file_system_path'] = $tmp . '/does-not-exist';
      $this->assertFalse(@admin_rebuild_course_inventory_cache());
    }
    finally {
      $GLOBALS['fp_system_settings']['file_system_path'] = $originalPath;
      $user = $originalUser;
      if ($variableExisted) variable_set('cache_course_inventory_last_generated', $originalVariable); else variable_delete('cache_course_inventory_last_generated');
      foreach ($sessionKeys as $key) {
        if (array_key_exists($key, $originalSession)) $_SESSION[$key] = $originalSession[$key]; else unset($_SESSION[$key]);
      }
      if ($inventoryExisted) $GLOBALS['fp_course_inventory'] = $originalInventory; else unset($GLOBALS['fp_course_inventory']);
      unset($GLOBALS['cache_course_inventory']);
      unset($GLOBALS['fp_course_inventory_is_complete']);

      foreach (array($file, $tmp . '/custom/files/cache_data/.htaccess') as $path) {
        if (file_exists($path)) unlink($path);
      }
      foreach (array('/custom/files/cache_data', '/custom/files', '/custom', '') as $dir) {
        if (is_dir($tmp . $dir)) rmdir($tmp . $dir);
      }
    }
  }

  /**
   * Ensures de_catalog_year from the request is always a whole number (FP-35), and the
   * admin replacement patterns URL-encode the request values they put into links.
   */
  public function testDeCatalogYearIsAWholeNumberAndPatternsAreUrlEncoded(): void {
    $_REQUEST['de_catalog_year'] = '2020"><script>alert(1)</script>';
    $this->assertSame(2020, admin_get_de_catalog_year(FALSE));
    $_REQUEST['de_catalog_year'] = '2021';
    $this->assertSame(2021, admin_get_de_catalog_year(FALSE));
    $_REQUEST['de_catalog_year'] = array('2021');
    $this->assertSame('', admin_get_de_catalog_year(FALSE));
    unset($_REQUEST['de_catalog_year']);
    $this->assertSame('', admin_get_de_catalog_year(FALSE));

    $_GET['sev_filter'] = "x' onmouseover='alert(1)";
    $_GET['type_filter'] = 'a&b=c';
    $_GET['page'] = '2"><b>';
    $this->assertSame(
      'a=x%27%20onmouseover%3D%27alert%281%29&b=a%26b%3Dc&p=2%22%3E%3Cb%3E',
      admin_menu_handle_replacement_pattern('a=%SEV_FILTER%&b=%TYPE_FILTER%&p=%PAGE%')
    );

    $_GET['sev_filter'] = array('x');
    $_GET['type_filter'] = array('x');
    $_GET['page'] = array('x');
    $this->assertSame('a=&b=&p=', admin_menu_handle_replacement_pattern('a=%SEV_FILTER%&b=%TYPE_FILTER%&p=%PAGE%'));

    $_REQUEST['de_catalog_year'] = '2022<b>';
    $this->assertSame('y=2022', admin_menu_handle_replacement_pattern('y=%DE_CATALOG_YEAR%'));
  }

  /**
   * The browser cannot choose a different degree than the one in the address of the page.
   */
  public function testEditDegreeFormKeepsTheDegreeOnTheServer(): void {
    if (!function_exists('admin_edit_degree_form')) {
      require_once __DIR__ . '/../../modules/admin/admin.degrees.inc';
    }
    $form = admin_edit_degree_form('5450264', '2006');

    foreach (array('degree_id', 'major_code', 'de_catalog_year') as $name) {
      $this->assertSame('value', $form[$name]['type'], $name);
    }
    $this->assertSame('5450264', (string) $form['degree_id']['value']);
  }


  /**
   * What is logged often comes from the browser, so a log entry's details are made safe to display.  The
   * simple formatting of our own messages is kept.
   */
  public function testWatchdogEntryIsSafeToDisplay(): void {
    $saved = array('HTTP_REFERER' => $_SERVER['HTTP_REFERER'] ?? NULL, 'REQUEST_URI' => $_SERVER['REQUEST_URI'] ?? NULL);
    $_SERVER['HTTP_REFERER'] = "https://example.com/'><script>1</script>";
    $_SERVER['REQUEST_URI'] = '/login?a=1&current_student_id=2&b=<img src=x onerror=2>';

    try {
      $message = "@user has <b>not</b> logged in.<br><pre>line 1\n  line 2</pre><em style='color:red' onclick='6'>note</em>";
      $variables = array('@user' => '<script>3</script><img src=x onerror=4><a href="https://example.com">link</a>');
      watchdog('phpunit_log', $message, $variables, WATCHDOG_ALERT, '<svg onload=5>extra <b>data</b>');
      $wid = db_result(db_query("SELECT MAX(wid) FROM watchdog WHERE type = 'phpunit_log'"));
      $html = admin_display_watchdog_entry($wid);

      foreach (array('<script', '<img', '<svg', '<a ', 'style=', 'onclick=') as $unsafe) {
        $this->assertStringNotContainsString($unsafe, $html);
      }
      $this->assertStringContainsString("has <b>not</b> logged in.<br><pre>line 1\n  line 2</pre><em>note</em>", $html);
      $this->assertStringContainsString('extra <b>data</b>', $html);
      $this->assertStringContainsString('/login?a=1&amp;current_student_id=2&amp;b=&lt;img', $html);
      $this->assertStringContainsString('https://example.com/&#039;&gt;&lt;script&gt;', $html);

      // A message without placeholders works too.
      watchdog('phpunit_log', 'Plain <i>message</i>, where 1 < 2');
      $wid = db_result(db_query("SELECT MAX(wid) FROM watchdog WHERE type = 'phpunit_log'"));
      $this->assertStringContainsString('Plain <i>message</i>, where 1 &lt; 2', admin_display_watchdog_entry($wid));
    }
    finally {
      db_query("DELETE FROM watchdog WHERE type = 'phpunit_log'");
      foreach ($saved as $key => $value) {
        if ($value === NULL) {
          unset($_SERVER[$key]);
        }
        else {
          $_SERVER[$key] = $value;
        }
      }
    }

    // A badly encoded character does not make the text disappear.
    $html = admin_get_safe_watchdog_html("caf\xE9 <script>");
    $this->assertStringContainsString('caf', $html);
    $this->assertStringNotContainsString('<script', $html);
  }



  /**
   * The wfpm module's click-to-open output only needs div and span tags, with these attributes.
   */
  public function testWatchdogEntryKeepsClickToOpenMarkup(): void {
    $html = "<div class='wfpm-html-print-r-selector' data-openup='abc123'><span class='wfpm-html-print-r-var-name'>name</span></div>"
            . "<div class='wfpm-html-print-r-var-value' id='wfpm-html-print-r-var-value-abc123'>1 &lt; 2 &amp; 3</div>";

    $this->assertSame($html, admin_get_safe_watchdog_html($html));
  }



  /**
   * The list of log entries shows the message, type, and user name as plain text.
   */
  public function testWatchdogListIsSafeToDisplay(): void {
    global $user;
    $saved_user = $user;
    $saved_get = $_GET;
    $type = 'phpunit<b>log';

    try {
      $user = clone $saved_user;
      $user->name = 'phpunit<img src=x onerror=1>';
      watchdog($type, 'Message <script>2</script>from @name', array('@name' => '<svg onload=3>phpunit'));
      $_GET = array('q' => 'admin/config/watchdog', 'type_filter' => $type);
      $html = admin_display_watchdog();

      foreach (array('<script>2', '<img src=x', '<svg', "<td valign='top'>phpunit<b>") as $unsafe) {
        $this->assertStringNotContainsString($unsafe, $html);
      }
      $this->assertStringContainsString('from phpunit', $html);
      $this->assertStringContainsString("<td valign='top'>phpunit&lt;b&gt;log</td>", $html);
      $this->assertStringContainsString("<td valign='top'>phpunit&lt;img src=x onerror=1&gt;</td>", $html);
    }
    finally {
      $user = $saved_user;
      $_GET = $saved_get;
      db_query("DELETE FROM watchdog WHERE type = ?", array($type));
    }
  }

}
