<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests for System module navigation, permissions, and block regions.
 */
class SystemModuleTest extends FlightPathTestCase {

  protected function setUp(): void {
    parent::setUp();

    if (!function_exists('system_menu')) {
      require_once __DIR__ . '/../../modules/system/system.module';
    }

    // MFA uses the user module's token and attribute functions.
    if (!function_exists('user_token_create')) {
      require_once __DIR__ . '/../../modules/user/user.module';
    }
  }

  /**
   * Confirms public entry pages and logged-in dashboard routes retain their
   * intended callbacks and access behavior.
   */
  public function testMenuDefinesDashboardAndAuthenticationRoutes(): void {
    $items = system_menu();

    $this->assertSame('system_display_dashboard_page', $items['main']['page_callback']);
    $this->assertTrue($items['main']['access_callback']);
    $this->assertSame(MENU_TYPE_NORMAL_ITEM, $items['main']['type']);
    $this->assertSame('system_display_login_page', $items['login']['page_callback']);
    $this->assertTrue($items['login']['access_callback']);
    $this->assertSame('fp_render_form', $items['mfa-login']['page_callback']);
    $this->assertSame(array('system_mfa_login_form'), $items['mfa-login']['page_arguments']);
    $this->assertSame(array('access_logged_in_content'), $items['render-advising-snapshot-for-iframe']['access_arguments']);
  }

  /**
   * Ensures cache, cron, module, status, and system-settings routes are each
   * guarded by their distinct administration permission.
   */
  public function testMenuDefinesProtectedSystemAdministrationRoutes(): void {
    $items = system_menu();

    $this->assertSame(array('clear_system_cache'), $items['admin-tools/clear-cache']['access_arguments']);
    $this->assertSame(array('administer_modules'), $items['admin/db-updates']['access_arguments']);
    $this->assertSame(array('run_cron'), $items['admin/config/run-cron']['access_arguments']);
    $this->assertSame(array('view_system_status'), $items['admin/config/status']['access_arguments']);
    $this->assertSame(array('de_can_administer_system_settings'), $items['admin/config/system-settings']['access_arguments']);
    $this->assertSame(array('de_can_administer_school_data'), $items['admin/config/school-data']['access_arguments']);
    $this->assertSame(array('administer_modules'), $items['admin/config/modules']['access_arguments']);
    $this->assertSame(array('execute_php'), $items['admin/config/execute-php']['access_arguments']);
  }

  /**
   * Confirms the admin actions that run on a plain GET link require a
   * per-session token, so another site cannot trigger them through a
   * logged-in administrator's browser.
   */
  public function testMenuRequiresTokensForStateChangingAdminLinks(): void {
    $items = system_menu();

    foreach (array('admin-tools/clear-cache', 'admin/config/run-cron', 'admin/config/clear-menu-cache', 'system/uninstall-module') as $path) {
      $this->assertTrue(!empty($items[$path]['page_settings']['token_required']), "$path should require a token.");
    }

    // The form handler is protected by the form_build_id stored in the session,
    // not by a URL token, and pages that only display content need no token.
    $this->assertTrue(empty($items['system-handle-form-submit']['page_settings']['token_required']));
    $this->assertTrue(empty($items['admin/config/status']['page_settings']['token_required']));
  }

  /**
   * Ensures the schema 9 update replaces a guessable site token with a
   * 64-character random value, and that system.info declares that schema
   * so existing installations run it.
   */
  public function testSchemaNineUpdateReplacesSiteToken(): void {
    if (!function_exists('system_update')) {
      require_once __DIR__ . '/../../modules/system/system.install';
    }

    $info = file_get_contents(__DIR__ . '/../../modules/system/system.info');
    $this->assertSame(1, preg_match('/^schema\s*=\s*(\d+)/m', $info, $matches));
    $this->assertGreaterThanOrEqual(9, intval($matches[1]));

    $original = variable_get('site_token', '');
    $old_token = md5('a guessable old site token');

    try {
      variable_set('site_token', $old_token);

      system_update(8, 9);

      $new_token = variable_get('site_token', '');
      $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $new_token);
      $this->assertNotSame($old_token, $new_token);
      $this->assertSame($new_token, fp_token());
    }
    finally {
      if ($original === '') {
        variable_delete('site_token');
      }
      else {
        variable_set('site_token', $original);
      }
    }
  }

  /**
   * Confirms System registers the main and login block regions needed by themes
   * to place blocks consistently on authenticated and login pages.
   */
  public function testBlockRegionsDefineMainAndLoginLayouts(): void {
    $regions = system_block_regions();

    $this->assertSame('Main Tab', $regions['system_main']['title']);
    $this->assertSame(array('left_col', 'right_col'), array_keys($regions['system_main']['regions']));
    $this->assertSame('Login Page', $regions['system_login']['title']);
    $this->assertSame(array('top', 'left_col', 'right_col', 'bottom'), array_keys($regions['system_login']['regions']));
  }

  /**
   * Verifies sensitive module administration, PHP execution, and debug access
   * are administrator-restricted while normal signed-in access is separately defined.
   */
  public function testPermissionDefinesSystemAdministrationRestrictions(): void {
    $permissions = system_perm();

    $this->assertArrayHasKey('access_logged_in_content', $permissions);
    $this->assertArrayHasKey('administer_modules', $permissions);
    $this->assertArrayHasKey('execute_php', $permissions);
    $this->assertArrayHasKey('run_cron', $permissions);
    $this->assertTrue($permissions['administer_modules']['admin_restricted']);
    $this->assertTrue($permissions['execute_php']['admin_restricted']);
    $this->assertTrue($permissions['view_fpm_debug']['admin_restricted']);
  }
  /**
   * Verifies public login, logout, and contact routes retain their intended
   * callbacks and popup/access contracts.
   */
  public function testMenuDefinesPublicAndProtectedUtilityRoutes(): void {
    $items = system_menu();

    $this->assertSame('system_display_login_help_page', $items['login-help']['page_callback']);
    $this->assertTrue($items['login-help']['access_callback']);
    $this->assertSame('system_display_disable_login_page', $items['disable-student-login']['page_callback']);
    $this->assertSame(array('student'), $items['disable-student-login']['page_arguments']);
    $this->assertSame('system_handle_logout', $items['logout']['page_callback']);
    $this->assertSame(array('access_popup_report_contact'), $items['popup-report-contact']['access_arguments']);
    $this->assertTrue($items['popup-report-contact']['page_settings']['page_is_popup']);
  }

  /**
   * Ensures whitelist parsing ignores comments and blank lines while retaining
   * both submitted and lowercase email-style entries for lookup.
   */
  public function testUserWhitelistParsesEntriesCommentsAndCaseVariants(): void {
    $existed = variable_exists('user_whitelist');
    $original = variable_get('user_whitelist', NULL);
    try {
      variable_set('user_whitelist', "# administrators\nAdmin@Example.edu\n\nstudent@example.edu");
      $this->assertSame(
        array('Admin@Example.edu', 'admin@example.edu', 'student@example.edu', 'student@example.edu'),
        system_get_user_whitelist()
      );
      variable_set('user_whitelist', "\n# comment only");
      $this->assertFalse(system_get_user_whitelist());
    }
    finally {
      if ($existed) variable_set('user_whitelist', $original); else variable_delete('user_whitelist');
    }
  }

  /**
   * Confirms cache freshness compares session and persisted timestamps so an
   * outdated inventory is reloaded while matching values reuse the cache.
   */
  public function testCourseInventoryReloadCheckUsesPersistedTimestamp(): void {
    $variableExisted = variable_exists('cache_course_inventory_last_generated');
    $originalVariable = variable_get('cache_course_inventory_last_generated', NULL);
    $sessionExisted = array_key_exists('fp_cache_course_inventory_last_generated', $_SESSION);
    $originalSession = $_SESSION['fp_cache_course_inventory_last_generated'] ?? NULL;
    try {
      variable_set('cache_course_inventory_last_generated', 1700000000);
      $_SESSION['fp_cache_course_inventory_last_generated'] = 1700000000;
      $this->assertFalse(system_check_course_inventory_should_be_reloaded());
      $_SESSION['fp_cache_course_inventory_last_generated'] = 1699999999;
      $this->assertTrue(system_check_course_inventory_should_be_reloaded());

      // A session which has just logged in has no timestamp at all.  That means "reload", without a PHP warning.
      unset($_SESSION['fp_cache_course_inventory_last_generated']);
      $warnings = array();
      set_error_handler(function ($severity, $message) use (&$warnings) {
        $warnings[] = $message;
        return TRUE;
      });
      try {
        $this->assertTrue(system_check_course_inventory_should_be_reloaded());
      }
      finally {
        restore_error_handler();
      }
      $this->assertSame(array(), $warnings);
    }
    finally {
      if ($variableExisted) variable_set('cache_course_inventory_last_generated', $originalVariable); else variable_delete('cache_course_inventory_last_generated');
      if ($sessionExisted) $_SESSION['fp_cache_course_inventory_last_generated'] = $originalSession; else unset($_SESSION['fp_cache_course_inventory_last_generated']);
    }
  }

  /**
   * Verifies generated private-directory rules deny direct access and prevent
   * cached files from being interpreted as executable server scripts.
   */
  public function testPrivateHtaccessDeniesAccessAndScriptExecution(): void {
    $rules = system_get_private_htaccess();

    $this->assertStringContainsString('Require all denied', $rules);
    $this->assertStringContainsString('Deny from all', $rules);
    $this->assertStringContainsString('Options None', $rules);
    $this->assertStringContainsString('SetHandler FlightPath_Security_Do_Not_Remove_See_SA_2006_006', $rules);
  }

  /**
   * The public-folder variant allows downloads, but still never runs scripts (FP-18).
   */
  public function testPublicFilesHtaccessAllowsDownloadsButNoScripts(): void {
    $rules = system_get_private_htaccess(FALSE);

    $this->assertStringContainsString('Require all granted', $rules);
    $this->assertStringNotContainsString('Require all denied', $rules);
    $this->assertStringNotContainsString('Deny from all', $rules);
    $this->assertStringContainsString('SetHandler FlightPath_Security_Do_Not_Remove_See_SA_2006_006', $rules);
    $this->assertStringContainsString('<IfModule mod_php.c>', $rules);
    $this->assertStringContainsString('php_flag engine off', $rules);
    $this->assertStringContainsString('<IfModule mod_php.c>', system_get_private_htaccess());
  }

  /**
   * system_protect_files_directory() writes the .htaccess only into an existing directory which
   * does not have one, so an administrator's own file is never replaced.
   */
  public function testProtectFilesDirectoryWritesOnlyAMissingHtaccess(): void {
    $dir = sys_get_temp_dir() . '/fp_protect_' . substr(sha1(uniqid('', TRUE)), 0, 10);
    mkdir($dir);

    try {
      $this->assertFalse(system_protect_files_directory($dir . '/missing'));
      $this->assertFalse(file_exists($dir . '/missing'));

      $this->assertTrue(system_protect_files_directory($dir . '/'));
      $this->assertSame(system_get_private_htaccess(TRUE), file_get_contents($dir . '/.htaccess'));

      file_put_contents($dir . '/.htaccess', "# the administrator's own rules\n");
      $this->assertTrue(system_protect_files_directory($dir, FALSE));
      $this->assertSame("# the administrator's own rules\n", file_get_contents($dir . '/.htaccess'));
    }
    finally {
      @unlink($dir . '/.htaccess');
      @rmdir($dir);
    }
  }

  /**
   * Confirms role resolution includes an explicit role and the authenticated or
   * anonymous baseline role used by permission evaluation.
   */
  public function testRolesForUserIncludeExplicitAndBaselineRoles(): void {
    db_query('INSERT INTO roles (name) VALUES (?)', array('System Test Role'));
    $roleId = intval(db_insert_id());
    db_query('INSERT INTO users (user_name, cwid) VALUES (?, ?)', array('system_role_' . $roleId, 'SYSTEM_ROLE_' . $roleId));
    $userId = intval(db_insert_id());
    db_query('INSERT INTO user_roles (user_id, rid) VALUES (?, ?)', array($userId, $roleId));
    try {
      $roles = system_get_roles_for_user($userId);
      $this->assertSame('System Test Role', $roles[$roleId]);
      $this->assertSame('authenticated user', $roles[2]);
      $this->assertSame('anonymous user', system_get_roles_for_user(2147483647)[1]);
    }
    finally {
      db_query('DELETE FROM user_roles WHERE user_id = ? AND rid = ?', array($userId, $roleId));
      db_query('DELETE FROM users WHERE user_id = ?', array($userId));
      db_query('DELETE FROM roles WHERE rid = ?', array($roleId));
    }
  }
  /**
   * Verifies student access requires login and then permits administrators,
   * broadly authorized staff, assigned advisors, or the student themselves.
   */
  public function testStudentAccessPermissionMatrix(): void {
    global $user, $current_student_id;
    if (!function_exists('advise_get_advisees')) require_once __DIR__ . '/../../modules/advise/advise.module';
    $hadCurrentStudent = array_key_exists('current_student_id', $GLOBALS);
    $originalCurrentStudent = $GLOBALS['current_student_id'] ?? NULL;
    $studentId = 'SYSTEM_ACCESS_STUDENT';
    $facultyId = 'SYSTEM_ACCESS_FACULTY';
    db_query('INSERT INTO advisor_student (faculty_id, student_id) VALUES (?, ?)', array($facultyId, $studentId));
    try {
      $user->id = 2; $user->cwid = 'SYSTEM_ACCESS_OTHER'; $user->permissions = array();
      $this->assertFalse(system_can_access_student($studentId));
      $user->permissions = array('access_logged_in_content');
      $this->assertFalse(system_can_access_student($studentId));
      $user->permissions[] = 'view_any_advising_session';
      $this->assertTrue(system_can_access_student($studentId));
      $user->cwid = $facultyId; $user->permissions = array('access_logged_in_content', 'view_advisee_advising_session');
      $this->assertTrue(system_can_access_student($studentId));
      $user->cwid = $studentId; $user->permissions = array('access_logged_in_content', 'view_own_advising_session');
      $this->assertTrue(system_can_access_student($studentId));
      $user->id = 1; $user->permissions = array('access_logged_in_content');
      $this->assertTrue(system_can_access_student($studentId));
      $current_student_id = '';
      $this->assertFalse(system_can_access_student());
    }
    finally {
      db_query('DELETE FROM advisor_student WHERE faculty_id = ? AND student_id = ?', array($facultyId, $studentId));
      if ($hadCurrentStudent) $GLOBALS['current_student_id'] = $originalCurrentStudent; else unset($GLOBALS['current_student_id']);
    }
  }
  /**
   * Ensures configured major exclusions expand to every matching degree ID and
   * retain the result in the per-school cache for later appearance checks.
   */
  public function testExcludeDegreeIdsExpandsConfiguredMajorCodes(): void {
    $code = 'SYSTEMEXCLUDE' . substr(sha1(uniqid('', TRUE)), 0, 10);
    $firstId = random_int(700000000, 749999999);
    $secondId = random_int(750000000, 799999999);
    $variableExisted = variable_exists('exclude_majors_from_appears_in_counts');
    $originalVariable = variable_get('exclude_majors_from_appears_in_counts', NULL);
    $cacheExisted = array_key_exists('exclude_degree_ids_from_appears_in_counts', $GLOBALS);
    $originalCache = $GLOBALS['exclude_degree_ids_from_appears_in_counts'] ?? NULL;
    db_query('INSERT INTO degrees (degree_id, major_code, catalog_year, school_id) VALUES (?, ?, ?, ?)', array($firstId, $code, 2023, 0));
    $firstRowId = intval(db_insert_id());
    db_query('INSERT INTO degrees (degree_id, major_code, catalog_year, school_id) VALUES (?, ?, ?, ?)', array($secondId, $code, 2024, 0));
    $secondRowId = intval(db_insert_id());
    try {
      variable_set('exclude_majors_from_appears_in_counts', $code);
      unset($GLOBALS['exclude_degree_ids_from_appears_in_counts'][0]);
      $this->assertEqualsCanonicalizing(array($firstId, $secondId), system_get_exclude_degree_ids_from_appears_in_counts(0));
      $this->assertEqualsCanonicalizing(array($firstId, $secondId), $GLOBALS['exclude_degree_ids_from_appears_in_counts'][0]);
    }
    finally {
      db_query('DELETE FROM degrees WHERE id = ?', array($firstRowId));
      db_query('DELETE FROM degrees WHERE id = ?', array($secondRowId));
      if ($variableExisted) variable_set('exclude_majors_from_appears_in_counts', $originalVariable); else variable_delete('exclude_majors_from_appears_in_counts');
      if ($cacheExisted) $GLOBALS['exclude_degree_ids_from_appears_in_counts'] = $originalCache; else unset($GLOBALS['exclude_degree_ids_from_appears_in_counts']);
    }
  }

  /**
   * Confirms the degree/track assignment guard blocks duplicate placement in a
   * major family, but honors administrators who disable that safeguard.
   */
  public function testCourseAssignmentGuardHonorsDegreeAndTrackSetting(): void {
    $code = 'SYSTEMASSIGN' . substr(sha1(uniqid('', TRUE)), 0, 10);
    $baseId = random_int(700000000, 749999999);
    $trackId = random_int(750000000, 799999999);
    $variableExisted = variable_exists('prevent_course_assignment_to_both_degree_and_track');
    $originalVariable = variable_get('prevent_course_assignment_to_both_degree_and_track', NULL);
    db_query('INSERT INTO degrees (degree_id, major_code, catalog_year, school_id) VALUES (?, ?, ?, ?)', array($baseId, $code, 2024, 0));
    $baseRowId = intval(db_insert_id());
    db_query('INSERT INTO degrees (degree_id, major_code, catalog_year, school_id) VALUES (?, ?, ?, ?)', array($trackId, $code . '|_DATA', 2024, 0));
    $trackRowId = intval(db_insert_id());
    try {
      $course = new Course();
      $course->school_id = 0;
      $course->assigned_to_degree_ids_array = array($baseId);
      variable_set('prevent_course_assignment_to_both_degree_and_track', 'yes');
      $this->assertFalse(system_flightpath_can_assign_course_to_degree_id($trackId, $course));
      variable_set('prevent_course_assignment_to_both_degree_and_track', 'no');
      $this->assertTrue(system_flightpath_can_assign_course_to_degree_id($trackId, $course));
    }
    finally {
      db_query('DELETE FROM degrees WHERE id = ?', array($baseRowId));
      db_query('DELETE FROM degrees WHERE id = ?', array($trackRowId));
      unset($GLOBALS['fp_temp_degree_major_codes'][$baseId], $GLOBALS['fp_temp_degree_major_codes'][$trackId]);
      if ($variableExisted) variable_set('prevent_course_assignment_to_both_degree_and_track', $originalVariable); else variable_delete('prevent_course_assignment_to_both_degree_and_track');
    }
  }

  /**
   * Verifies system status escalates stale cron execution while reporting a
   * normal state and last-run date after a recent successful cron run.
   */
  public function testSystemStatusReflectsCronFreshness(): void {
    $variableExisted = variable_exists('cron_last_run');
    $originalVariable = variable_get('cron_last_run', NULL);
    $settingsExisted = array_key_exists('fp_system_settings', $GLOBALS);
    $originalSettings = $GLOBALS['fp_system_settings'] ?? NULL;
    try {
      $GLOBALS['fp_system_settings'] = array('base_url' => 'https://system-test.example', 'cron_security_token' => 'test-token');
      variable_set('cron_last_run', time() - (3 * 86400));
      $stale = system_status();
      $this->assertSame('alert', $stale['severity']);
      $this->assertStringContainsString("Cron hasn't run in over 2 days", strip_tags($stale['status']));
      variable_set('cron_last_run', time());
      $recent = system_status();
      $this->assertSame('normal', $recent['severity']);
      $this->assertStringContainsString('Cron was last run on', strip_tags($recent['status']));
      $this->assertStringContainsString('https://system-test.example/cron.php?t=test-token', $recent['status']);
      // The OpenSSL warning only appears when the extension is missing.
      $this->assertTrue(fp_session_str_encryption_available());
      $this->assertStringNotContainsString('OpenSSL', $recent['status']);
    }
    finally {
      if ($variableExisted) variable_set('cron_last_run', $originalVariable); else variable_delete('cron_last_run');
      if ($settingsExisted) $GLOBALS['fp_system_settings'] = $originalSettings; else unset($GLOBALS['fp_system_settings']);
    }
  }

  /**
   * Confirms maintenance pages communicate the correct all-user or student-only
   * login restriction while retaining a route back to the normal login screen.
   */
  public function testDisableLoginPagesDescribeTheCorrectRestriction(): void {
    $allUsers = system_display_disable_login_page();
    $students = system_display_disable_login_page('student');

    $this->assertStringContainsString('Logins Currently Disabled', strip_tags($allUsers));
    $this->assertStringContainsString('student logins are disabled', strip_tags($students));
    $this->assertStringContainsString('Return to login page', strip_tags($allUsers));
    $this->assertStringContainsString('Return to login page', strip_tags($students));
  }

  /**
   * Confirms theme discovery exposes the core theme with its human-readable
   * name, description, type, and filesystem location for settings forms.
   */
  public function testAvailableThemesIncludesCoreThemeMetadata(): void {
    $themes = system_get_available_themes();

    $this->assertArrayHasKey('themes/fp_clean', $themes);
    $themeDescription = strip_tags($themes['themes/fp_clean']);
    $this->assertStringContainsString('FlightPath Clean Theme', $themeDescription);
    $this->assertStringContainsString('A clean theme for FlightPath', $themeDescription);
    $this->assertStringContainsString('Type: Core', $themeDescription);
    $this->assertStringContainsString('Location: themes/fp_clean', $themeDescription);
  }

  /**
   * Verifies the fallback login-help page supplies actionable support guidance
   * whenever an administrator has not configured a content-page redirect.
   */
  public function testLoginHelpDisplaysGenericGuidanceWithoutConfiguredContent(): void {
    $variableExisted = variable_exists('login_help_cid');
    $originalVariable = variable_get('login_help_cid', NULL);
    try {
      variable_set('login_help_cid', 0);
      $output = system_display_login_help_page();

      $text = preg_replace('/\\s+/', ' ', strip_tags($output));
      $this->assertStringContainsString('If you need help logging in to FlightPath', $text);
      $this->assertStringContainsString('contact the system administrator or your IT department', $text);
    }
    finally {
      if ($variableExisted) variable_set('login_help_cid', $originalVariable); else variable_delete('login_help_cid');
    }
  }

  /**
   * Ensures the production-contact form retains useful reporting categories,
   * a multi-line comment field, and its confirmation-page contract.
   */
  public function testPopupContactFormAndThankYouPageDescribeReportingFlow(): void {
    $variableExisted = variable_exists('system_name');
    $originalVariable = variable_get('system_name', NULL);
    try {
      variable_set('system_name', 'System Test FlightPath');
      $form = system_popup_report_contact_form();
      $thankYou = system_popup_report_contact_thank_you();

      $this->assertStringContainsString('System Test FlightPath Production Team', strip_tags($form['mark0']['value']));
      $this->assertSame('select', $form['category']['type']);
      $this->assertArrayHasKey('Dashboard', $form['category']['options']);
      $this->assertArrayHasKey('Other', $form['category']['options']);
      $this->assertSame('textarea', $form['comment']['type']);
      $this->assertSame(7, $form['comment']['rows']);
      $this->assertTrue($form['submit']['spinner']);
      $this->assertSame(array('path' => 'popup-contact-form/thank-you'), $form['#redirect']);
      $this->assertStringContainsString('System Test FlightPath Production Team', strip_tags($thankYou));
      $this->assertStringContainsString('You may now close this window', strip_tags($thankYou));
      $this->assertStringContainsString("class='button'", $thankYou);
    }
    finally {
      if ($variableExisted) variable_set('system_name', $originalVariable); else variable_delete('system_name');
    }
  }

  /**
   * Confirms the MFA form protects the address in its prompt and requires a
   * code while offering an explicit opt-in for trusted-device recognition.
   */
  public function testMfaLoginFormMasksEmailAndDefinesRequiredControls(): void {
    $sessionExisted = array_key_exists('mfa__form_state_db_row', $_SESSION);
    $originalSession = $_SESSION['mfa__form_state_db_row'] ?? NULL;
    try {
      $_SESSION['mfa__form_state_db_row'] = array('user_id' => 998001, 'email' => 'student@example.edu');
      $form = system_mfa_login_form();

      $this->assertStringContainsString('stude' . str_repeat('*', strlen('student@example.edu') - 5), strip_tags($form['mark_top_msg']['value']));
      $this->assertSame('textfield', $form['mfa_code']['type']);
      $this->assertTrue($form['mfa_code']['required']);
      $this->assertSame('checkbox', $form['mfa_remember']['type']);
      $this->assertSame('Submit', $form['submit_btn']['value']);
      $this->assertTrue($form['submit_btn']['spinner']);
    }
    finally {
      if ($sessionExisted) $_SESSION['mfa__form_state_db_row'] = $originalSession; else unset($_SESSION['mfa__form_state_db_row']);
    }
  }

  /**
   * Verifies MFA validation accepts the code created for the login in progress,
   * keeps only its keyed hash, and records a field error for a mismatch.
   */
  public function testMfaLoginValidationAcceptsMatchingCodeAndRejectsMismatch(): void {
    $userId = random_int(800000000, 899999999);
    $saved = $this->preserveSessionKeys(array('mfa__form_state_db_row', 'mfa__code', 'fp_form_errors', 'fp_messages'));
    try {
      $_SESSION['mfa__form_state_db_row'] = array('user_id' => $userId, 'email' => 'student@example.edu');
      $_SESSION['fp_form_errors'] = array();
      $_SESSION['fp_messages'] = array();
      $code = system_mfa_create_code();

      $this->assertMatchesRegularExpression('/^[1-9][0-9]{5}$/', $code);
      $this->assertSame(system_mfa_hash_code($code), $_SESSION['mfa__code']['hash']);
      $this->assertNotContains($code, $_SESSION['mfa__code']);

      system_mfa_login_form_validate(array(), array('values' => array('mfa_code' => $code)));
      $this->assertFalse(form_has_errors());

      $wrong = ($code === '123456') ? '654321' : '123456';
      system_mfa_login_form_validate(array(), array('values' => array('mfa_code' => $wrong)));
      $this->assertTrue(form_has_errors());
      $this->assertSame('mfa_code', $_SESSION['fp_form_errors'][0]['name']);
      $this->assertStringContainsString('not the same that was sent', $_SESSION['fp_form_errors'][0]['msg']);
      $this->assertSame(1, $_SESSION['mfa__code']['attempts']);

      // A non-string entry is treated as blank, not converted.
      $_SESSION['fp_form_errors'] = array();
      system_mfa_login_form_validate(array(), array('values' => array('mfa_code' => array($code))));
      $this->assertTrue(form_has_errors());
    }
    finally {
      variable_delete('user_flood_event_mfa_code_' . $userId);
      $this->restoreSessionKeys($saved);
    }
  }

  /**
   * Ensures MFA validation fails closed: with no code, an expired code, or no
   * login in progress, no entry passes, including the "0" that once matched a
   * deleted code.
   */
  public function testMfaValidationFailsClosedWithoutAnUnexpiredCode(): void {
    $userId = random_int(800000000, 899999999);
    $saved = $this->preserveSessionKeys(array('mfa__form_state_db_row', 'mfa__code', 'fp_form_errors', 'fp_messages'));
    try {
      foreach (array('0', '00', '', '123456') as $entry) {
        $_SESSION['mfa__form_state_db_row'] = array('user_id' => $userId, 'email' => 'student@example.edu');
        unset($_SESSION['mfa__code']);
        $_SESSION['fp_form_errors'] = array();

        system_mfa_login_form_validate(array(), array('values' => array('mfa_code' => $entry)));
        $this->assertTrue(form_has_errors(), "The entry '$entry' must not pass when no code exists.");
        $this->assertArrayNotHasKey('mfa__form_state_db_row', $_SESSION);
      }

      // An expired code fails even when it is entered correctly, and the login in progress ends.
      $_SESSION['mfa__form_state_db_row'] = array('user_id' => $userId, 'email' => 'student@example.edu');
      $code = system_mfa_create_code();
      $_SESSION['mfa__code']['expires'] = time() - 1;
      $_SESSION['fp_form_errors'] = array();
      system_mfa_login_form_validate(array(), array('values' => array('mfa_code' => $code)));
      $this->assertTrue(form_has_errors());
      $this->assertStringContainsString('expired', $_SESSION['fp_form_errors'][0]['msg']);
      $this->assertArrayNotHasKey('mfa__code', $_SESSION);
      $this->assertArrayNotHasKey('mfa__form_state_db_row', $_SESSION);

      // Without a login in progress, even a current, correct code fails.
      $code = system_mfa_create_code();
      $_SESSION['fp_form_errors'] = array();
      system_mfa_login_form_validate(array(), array('values' => array('mfa_code' => $code)));
      $this->assertTrue(form_has_errors());
    }
    finally {
      $this->restoreSessionKeys($saved);
    }
  }

  /**
   * Confirms five incorrect MFA codes cancel the login in progress, after which
   * even the correct code is refused until the user logs in again.
   */
  public function testMfaValidationCancelsLoginAfterFiveIncorrectCodes(): void {
    $userId = random_int(800000000, 899999999);
    $saved = $this->preserveSessionKeys(array('mfa__form_state_db_row', 'mfa__code', 'fp_form_errors', 'fp_messages'));
    try {
      $_SESSION['mfa__form_state_db_row'] = array('user_id' => $userId, 'email' => 'student@example.edu');
      $code = system_mfa_create_code();
      $wrong = ($code === '123456') ? '654321' : '123456';

      for ($attempt = 1; $attempt <= 4; $attempt++) {
        $_SESSION['fp_form_errors'] = array();
        system_mfa_login_form_validate(array(), array('values' => array('mfa_code' => $wrong)));
        $this->assertTrue(form_has_errors());
        $this->assertSame($attempt, $_SESSION['mfa__code']['attempts']);
      }

      $_SESSION['fp_form_errors'] = array();
      system_mfa_login_form_validate(array(), array('values' => array('mfa_code' => $wrong)));
      $this->assertStringContainsString('Too many incorrect codes', $_SESSION['fp_form_errors'][0]['msg']);
      $this->assertArrayNotHasKey('mfa__code', $_SESSION);
      $this->assertArrayNotHasKey('mfa__form_state_db_row', $_SESSION);

      $_SESSION['mfa__form_state_db_row'] = array('user_id' => $userId, 'email' => 'student@example.edu');
      $_SESSION['fp_form_errors'] = array();
      system_mfa_login_form_validate(array(), array('values' => array('mfa_code' => $code)));
      $this->assertTrue(form_has_errors());
    }
    finally {
      variable_delete('user_flood_event_mfa_code_' . $userId);
      $this->restoreSessionKeys($saved);
    }
  }

  /**
   * Verifies a remembered device skips MFA only with an unexpired token created
   * for the same user since the user's password last changed; the old literal
   * "yes" cookie no longer works.
   */
  public function testMfaRememberedDeviceRequiresTokenForSameUserAndPassword(): void {
    $userName = 'mfa_device_' . substr(sha1(uniqid('', TRUE)), 0, 12);
    db_query('INSERT INTO users (user_name, cwid, password) VALUES (?, ?, ?)', array($userName, strtoupper($userName), user_hash_password('first password', 7)));
    $userId = intval(db_insert_id());
    db_query('INSERT INTO users (user_name, cwid, password) VALUES (?, ?, ?)', array($userName . '_b', strtoupper($userName) . '_B', user_hash_password('other password', 7)));
    $otherId = intval(db_insert_id());
    $cookieName = system_mfa_device_cookie_name($userId);
    $cookieExisted = array_key_exists($cookieName, $_COOKIE);
    $originalCookie = $_COOKIE[$cookieName] ?? NULL;
    try {
      $this->assertSame('flightpath_mfa_remember__' . $userId, $cookieName);

      $token = system_mfa_create_device_token($userId, 60);
      $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);

      unset($_COOKIE[$cookieName]);
      $this->assertFalse(system_mfa_device_is_remembered($userId));

      $_COOKIE[$cookieName] = $token;
      $this->assertTrue(system_mfa_device_is_remembered($userId));

      $_COOKIE[$cookieName] = 'yes';
      $this->assertFalse(system_mfa_device_is_remembered($userId));

      $_COOKIE[$cookieName] = system_mfa_create_device_token($otherId, 60);
      $this->assertFalse(system_mfa_device_is_remembered($userId));

      $_COOKIE[$cookieName] = system_mfa_create_device_token($userId, -1);
      $this->assertFalse(system_mfa_device_is_remembered($userId));

      // A password change forgets every device remembered before it.
      $_COOKIE[$cookieName] = $token;
      db_query('UPDATE users SET password = ? WHERE user_id = ?', array(user_hash_password('second password', 7), $userId));
      $this->assertFalse(system_mfa_device_is_remembered($userId));
    }
    finally {
      if ($cookieExisted) $_COOKIE[$cookieName] = $originalCookie; else unset($_COOKIE[$cookieName]);
      db_query('DELETE FROM user_tokens WHERE user_id IN (?, ?)', array($userId, $otherId));
      db_query('DELETE FROM users WHERE user_id IN (?, ?)', array($userId, $otherId));
    }
  }

  /**
   * Ensures the schema 10 update creates the user_tokens table and removes old
   * plain-text MFA codes, and that system.info declares that schema.
   */
  public function testSchemaTenUpdateCreatesTokenTableAndRemovesPlainTextCodes(): void {
    if (!function_exists('system_update')) {
      require_once __DIR__ . '/../../modules/system/system.install';
    }

    $info = file_get_contents(__DIR__ . '/../../modules/system/system.info');
    $this->assertSame(1, preg_match('/^schema\s*=\s*(\d+)/m', $info, $matches));
    $this->assertGreaterThanOrEqual(10, intval($matches[1]));

    $userId = random_int(800000000, 899999999);
    try {
      user_set_attribute($userId, 'mfa_validation_code', '123456');

      system_update(9, 10);

      $this->assertSame('', user_get_attribute($userId, 'mfa_validation_code', ''));
      $this->assertIsArray(db_fetch_array(db_query("SHOW TABLES LIKE 'user_tokens'")));
    }
    finally {
      db_query('DELETE FROM user_attributes WHERE user_id = ?', array($userId));
    }
  }

  /**
   * Ensures the login form counts wrong passwords (FP-33): the seventh blocks the account,
   * after which even the right password is refused until the block is lifted, and a
   * successful login forgets earlier failures.
   */
  public function testLoginValidationBlocksAccountAfterTooManyFailures(): void {
    if (!function_exists('user_flood_login_register_failure')) {
      require_once __DIR__ . '/../../modules/user/user.module';
    }
    $userName = 'flood_login_' . substr(sha1(uniqid('', TRUE)), 0, 12);
    db_query('INSERT INTO users (user_name, cwid, password, is_faculty) VALUES (?, ?, ?, 1)', array($userName, strtoupper($userName), user_hash_password('Right password 1!', 7)));
    $userId = intval(db_insert_id());
    $saved = $this->preserveSessionKeys(array('fp_form_errors', 'fp_messages'));

    try {
      for ($t = 1; $t < USER_FLOOD_LOGIN_MAX_FAILURES; $t++) {
        $_SESSION['fp_form_errors'] = array();
        $state = array('values' => array('user' => $userName, 'password' => 'wrong'));
        system_login_form_validate(array(), $state);
        $this->assertStringContainsString('could not', $_SESSION['fp_form_errors'][0]['msg']);
      }

      $_SESSION['fp_form_errors'] = array();
      $state = array('values' => array('user' => $userName, 'password' => 'wrong'));
      system_login_form_validate(array(), $state);
      $this->assertStringContainsString('too many failed login attempts', $_SESSION['fp_form_errors'][0]['msg']);
      $this->assertFalse(user_flood_login_begin($userId));

      // While blocked, even the right password is refused.
      $_SESSION['fp_form_errors'] = array();
      $state = array('values' => array('user' => $userName, 'password' => 'Right password 1!'));
      system_login_form_validate(array(), $state);
      $this->assertStringContainsString('too many failed login attempts', $_SESSION['fp_form_errors'][0]['msg']);
      $this->assertArrayNotHasKey('passed_authentication', $state);

      // Once the block is lifted (as a password reset does), the right password passes, and
      // forgets the failures before it.
      user_flood_clear($userId);
      $_SESSION['fp_form_errors'] = array();
      $state = array('values' => array('user' => $userName, 'password' => 'wrong'));
      system_login_form_validate(array(), $state);
      $this->assertSame(1, intval(db_result(db_query('SELECT COUNT(*) FROM variables WHERE name = ?', array(user_flood_failures_variable_name($userId))))));

      $_SESSION['fp_form_errors'] = array();
      $state = array('values' => array('user' => $userName, 'password' => 'Right password 1!'));
      system_login_form_validate(array(), $state);
      $this->assertFalse(form_has_errors());
      $this->assertTrue($state['passed_authentication']);
      $this->assertSame(0, intval(db_result(db_query('SELECT COUNT(*) FROM variables WHERE name = ?', array(user_flood_failures_variable_name($userId))))));
    }
    finally {
      $this->restoreSessionKeys($saved);
      variable_delete(user_flood_block_variable_name($userId));
      variable_delete(user_flood_failures_variable_name($userId));
      db_query('DELETE FROM users WHERE user_id = ?', array($userId));
    }
  }

  /**
   * Records which of the given session keys exist and their values.
   *
   * @param array $keys
   *   Session keys a test will change.
   *
   * @return array
   *   The saved state, for restoreSessionKeys().
   */
  private function preserveSessionKeys(array $keys): array {
    $saved = array();
    foreach ($keys as $key) {
      $saved[$key] = array(array_key_exists($key, $_SESSION), $_SESSION[$key] ?? NULL);
    }
    return $saved;
  }

  /**
   * Puts session keys back as preserveSessionKeys() found them.
   *
   * @param array $saved
   *   The state returned by preserveSessionKeys().
   */
  private function restoreSessionKeys(array $saved): void {
    foreach ($saved as $key => $state) {
      if ($state[0]) {
        $_SESSION[$key] = $state[1];
      }
      else {
        unset($_SESSION[$key]);
      }
    }
  }

  /**
   * Inserts the course rows used by the course inventory tests.
   *
   * @param array $rows
   *   Each row is: course_id, subject_id, course_num, catalog_year, title,
   *   description, min_hours, max_hours, repeat_hours, exclude, delete_flag.
   */
  private function insertInventoryTestCourses(array $rows): void {
    foreach ($rows as $row) {
      db_query('INSERT INTO courses (course_id, subject_id, course_num, catalog_year, title, description,
                                     min_hours, max_hours, repeat_hours, exclude, delete_flag, school_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)', $row);
    }
  }

  /**
   * Confirms the inventory gains an entry for courses the main rebuild query
   * skips (excluded in every catalog year, or only in older years), that each
   * entry matches what a per-course database lookup produces, and that unusable
   * courses and entries which already exist are left alone.
   */
  public function testCourseInventoryGainsCoursesTheRebuildQuerySkips(): void {
    $current = intval(variable_get('current_catalog_year', 2006));
    $earliest = intval(variable_get('earliest_catalog_year', 2006));
    if ($current < $earliest) {
      $current = $earliest;
    }
    // A catalog year older than anything the main rebuild query reads.
    $old = min($earliest, intval(date('Y')) - 10) - 3;

    $base = 1987650000;
    $inventoryExisted = isset($GLOBALS['fp_course_inventory']);
    $originalInventory = $GLOBALS['fp_course_inventory'] ?? NULL;
    $flagExisted = isset($GLOBALS['cache_course_inventory']);
    $originalFlag = $GLOBALS['cache_course_inventory'] ?? NULL;

    db_query('DELETE FROM courses WHERE course_id BETWEEN ? AND ?', array($base + 1, $base + 20));
    try {
      $this->insertInventoryTestCourses(array(
        // Excluded in every catalog year.  The most recent year, up to the current one, is used.
        array($base + 1, 'ZQEX', '101', $current - 2, 'older title', 'Older description.', 3, 3, 0, 1, 0),
        array($base + 1, 'zqex', '101a', $current - 1, 'intro to excluded things ii', '  Newer description.  ', 3, 4, 6, 1, 0),
        array($base + 1, 'ZQEX', '101B', $current + 1, 'future title', 'Future description.', 3, 3, 0, 1, 0),
        array($base + 1, 'ZQEX', '101C', $current, 'deleted title', 'Deleted description.', 3, 3, 0, 1, 1),
        // Excluded, with no hours, title or description.
        array($base + 2, 'ZQEX', '102', $current, '', '', 0, 0, 0, 1, 0),
        // Not excluded and cross-listed, but only in catalog years older than the rebuild reads.
        array($base + 3, 'ZQOL', '201', $old, 'old course', 'Old.', 1, 3, 0, 0, 0),
        array($base + 3, 'ZQXL', '201', $old - 1, 'old cross-listed course', 'Old.', 1, 3, 0, 0, 0),
        // Only deleted rows.
        array($base + 4, 'ZQDL', '301', $current, 'deleted', 'Deleted.', 3, 3, 0, 1, 1),
        // Only in a future catalog year.
        array($base + 5, 'ZQFU', '401', $current + 1, 'future', 'Future.', 3, 3, 0, 1, 0),
        // Already in the inventory.
        array($base + 6, 'ZQIN', '501', $current, 'already cached', 'Cached.', 3, 3, 0, 1, 0),
        // Excluded, with two names in its most recent catalog year.  Which one is used is up to the database.
        array($base + 7, 'ZQTI', '701', $current - 1, 'two names', 'Tie.', 3, 3, 0, 1, 0),
        array($base + 7, 'ZQTI', '7001', $current - 1, 'two names', 'Tie.', 3, 3, 0, 1, 0),
      ));

      $existing = array('subject_id' => 'KEEP', 'course_num' => '999', 'title' => 'Do not replace');
      $GLOBALS['fp_course_inventory'] = array($base + 6 => array(0 => $existing));

      $added = system_add_missing_courses_to_course_inventory();
      $this->assertGreaterThanOrEqual(4, $added);

      $inventory = $GLOBALS['fp_course_inventory'];
      $this->assertArrayNotHasKey($base + 4, $inventory);
      $this->assertArrayNotHasKey($base + 5, $inventory);
      $this->assertSame($existing, $inventory[$base + 6][0]);

      $this->assertSame(array(0), array_keys($inventory[$base + 1]));
      $this->assertSame('ZQEX', $inventory[$base + 1][0]['subject_id']);
      $this->assertSame('101A', $inventory[$base + 1][0]['course_num']);
      $this->assertSame('Newer description.', $inventory[$base + 1][0]['description']);
      $this->assertEquals(3, $inventory[$base + 1][0]['min_hours']);
      $this->assertEquals(4, $inventory[$base + 1][0]['max_hours']);
      $this->assertEquals(6, $inventory[$base + 1][0]['repeat_hours']);
      $this->assertEquals(1, $inventory[$base + 1][0]['db_exclude']);
      $this->assertSame(array(), $inventory[$base + 1][0]['array_valid_names']);

      $this->assertSame('ZQEX 102', $inventory[$base + 2][0]['title']);
      $this->assertEquals(0, $inventory[$base + 2][0]['min_hours']);
      $this->assertEquals(0, $inventory[$base + 2][0]['max_hours']);
      $this->assertEquals(1, $inventory[$base + 2][0]['repeat_hours']);

      $this->assertSame('ZQOL', $inventory[$base + 3][0]['subject_id']);
      $this->assertSame(array('ZQOL~201', 'ZQXL~201'), $inventory[$base + 3][0]['array_valid_names']);
      $this->assertEquals(0, $inventory[$base + 3][0]['db_exclude']);

      $this->assertSame(array(0), array_keys($inventory[$base + 7]));
      $this->assertSame('ZQTI', $inventory[$base + 7][0]['subject_id']);
      $this->assertContains($inventory[$base + 7][0]['course_num'], array('701', '7001'));

      // Building the entries must not leave a blank entry behind for "course 0".
      $this->assertArrayNotHasKey(0, $inventory);

      // Each entry must be what a course loaded straight from the database puts in the inventory,
      // and a course loaded from the entry must come out the same as one loaded from the database.
      foreach (array($base + 1, $base + 2, $base + 3, $base + 7) as $course_id) {
        $GLOBALS['fp_course_inventory'] = array();
        $from_db = new Course();
        $from_db->course_id = $course_id;
        $from_db->load_descriptive_data();
        $this->assertEquals($GLOBALS['fp_course_inventory'][$course_id][0], $inventory[$course_id][0], "Entry for course $course_id");

        $GLOBALS['fp_course_inventory'] = array($course_id => $inventory[$course_id]);
        $from_cache = new Course();
        $from_cache->course_id = $course_id;
        $from_cache->load_descriptive_data();
        foreach (array('subject_id', 'course_num', 'title', 'description', 'min_hours', 'max_hours', 'repeat_hours', 'db_exclude', 'bool_ghost_hour', 'bool_ghost_min_hour', 'array_valid_names') as $property) {
          $this->assertEquals($from_db->$property, $from_cache->$property, "Course $course_id, $property");
        }
      }

      // A second pass has nothing left to add for these courses.
      $GLOBALS['fp_course_inventory'] = $inventory;
      $this->assertSame(0, system_add_missing_courses_to_course_inventory());
      $this->assertEquals($inventory, $GLOBALS['fp_course_inventory']);
    }
    finally {
      db_query('DELETE FROM courses WHERE course_id BETWEEN ? AND ?', array($base + 1, $base + 20));
      if ($inventoryExisted) $GLOBALS['fp_course_inventory'] = $originalInventory; else unset($GLOBALS['fp_course_inventory']);
      if ($flagExisted) $GLOBALS['cache_course_inventory'] = $originalFlag; else unset($GLOBALS['cache_course_inventory']);
    }
  }

  /**
   * Confirms a full rebuild writes the skipped courses to the cache file, while
   * a course the main query does read keeps the entry from its non-excluded row.
   *
   * The files path is pointed at a temporary directory, so the real cache file
   * is never touched.
   */
  public function testCourseInventoryRebuildWritesSkippedCoursesToFile(): void {
    $current = intval(variable_get('current_catalog_year', 2006));
    $earliest = intval(variable_get('earliest_catalog_year', 2006));
    if ($current < $earliest) {
      $current = $earliest;
    }
    $this_year = intval(date('Y'));

    $base = 1987650000;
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
    $flagExisted = isset($GLOBALS['cache_course_inventory']);
    $originalFlag = $GLOBALS['cache_course_inventory'] ?? NULL;

    $tmp = sys_get_temp_dir() . '/fp_phpunit_inventory_' . uniqid();
    mkdir($tmp . '/custom/files', 0777, TRUE);
    $file = $tmp . '/custom/files/cache_data/courses_serialized.info';

    db_query('DELETE FROM courses WHERE course_id BETWEEN ? AND ?', array($base + 1, $base + 20));
    try {
      $this->insertInventoryTestCourses(array(
        // Excluded in every catalog year.
        array($base + 11, 'ZQEX', '111', $current, 'excluded everywhere', 'Excluded.', 3, 3, 0, 1, 0),
        // Read by the main query, with an older name which has since been excluded.
        array($base + 12, 'ZQNW', '112', $this_year, 'new name', 'New.', 3, 3, 0, 0, 0),
        array($base + 12, 'ZQOD', '112', $this_year - 1, 'old name', 'Old.', 3, 3, 0, 1, 0),
      ));

      $GLOBALS['fp_system_settings']['file_system_path'] = $tmp;
      $GLOBALS['fp_course_inventory'] = array();
      system_reload_and_cache_course_inventory();

      clearstatcache();
      $this->assertFileExists($file);
      $inventory = unserialize(file_get_contents($file), array('allowed_classes' => FALSE));
      $this->assertIsArray($inventory);

      $this->assertSame(array(0), array_keys($inventory[$base + 11]));
      $this->assertSame('ZQEX', $inventory[$base + 11][0]['subject_id']);
      $this->assertEquals(1, $inventory[$base + 11][0]['db_exclude']);

      $this->assertSame('ZQNW', $inventory[$base + 12][0]['subject_id']);
      $this->assertSame('ZQNW', $inventory[$base + 12][$this_year]['subject_id']);
      $this->assertArrayNotHasKey($this_year - 1, $inventory[$base + 12]);

      // The session copy is the same as the file, so the first page request already has every course.
      $this->assertSame(file_get_contents($file), $_SESSION['fp_cache_course_inventory']);

      // Loading the inventory (rebuilt, or from its file) marks it as complete, which is what allows
      // courses looked up later in the page request to be saved to the session.
      $this->assertTrue($GLOBALS['fp_course_inventory_is_complete']);
      unset($GLOBALS['fp_course_inventory_is_complete']);
      $GLOBALS['fp_course_inventory'] = array();
      system_reload_and_cache_course_inventory();
      $this->assertTrue($GLOBALS['fp_course_inventory_is_complete']);
      $this->assertArrayHasKey($base + 11, $GLOBALS['fp_course_inventory']);
    }
    finally {
      db_query('DELETE FROM courses WHERE course_id BETWEEN ? AND ?', array($base + 1, $base + 20));
      $GLOBALS['fp_system_settings']['file_system_path'] = $originalPath;
      if ($variableExisted) variable_set('cache_course_inventory_last_generated', $originalVariable); else variable_delete('cache_course_inventory_last_generated');
      foreach ($sessionKeys as $key) {
        if (array_key_exists($key, $originalSession)) $_SESSION[$key] = $originalSession[$key]; else unset($_SESSION[$key]);
      }
      if ($inventoryExisted) $GLOBALS['fp_course_inventory'] = $originalInventory; else unset($GLOBALS['fp_course_inventory']);
      if ($flagExisted) $GLOBALS['cache_course_inventory'] = $originalFlag; else unset($GLOBALS['cache_course_inventory']);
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
   * Confirms a changed course inventory is saved to the session once, by the
   * helper and by the end-of-page hook, and that an unchanged or empty
   * inventory leaves the session alone.
   */
  public function testChangedCourseInventoryIsSavedToSessionAtEndOfPage(): void {
    $sessionExisted = array_key_exists('fp_cache_course_inventory', $_SESSION);
    $originalSession = $_SESSION['fp_cache_course_inventory'] ?? NULL;
    $inventoryExisted = isset($GLOBALS['fp_course_inventory']);
    $originalInventory = $GLOBALS['fp_course_inventory'] ?? NULL;
    $flagExisted = isset($GLOBALS['cache_course_inventory']);
    $originalFlag = $GLOBALS['cache_course_inventory'] ?? NULL;
    $completeExisted = isset($GLOBALS['fp_course_inventory_is_complete']);
    $originalComplete = $GLOBALS['fp_course_inventory_is_complete'] ?? NULL;

    try {
      $inventory = array(123 => array(0 => array('subject_id' => 'ZQSV', 'course_num' => '101')));
      $_SESSION['fp_cache_course_inventory'] = 'unchanged';

      // A page which only holds the few courses it looked up itself (it never loaded the inventory from the
      // session) must not replace the session's inventory with them.
      unset($GLOBALS['fp_course_inventory_is_complete']);
      $GLOBALS['fp_course_inventory'] = $inventory;
      $GLOBALS['cache_course_inventory'] = TRUE;
      $this->assertFalse(system_save_course_inventory_to_session());
      system_exit();
      $this->assertSame('unchanged', $_SESSION['fp_cache_course_inventory']);

      // From here on, the page started from the complete inventory.
      $GLOBALS['fp_course_inventory_is_complete'] = TRUE;

      // Nothing was added during the request, so there is nothing to save.
      $GLOBALS['fp_course_inventory'] = $inventory;
      $GLOBALS['cache_course_inventory'] = FALSE;
      $this->assertFalse(system_save_course_inventory_to_session());
      unset($GLOBALS['cache_course_inventory']);
      $this->assertFalse(system_save_course_inventory_to_session());
      $this->assertSame('unchanged', $_SESSION['fp_cache_course_inventory']);

      // An empty inventory never replaces what the session holds.
      $GLOBALS['fp_course_inventory'] = array();
      $GLOBALS['cache_course_inventory'] = TRUE;
      $this->assertFalse(system_save_course_inventory_to_session());
      $this->assertSame('unchanged', $_SESSION['fp_cache_course_inventory']);

      // A changed inventory is saved, and is not saved again until something else changes.
      $GLOBALS['fp_course_inventory'] = $inventory;
      $GLOBALS['cache_course_inventory'] = TRUE;
      $this->assertTrue(system_save_course_inventory_to_session());
      $this->assertSame($inventory, unserialize($_SESSION['fp_cache_course_inventory'], array('allowed_classes' => FALSE)));
      $this->assertFalse($GLOBALS['cache_course_inventory']);
      $this->assertFalse(system_save_course_inventory_to_session());

      // The end-of-page hook saves courses which were looked up while building any page.
      $_SESSION['fp_cache_course_inventory'] = 'unchanged';
      $GLOBALS['fp_course_inventory'][456][0] = array('subject_id' => 'ZQSV', 'course_num' => '102');
      $GLOBALS['cache_course_inventory'] = TRUE;
      system_exit();
      $saved = unserialize($_SESSION['fp_cache_course_inventory'], array('allowed_classes' => FALSE));
      $this->assertSame(array(123, 456), array_keys($saved));
      $this->assertContains('system', modules_implement_hook('exit'));
    }
    finally {
      if ($sessionExisted) $_SESSION['fp_cache_course_inventory'] = $originalSession; else unset($_SESSION['fp_cache_course_inventory']);
      if ($inventoryExisted) $GLOBALS['fp_course_inventory'] = $originalInventory; else unset($GLOBALS['fp_course_inventory']);
      if ($flagExisted) $GLOBALS['cache_course_inventory'] = $originalFlag; else unset($GLOBALS['cache_course_inventory']);
      if ($completeExisted) $GLOBALS['fp_course_inventory_is_complete'] = $originalComplete; else unset($GLOBALS['fp_course_inventory_is_complete']);
    }
  }

  /**
   * The cron PHP error report empties its log file only after the email was sent.  When the send
   * fails (here, SMTP refuses the address) the errors stay in the file for the next cron run.
   */
  public function testPhpErrorLogIsKeptWhenTheEmailFails(): void {
    if (!module_enabled('smtp')) {
      $this->markTestSkipped('The smtp module is not enabled in the test database.');
    }

    $originalPath = $GLOBALS['fp_system_settings']['file_system_path'];
    $hadAddress = array_key_exists('notify_php_error_email_address', $GLOBALS['fp_system_settings']);
    $originalAddress = $GLOBALS['fp_system_settings']['notify_php_error_email_address'] ?? NULL;
    // A temporary files folder, so the site's real error log is never touched.
    $root = sys_get_temp_dir() . '/fp_error_log_' . substr(sha1(uniqid('', TRUE)), 0, 10);
    mkdir($root . '/custom/files/private', 0777, TRUE);
    $log = $root . '/custom/files/private/fp_php_errors_to_email_log.txt';
    file_put_contents($log, "Warning: phpunit test error\n");

    try {
      $GLOBALS['fp_system_settings']['file_system_path'] = $root;
      $GLOBALS['fp_system_settings']['notify_php_error_email_address'] = 'not-an-email-address';
      unset($_SESSION['fp_mail_last_sent_md5']);

      $this->assertFalse(system_email_php_error_log());
      $this->assertSame("Warning: phpunit test error\n", file_get_contents($log));

      // With no address set, nothing is sent and the file is left alone.
      $GLOBALS['fp_system_settings']['notify_php_error_email_address'] = '';
      $this->assertFalse(system_email_php_error_log());
      $this->assertSame("Warning: phpunit test error\n", file_get_contents($log));
    }
    finally {
      $GLOBALS['fp_system_settings']['file_system_path'] = $originalPath;
      if ($hadAddress) {
        $GLOBALS['fp_system_settings']['notify_php_error_email_address'] = $originalAddress;
      }
      else {
        unset($GLOBALS['fp_system_settings']['notify_php_error_email_address']);
      }
      @unlink($log);
      foreach (array('/custom/files/private', '/custom/files', '/custom', '') as $dir) {
        @rmdir($root . $dir);
      }
    }
  }

  /**
   * With a login whitelist, an account without an email address is not let in just because the address is blank.
   */
  public function testLoginWhitelistRefusesAccountsWithoutAnEmail(): void {
    if (!function_exists('user_flood_login_register_failure')) {
      require_once __DIR__ . '/../../modules/user/user.module';
    }
    $userName = 'whitelist_' . substr(sha1(uniqid('', TRUE)), 0, 12);
    db_query('INSERT INTO users (user_name, cwid, email, password, is_faculty) VALUES (?, ?, ?, ?, 1)', array($userName, strtoupper($userName), '', user_hash_password('Right password 1!', 7)));
    $userId = intval(db_insert_id());
    $saved = $this->preserveSessionKeys(array('fp_form_errors', 'fp_messages'));
    $savedList = $GLOBALS['fp_system_settings']['user_whitelist'] ?? NULL;

    try {
      foreach (array('someone_else' => FALSE, "someone_else\n" . $userName => TRUE) as $list => $allowed) {
        $GLOBALS['fp_system_settings']['user_whitelist'] = $list;
        $_SESSION['fp_form_errors'] = array();
        $state = array('values' => array('user' => $userName, 'password' => 'Right password 1!'));
        system_login_form_validate(array(), $state);
        $this->assertSame($allowed, !empty($state['passed_authentication']), $list);
      }
    }
    finally {
      $this->restoreSessionKeys($saved);
      $GLOBALS['fp_system_settings']['user_whitelist'] = $savedList;
      db_query('DELETE FROM users WHERE user_id = ?', array($userId));
    }
  }

  /**
   * Logging in again gives the user a new MFA code, but not an endless number of tries:
   * the account's codes are counted across logins, until the right one is entered.
   */
  public function testMfaCodesAreLimitedAcrossLogins(): void {
    $userId = random_int(800000000, 899999999);
    $saved = $this->preserveSessionKeys(array('mfa__form_state_db_row', 'mfa__code', 'fp_form_errors', 'fp_messages'));
    $enterCode = function ($right) use ($userId) {
      // Each try is a new login, so the count kept in the session starts over.
      $_SESSION['mfa__form_state_db_row'] = array('user_id' => $userId, 'email' => 'student@example.edu');
      $_SESSION['fp_form_errors'] = array();
      $code = system_mfa_create_code();
      if (!$right) {
        $code = ($code === '123456') ? '654321' : '123456';
      }
      system_mfa_login_form_validate(array(), array('values' => array('mfa_code' => $code)));
      return !form_has_errors();
    };

    try {
      $this->assertSame(10, USER_FLOOD_MFA_MAX_CODES);

      // The right code forgets the wrong ones before it.
      for ($t = 0; $t < USER_FLOOD_MFA_MAX_CODES - 1; $t++) {
        $this->assertFalse($enterCode(FALSE));
      }
      $this->assertTrue($enterCode(TRUE));
      $this->assertTrue(user_flood_allow_event($userId, 'mfa_code', 1, USER_FLOOD_MFA_WINDOW, FALSE));

      // After too many wrong codes, even the right one is refused, and the login ends.
      for ($t = 0; $t < USER_FLOOD_MFA_MAX_CODES; $t++) {
        $this->assertFalse($enterCode(FALSE));
      }
      $this->assertFalse($enterCode(TRUE));
      $this->assertStringContainsString('Too many validation codes', $_SESSION['fp_form_errors'][0]['msg']);
      $this->assertStringContainsString('60 minutes', $_SESSION['fp_form_errors'][0]['msg']);
      $this->assertArrayNotHasKey('mfa__code', $_SESSION);
      $this->assertArrayNotHasKey('mfa__form_state_db_row', $_SESSION);

      variable_delete('user_flood_event_mfa_code_' . $userId);
      $this->assertTrue($enterCode(TRUE));
    }
    finally {
      variable_delete('user_flood_event_mfa_code_' . $userId);
      $this->restoreSessionKeys($saved);
    }
  }
}
