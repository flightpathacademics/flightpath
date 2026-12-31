<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests for User module administrative navigation and permissions.
 */
class UserModuleTest extends FlightPathTestCase {

  protected function setUp(): void {
    parent::setUp();

    if (!function_exists('user_menu')) {
      require_once __DIR__ . '/../../modules/user/user.module';
    }
  }

  /**
   * Confirms user-management, role, permission, and personal-settings routes
   * use their intended callbacks and permissions.
   */
  public function testMenuDefinesUserAdministrationAndSettingsRoutes(): void {
    $items = user_menu();

    $this->assertSame('user_subtab_switchboard', $items['admin/config/users']['page_callback']);
    $this->assertSame(array('manage_users'), $items['admin/config/users']['access_arguments']);
    $this->assertSame(MENU_TYPE_NORMAL_ITEM, $items['admin/config/users']['type']);
    $this->assertSame('fp_render_form', $items['admin/config/user-roles']['page_callback']);
    $this->assertSame(array('user_user_roles_form'), $items['admin/config/user-roles']['page_arguments']);
    $this->assertSame(array('can_edit_user_roles'), $items['admin/config/user-roles']['access_arguments']);
    $this->assertSame(array('can_edit_permissions'), $items['admin/config/permissions']['access_arguments']);
    $this->assertSame(array('user_user_settings_form'), $items['user-settings']['page_arguments']);
    $this->assertSame(MENU_TYPE_TAB, $items['user-settings']['type']);
  }

  /**
   * Ensures faculty and student listing routes remain separate subtabs while
   * sharing the manage-users permission that guards both directories.
   */
  public function testMenuSeparatesFacultyAndStudentUserListings(): void {
    $items = user_menu();

    $this->assertSame('user_display_users', $items['admin/users/faculty']['page_callback']);
    $this->assertSame('user_display_student_users', $items['admin/users/students']['page_callback']);
    $this->assertSame('users', $items['admin/users/faculty']['tab_family']);
    $this->assertSame('users', $items['admin/users/students']['tab_family']);
    $this->assertSame(array('manage_users'), $items['admin/users/faculty']['access_arguments']);
    $this->assertSame(array('manage_users'), $items['admin/users/students']['access_arguments']);
  }

  /**
   * Confirms sensitive permission and user-deletion capabilities are marked as
   * administrator-restricted while ordinary user-management remains available.
   */
  public function testPermissionDefinesAdministrativeRestrictions(): void {
    $permissions = user_perm();

    $this->assertArrayHasKey('manage_users', $permissions);
    $this->assertArrayHasKey('can_edit_permissions', $permissions);
    $this->assertArrayHasKey('delete_users', $permissions);
    $this->assertSame('Manage users', $permissions['manage_users']['title']);
    $this->assertTrue($permissions['can_edit_permissions']['admin_restricted']);
    $this->assertTrue($permissions['delete_users']['admin_restricted']);
  }

  /**
   * Confirms user-scoped settings and attributes persist independently and
   * return their caller-supplied fallback when no value has been stored.
   */
  public function testSettingsAndAttributesRoundTripWithIndependentDefaults(): void {
    $uid = random_int(800000000, 899999999);
    try {
      $this->assertSame('fallback-setting', user_get_setting($uid, 'dashboard_layout', 'fallback-setting'));
      $this->assertSame('fallback-attribute', user_get_attribute($uid, 'mobile_phone', 'fallback-attribute'));

      user_set_setting($uid, 'dashboard_layout', 'compact');
      user_set_attribute($uid, 'mobile_phone', '5551234567');

      $this->assertSame('compact', user_get_setting($uid, 'dashboard_layout'));
      $this->assertSame('5551234567', user_get_attribute($uid, 'mobile_phone'));
      $this->assertSame('fallback-attribute', user_get_attribute($uid, 'timezone', 'fallback-attribute'));
    }
    finally {
      db_query('DELETE FROM user_settings WHERE uid = ?', array($uid));
      db_query('DELETE FROM user_attributes WHERE uid = ?', array($uid));
    }
  }

  /**
   * Confirms user tokens are stored only as keyed hashes, load only with their
   * own type before they expire, and can be deleted singly or by the cron sweep.
   */
  public function testUserTokensStoreOnlyKeyedHashesAndHonorTypeAndExpiry(): void {
    $uid = random_int(800000000, 899999999);
    try {
      $this->assertTrue(user_token_table_is_ready());

      $token = user_token_create($uid, 'phpunit_token', 60, array('purpose' => 'test'));
      $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);

      $stored = db_result(db_query('SELECT token_hash FROM user_tokens WHERE uid = ?', array($uid)));
      $this->assertSame(user_token_hash($token), $stored);
      $this->assertNotSame($token, $stored);

      $row = user_token_load($token, 'phpunit_token');
      $this->assertIsArray($row);
      $this->assertSame($uid, intval($row['uid']));
      $this->assertSame(array('purpose' => 'test'), $row['data']);

      $this->assertFalse(user_token_load($token, 'another_type'));
      $this->assertFalse(user_token_load(strtoupper($token), 'phpunit_token'));
      $this->assertFalse(user_token_load(array($token), 'phpunit_token'));
      $this->assertFalse(user_token_load('', 'phpunit_token'));
      $this->assertFalse(user_token_load(str_repeat('0', 64), 'phpunit_token'));

      $expired = user_token_create($uid, 'phpunit_token', -1);
      $this->assertFalse(user_token_load($expired, 'phpunit_token'));
      $this->assertGreaterThanOrEqual(1, user_token_delete_expired());
      $this->assertSame(1, intval(db_result(db_query('SELECT COUNT(*) FROM user_tokens WHERE uid = ?', array($uid)))));

      user_token_delete($token, 'another_type');
      $this->assertIsArray(user_token_load($token, 'phpunit_token'));
      user_token_delete($token, 'phpunit_token');
      $this->assertFalse(user_token_load($token, 'phpunit_token'));
    }
    finally {
      db_query('DELETE FROM user_tokens WHERE uid = ?', array($uid));
    }
  }

  /**
   * Verifies role-select options omit baseline anonymous/authenticated roles by
   * default but include them when the caller explicitly requests both entries.
   */
  public function testRolesForFapiHonorsBaselineRoleExclusions(): void {
    db_query('INSERT INTO roles (name) VALUES (?)', array('User Module PHPUnit Role'));
    $roleId = intval(db_insert_id());
    try {
      $standard = user_get_roles_for_fapi();
      $allRoles = user_get_roles_for_fapi(FALSE, FALSE);

      $this->assertSame('User Module PHPUnit Role', $standard[$roleId]);
      $this->assertArrayNotHasKey(1, $standard);
      $this->assertArrayNotHasKey(2, $standard);
      $this->assertSame('anonymous user', $allRoles[1]);
      $this->assertSame('authenticated user', $allRoles[2]);
    }
    finally {
      db_query('DELETE FROM roles WHERE rid = ?', array($roleId));
    }
  }

  /**
   * Confirms only user 1 may edit user 1 (FP-20), while other accounts stay editable.
   */
  public function testOnlyUserOneMayEditUserOne(): void {
    global $user;
    $originalUser = clone $user;

    try {
      $user->uid = 16;
      $this->assertFalse(user_may_edit_user_account(1));
      $this->assertFalse(user_may_edit_user_account('1'));
      $this->assertTrue(user_may_edit_user_account(17));
      $this->assertTrue(user_may_edit_user_account(0));

      $user->uid = 1;
      $this->assertTrue(user_may_edit_user_account(1));
    }
    finally {
      $user = $originalUser;
    }
  }

  /**
   * Ensures the faculty/staff edit form refuses user 1 for other editors, and refuses
   * hidden uid / faculty_cwid values which do not agree with each other.
   */
  public function testEditUserFormRefusesAdminAndMismatchedAccountIds(): void {
    global $user;
    $originalUser = clone $user;

    try {
      $user->uid = 16;

      // User 1 is the faculty member with CWID "1".
      $this->assertFalse(user_edit_user_form_get_target_uid(array('faculty_cwid' => '1', 'uid' => '1')));

      // The ids must agree: CWID 9999997 is user 17.
      $this->assertFalse(user_edit_user_form_get_target_uid(array('faculty_cwid' => '9999997', 'uid' => '1')));
      $this->assertFalse(user_edit_user_form_get_target_uid(array('faculty_cwid' => '9999997', 'uid' => '16')));

      // A new user does not have a uid yet.
      $this->assertFalse(user_edit_user_form_get_target_uid(array('faculty_cwid' => 'new', 'uid' => '1')));
      $this->assertSame(0, user_edit_user_form_get_target_uid(array('faculty_cwid' => 'new', 'uid' => '')));

      // Missing or non-string CWIDs are refused.
      $this->assertFalse(user_edit_user_form_get_target_uid(array('uid' => '17')));
      $this->assertFalse(user_edit_user_form_get_target_uid(array('faculty_cwid' => array('9999997'), 'uid' => '17')));

      // An ordinary edit is allowed.
      $this->assertSame(17, user_edit_user_form_get_target_uid(array('faculty_cwid' => '9999997', 'uid' => '17')));

      // User 1 may edit itself.
      $user->uid = 1;
      $this->assertSame(1, user_edit_user_form_get_target_uid(array('faculty_cwid' => '1', 'uid' => '1')));
    }
    finally {
      $user = $originalUser;
    }
  }

  /**
   * Confirms the student edit form allows new and ordinary student accounts, and
   * refuses a submission without a student CWID.
   */
  public function testEditStudentFormChecksTargetAccount(): void {
    if (!function_exists('user_edit_student_user_form_may_edit')) {
      require_once __DIR__ . '/../../modules/user/user.student.inc';
    }

    global $user;
    $originalUser = clone $user;

    try {
      $user->uid = 16;

      $this->assertTrue(user_edit_student_user_form_may_edit(array('student_cwid' => 'new')));
      $this->assertTrue(user_edit_student_user_form_may_edit(array('student_cwid' => '999999999')));
      $this->assertFalse(user_edit_student_user_form_may_edit(array('student_cwid' => '')));
      $this->assertFalse(user_edit_student_user_form_may_edit(array('student_cwid' => array('999999999'))));
    }
    finally {
      $user = $originalUser;
    }
  }

  /**
   * Ensures the permissions form only saves real role/permission pairs, and only
   * user 1 can grant or remove admin_restricted permissions (FP-19).
   */
  public function testPermissionsSubmitEnforcesRestrictedAndValidGrants(): void {
    global $user;
    $originalUser = clone $user;

    $saved = array();
    $res = db_query('SELECT rid, perm FROM role_permissions');
    while ($cur = db_fetch_array($res)) {
      $saved[] = $cur;
    }

    try {
      db_query('DELETE FROM role_permissions');
      // A restricted permission which user 1 granted earlier.
      db_query("INSERT INTO role_permissions (rid, perm) VALUES (3, 'execute_php')");

      // A non-admin editor tries to grant restricted, unknown and invalid permissions.
      $user->uid = 16;
      $formState = array('values' => array(
        'perm_cb_1' => array('3___view_comments' => '3___view_comments'),
        'perm_cb_2' => array('2___execute_php' => '2___execute_php'),
        'perm_cb_3' => array('3___not_a_real_permission' => '3___not_a_real_permission'),
        'perm_cb_4' => array('999___view_comments' => '999___view_comments'),
        'perm_cb_5' => array(array('nested')),
      ));
      user_permissions_form_submit(array(), $formState);

      $grants = $this->getRolePermissionGrants();
      $this->assertContains('3___view_comments', $grants);
      $this->assertContains('3___execute_php', $grants); // kept, though not submitted
      $this->assertNotContains('2___execute_php', $grants);
      $this->assertNotContains('3___not_a_real_permission', $grants);
      $this->assertNotContains('999___view_comments', $grants);

      // User 1 may remove restricted permissions.
      $user->uid = 1;
      $formState = array('values' => array(
        'perm_cb_1' => array('3___view_comments' => '3___view_comments'),
      ));
      user_permissions_form_submit(array(), $formState);

      $this->assertSame(array('3___view_comments'), $this->getRolePermissionGrants());
    }
    finally {
      $user = $originalUser;
      db_query('DELETE FROM role_permissions');
      foreach ($saved as $row) {
        db_query('INSERT INTO role_permissions (rid, perm) VALUES (?, ?)', array($row['rid'], $row['perm']));
      }
    }
  }

  /**
   * Returns every role_permissions row as "rid___perm", sorted.
   *
   * @return array
   *   The saved grants.
   */
  private function getRolePermissionGrants(): array {
    $grants = array();
    $res = db_query('SELECT rid, perm FROM role_permissions');
    while ($cur = db_fetch_array($res)) {
      $grants[] = intval($cur['rid']) . '___' . $cur['perm'];
    }
    sort($grants);

    return $grants;
  }

  /**
   * Ensures user/%/edit-attribute/% (FP-38) needs the attribute's own permission and a
   * registered attribute, and reaches a student only for someone who may pull that
   * student up, any other account only with manage_users, and user 1 only as user 1.
   */
  public function testEditAttributeAccessChecksPermissionAndTargetAccount(): void {
    global $user;
    $originalUser = clone $user;
    $suffix = substr(sha1(uniqid('', TRUE)), 0, 10);
    db_query('INSERT INTO users (user_name, cwid, is_student, is_faculty) VALUES (?, ?, 1, 0)', array('attr_stu_' . $suffix, 'ATTR_STU_' . $suffix));
    $studentUid = intval(db_insert_id());
    db_query('INSERT INTO users (user_name, cwid, is_student, is_faculty) VALUES (?, ?, 0, 1)', array('attr_fac_' . $suffix, 'ATTR_FAC_' . $suffix));
    $facultyUid = intval(db_insert_id());

    try {
      $GLOBALS['user_registered_attributes_cache'] = array('phpunit_attr' => array('title' => 'PHPUnit attribute'));
      $user = new stdClass();
      $user->uid = 16;
      $user->cwid = 'ATTR_EDITOR_' . $suffix;
      $user->is_student = FALSE;
      $base = array('access_logged_in_content', 'edit_attribute_phpunit_attr');

      // Without the attribute's permission, or without being logged in, nothing is editable.
      $user->permissions = array('access_logged_in_content', 'view_any_advising_session', 'manage_users');
      $this->assertFalse(user_can_edit_attribute($studentUid, 'phpunit_attr'));
      $this->assertFalse(user_can_edit_attribute($facultyUid, 'phpunit_attr'));
      $user->permissions = array('edit_attribute_phpunit_attr', 'view_any_advising_session', 'manage_users');
      $this->assertFalse(user_can_edit_attribute($studentUid, 'phpunit_attr'));

      // A student: only if the editor may pull up that student.
      $user->permissions = $base;
      $this->assertFalse(user_can_edit_attribute($studentUid, 'phpunit_attr'));
      $user->permissions = array_merge($base, array('view_any_advising_session'));
      $this->assertTrue(user_can_edit_attribute($studentUid, 'phpunit_attr'));
      $this->assertTrue(user_can_edit_attribute((string) $studentUid, 'phpunit_attr'));

      // Any other account needs manage_users.
      $this->assertFalse(user_can_edit_attribute($facultyUid, 'phpunit_attr'));
      $user->permissions = array_merge($base, array('manage_users'));
      $this->assertTrue(user_can_edit_attribute($facultyUid, 'phpunit_attr'));

      // Unregistered attributes, bad or unknown ids, and user 1 are refused.
      $user->permissions = array_merge($base, array('manage_users', 'view_any_advising_session', 'edit_attribute_unregistered'));
      $this->assertFalse(user_can_edit_attribute($facultyUid, 'unregistered'));
      $this->assertFalse(user_can_edit_attribute($facultyUid, ''));
      $this->assertFalse(user_can_edit_attribute($facultyUid, array('phpunit_attr')));
      foreach (array(0, -1, '0', 'abc', $facultyUid . 'x', array($facultyUid), 2147480000) as $badId) {
        $this->assertFalse(user_can_edit_attribute($badId, 'phpunit_attr'));
      }
      $this->assertFalse(user_can_edit_attribute(1, 'phpunit_attr'));

      // A student granted the permission may edit their own attribute, and nobody else's.
      $user = new stdClass();
      $user->uid = $studentUid;
      $user->cwid = 'ATTR_STU_' . $suffix;
      $user->is_student = TRUE;
      $user->permissions = array_merge($base, array('view_own_advising_session'));
      $this->assertTrue(user_can_edit_attribute($studentUid, 'phpunit_attr'));
      $this->assertFalse(user_can_edit_attribute($facultyUid, 'phpunit_attr'));

      // User 1 may edit user 1.
      $user = clone $originalUser;
      $user->uid = 1;
      $this->assertTrue(user_can_edit_attribute(1, 'phpunit_attr'));
    }
    finally {
      $user = $originalUser;
      unset($GLOBALS['user_registered_attributes_cache']);
      db_query('DELETE FROM users WHERE uid IN (?, ?)', array($studentUid, $facultyUid));
    }
  }

  /**
   * Ensures the attribute form's submit handler checks access again, using the user id
   * and attribute name the form was rendered with, and only saves that attribute's fields.
   */
  public function testEditAttributeSubmitRechecksAccessAndSavesOnlyThatAttribute(): void {
    global $user;
    $originalUser = clone $user;
    $suffix = substr(sha1(uniqid('', TRUE)), 0, 10);
    db_query('INSERT INTO users (user_name, cwid, is_student, is_faculty) VALUES (?, ?, 1, 0)', array('attr_sub_' . $suffix, 'ATTR_SUB_' . $suffix));
    $studentUid = intval(db_insert_id());
    $savedMessages = $_SESSION['fp_messages'] ?? NULL;

    try {
      $GLOBALS['user_registered_attributes_cache'] = array('phpunit_attr' => array('title' => 'PHPUnit attribute'));
      $user = new stdClass();
      $user->uid = 16;
      $user->cwid = 'ATTR_EDITOR_' . $suffix;
      $user->is_student = FALSE;
      $form = array(
        'attribute_name' => array('type' => 'value', 'value' => 'phpunit_attr'),
        'uid' => array('type' => 'value', 'value' => $studentUid),
      );
      $values = array('phpunit_attr__status' => 'changed', 'other_attr__status' => 'changed');

      // No access to this student: nothing is saved.
      $user->permissions = array('access_logged_in_content', 'edit_attribute_phpunit_attr');
      $this->assertFalse(user_edit_attribute_form_submit($form, array('values' => $values)));
      $this->assertSame('', (string) user_get_attribute($studentUid, 'phpunit_attr__status', ''));

      // With access, only this attribute's fields are saved.
      $user->permissions[] = 'view_any_advising_session';
      user_edit_attribute_form_submit($form, array('values' => $values));
      $this->assertSame('changed', user_get_attribute($studentUid, 'phpunit_attr__status'));
      $this->assertSame('', (string) user_get_attribute($studentUid, 'other_attr__status', ''));
    }
    finally {
      $user = $originalUser;
      unset($GLOBALS['user_registered_attributes_cache']);
      if ($savedMessages === NULL) unset($_SESSION['fp_messages']); else $_SESSION['fp_messages'] = $savedMessages;
      db_query('DELETE FROM user_attributes WHERE uid = ?', array($studentUid));
      db_query('DELETE FROM users WHERE uid = ?', array($studentUid));
    }
  }

  /**
   * Verifies login flood control (FP-33): the seventh failure within the window blocks
   * the account, clearing it (after a good login or a password reset) lifts the block,
   * and failures older than the window are forgotten.
   */
  public function testLoginFloodBlocksAfterSevenFailuresAndCanBeCleared(): void {
    $uid = random_int(800000000, 899999999);
    $blockName = user_flood_block_variable_name($uid);
    $countName = user_flood_failures_variable_name($uid);

    try {
      $this->assertSame('user_flood_block_login_' . $uid . '_until', $blockName);
      $this->assertSame(7, USER_FLOOD_LOGIN_MAX_FAILURES);
      $this->assertSame(300, USER_FLOOD_LOGIN_BLOCK_SECONDS);
      $this->assertFalse($this->loginIsBlocked($uid));

      for ($t = 1; $t < USER_FLOOD_LOGIN_MAX_FAILURES; $t++) {
        $this->assertFalse(user_flood_login_register_failure($uid));
        $this->assertFalse($this->loginIsBlocked($uid));
      }
      $failures = variable_get($countName, array());
      $this->assertSame(USER_FLOOD_LOGIN_MAX_FAILURES - 1, intval($failures['count']));

      $this->assertTrue(user_flood_login_register_failure($uid));
      $this->assertTrue($this->loginIsBlocked($uid));
      $this->assertGreaterThanOrEqual(time() + USER_FLOOD_LOGIN_BLOCK_SECONDS - 5, intval(variable_get($blockName, 0)));
      $this->assertFalse($this->variableIsStored($countName));

      user_flood_clear($uid);
      $this->assertFalse($this->loginIsBlocked($uid));
      $this->assertFalse($this->variableIsStored($blockName));

      // Failures older than the window are forgotten, so the count starts again.
      variable_set($countName, array('count' => 6, 'last' => time() - USER_FLOOD_LOGIN_FAILURE_WINDOW - 10));
      $this->assertFalse(user_flood_login_register_failure($uid));
      $failures = variable_get($countName, array());
      $this->assertSame(1, intval($failures['count']));

      // A block which has ended no longer blocks, and ids which cannot be users are ignored.
      variable_set($blockName, time() - 1);
      $this->assertFalse($this->loginIsBlocked($uid));
      $this->assertFalse(user_flood_login_register_failure(0));
      $this->assertFalse($this->loginIsBlocked(0));

      $message = user_flood_login_blocked_message();
      $this->assertStringContainsString('too many failed login attempts', $message);
      $this->assertStringContainsString('5 minutes', $message);
      $this->assertStringContainsString('reset your password', $message);
    }
    finally {
      variable_delete($blockName);
      variable_delete($countName);
    }
  }

  /**
   * Returns TRUE if a login attempt would be refused right now.  It does not keep the account's turn.
   */
  private function loginIsBlocked(int $uid): bool {
    $allowed = user_flood_login_begin($uid);
    user_flood_unlock($uid);

    return !$allowed;
  }

  /**
   * Ensures user_cron() deletes login blocks which have ended and stale failure counts,
   * and leaves current ones alone.
   */
  public function testUserCronDeletesOnlyExpiredFloodVariables(): void {
    $base = random_int(800000000, 899999990);
    $expiredBlock = user_flood_block_variable_name($base);
    $activeBlock = user_flood_block_variable_name($base + 1);
    $staleCount = user_flood_failures_variable_name($base + 2);
    $freshCount = user_flood_failures_variable_name($base + 3);

    try {
      variable_set($expiredBlock, time() - 1);
      variable_set($activeBlock, time() + 300);
      variable_set($staleCount, array('count' => 3, 'last' => time() - USER_FLOOD_LOGIN_FAILURE_WINDOW - 10));
      variable_set($freshCount, array('count' => 3, 'last' => time()));

      user_cron();

      $this->assertFalse($this->variableIsStored($expiredBlock));
      $this->assertFalse($this->variableIsStored($staleCount));
      $this->assertTrue($this->variableIsStored($activeBlock));
      $this->assertTrue($this->variableIsStored($freshCount));
      $this->assertTrue($this->loginIsBlocked($base + 1));
    }
    finally {
      foreach (array($expiredBlock, $activeBlock, $staleCount, $freshCount) as $name) {
        variable_delete($name);
      }
    }
  }

  /**
   * Returns TRUE if a variable has a row in the variables table.  (variable_exists() also
   * answers TRUE for a missing variable once variable_get() has cached it as FALSE.)
   */
  private function variableIsStored(string $name): bool {
    return intval(db_result(db_query('SELECT COUNT(*) FROM variables WHERE name = ?', array($name)))) > 0;
  }

  /**
   * Runs a test which saves pictures, using an empty folder in place of FlightPath's own, and a user who may upload.
   *
   * @param callable $test
   *   Is given the uid and the path of the user_images folder, which does not exist yet.
   */
  private function withPictureFolder(callable $test): void {
    global $user;
    $root = str_replace('\\', '/', sys_get_temp_dir()) . '/fp_pictures_' . bin2hex(random_bytes(5));
    mkdir($root . '/custom/files', 0777, TRUE);
    $file_system_path = $GLOBALS['fp_system_settings']['file_system_path'];
    $GLOBALS['fp_system_settings']['file_system_path'] = $root;
    db_query("INSERT INTO users (user_name, cwid, is_faculty, f_name, l_name) VALUES ('phpunit_picture', 'PHPUNIT_PICTURE', 1, 'Pat', 'O''Test')");
    $uid = intval(db_insert_id());
    $user = fp_load_user($uid);
    $user->permissions[] = 'change_own_image';

    try {
      $test($uid, $root . '/custom/files/private/user_images');
    }
    finally {
      $GLOBALS['fp_system_settings']['file_system_path'] = $file_system_path;
      db_query('DELETE FROM user_settings WHERE uid = ?', array($uid));
      db_query('DELETE FROM users WHERE uid = ?', array($uid));
      unset($GLOBALS['fp_load_user'][$uid], $_FILES['user_image'], $_SESSION['fp_form_errors']);
      $_SESSION['fp_messages'] = array();
      foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $path => $info) {
        $info->isDir() ? rmdir($path) : unlink($path);
      }
      rmdir($root);
    }
  }

  /**
   * Returns the contents of a picture.  The left half is red and the right half is blue.
   *
   * @param string $type
   *   jpeg, png, gif or webp.
   * @param int $orientation
   *   For a jpeg, the EXIF orientation, which says how a photo must be turned.
   */
  private function makePicture(string $type, int $width, int $height, int $orientation = 0): string {
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, imagecolorallocate($image, 0, 0, 255));
    ob_start();
    call_user_func('image' . $type, $image);
    $rtn = ob_get_clean();
    if ($orientation > 0) {
      // Add an EXIF block with one entry, right after the first two bytes.
      $exif = "Exif\0\0MM\0\x2A" . pack('N', 8) . pack('n', 1) . pack('nnNnn', 0x0112, 3, 1, $orientation, 0) . pack('N', 0);
      $rtn = substr($rtn, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($rtn, 2);
    }
    return $rtn;
  }

  /**
   * Returns form values as if this file had been uploaded on the user settings page.
   */
  private function uploadValues(string $contents, string $name = 'me.jpg'): array {
    $tmp_name = tempnam(sys_get_temp_dir(), 'fpp');
    file_put_contents($tmp_name, $contents);
    register_shutdown_function(function () use ($tmp_name) { @unlink($tmp_name); });
    return array('timezone' => 'America/Chicago', 'user_image' => array('name' => array($name), 'type' => array('image/jpeg'), 'tmp_name' => array($tmp_name), 'error' => array(0), 'size' => array(strlen($contents))));
  }

  /**
   * An uploaded file is judged by what it contains, not by the name and type which the browser sent.
   */
  public function testSettingsOnlyAcceptPictures(): void {
    $has_error = function ($values, $upload_error = NULL) {
      unset($_SESSION['fp_form_errors'], $_FILES['user_image']);
      if ($upload_error !== NULL) {
        $_FILES['user_image'] = array('error' => array($upload_error));
      }
      user_user_settings_form_validate(array(), array('values' => $values));
      $rtn = !empty($_SESSION['fp_form_errors']);
      unset($_SESSION['fp_form_errors'], $_FILES['user_image']);
      return $rtn;
    };

    foreach (array('jpeg', 'png', 'gif', 'webp') as $type) {
      $this->assertFalse($has_error($this->uploadValues($this->makePicture($type, 20, 10), 'any-name.txt')), $type);
    }
    // Nothing was chosen.
    $this->assertFalse($has_error(array('user_image' => NULL), UPLOAD_ERR_NO_FILE));

    $this->assertTrue($has_error($this->uploadValues('<?php print "hello";')));
    $this->assertTrue($has_error($this->uploadValues('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>')));
    $this->assertTrue($has_error($this->uploadValues('')));
    // PHP refused the file, because it is larger than upload_max_filesize, or could not save it.
    $this->assertTrue($has_error(array('user_image' => NULL), UPLOAD_ERR_INI_SIZE));
    $this->assertTrue($has_error(array('user_image' => NULL), UPLOAD_ERR_CANT_WRITE));
    // A tiny GIF which says that it is 60000 x 60000 pixels.
    $this->assertTrue($has_error($this->uploadValues('GIF89a' . pack('vv', 60000, 60000) . "\0\0\0;")));
  }

  /**
   * Pictures are saved as WebP, no larger than 256 x 256, in the private folder.  They keep their shape.
   */
  public function testUploadedPictureIsScaledAndSavedPrivately(): void {
    $this->withPictureFolder(function ($uid, $folder) {
      global $user;

      foreach (array(
        array('jpeg', 1000, 500, 256, 128),
        array('png', 300, 900, 85, 256),
        array('gif', 256, 256, 256, 256),
        array('webp', 40, 20, 40, 20),
      ) as list($type, $width, $height, $new_width, $new_height)) {
        user_user_settings_form_submit(array(), array('values' => $this->uploadValues($this->makePicture($type, $width, $height))));

        $filename = user_get_setting($uid, 'image_filename');
        $this->assertMatchesRegularExpression('/^' . $uid . '_[0-9a-f]{32}\.webp$/', $filename, $type);
        $info = getimagesize("$folder/$filename");
        $this->assertSame(array($new_width, $new_height, IMAGETYPE_WEBP), array_slice($info, 0, 3), $type);
        // The picture it replaced is gone.
        $this->assertCount(1, glob("$folder/*"), $type);
      }
      $this->assertSame(system_get_private_htaccess(), file_get_contents(dirname($folder) . '/.htaccess'));

      // The other settings are saved too, and the address does not have the file's extension.
      $this->assertSame('America/Chicago', user_get_setting($uid, 'timezone'));
      unset($GLOBALS['fp_load_user'][$uid]);
      $this->assertSame(fp_url('user-image/' . basename($filename, '.webp')), fp_load_user($uid)->settings['image_url']);

      // A damaged file does not replace the picture.
      user_user_settings_form_submit(array(), array('values' => $this->uploadValues(substr($this->makePicture('png', 300, 300), 0, 60))));
      $this->assertSame($filename, user_get_setting($uid, 'image_filename'));

      // Nor can a user without the permission replace or remove it.
      $user->permissions = array('access_logged_in_content');
      user_user_settings_form_submit(array(), array('values' => $this->uploadValues($this->makePicture('jpeg', 50, 50))));
      user_user_settings_form_submit(array(), array('values' => array('remove_image' => TRUE)));
      $this->assertSame($filename, user_get_setting($uid, 'image_filename'));
      $this->assertFileExists("$folder/$filename");
    });
  }

  /**
   * Transparent parts stay transparent, and sideways photos are turned the right way.
   */
  public function testUploadedPictureKeepsTransparencyAndIsTurned(): void {
    $this->withPictureFolder(function ($uid, $folder) {
      $upload = function ($contents) use ($uid, $folder) {
        user_user_settings_form_submit(array(), array('values' => $this->uploadValues($contents)));
        return imagecreatefromwebp($folder . '/' . user_get_setting($uid, 'image_filename'));
      };

      $image = imagecreatetruecolor(100, 100);
      imagealphablending($image, FALSE);
      imagesavealpha($image, TRUE);
      imagefilledrectangle($image, 0, 0, 100, 100, imagecolorallocatealpha($image, 0, 0, 0, 127));
      ob_start();
      imagepng($image);
      $saved = $upload(ob_get_clean());
      $this->assertSame(127, imagecolorsforindex($saved, imagecolorat($saved, 50, 50))['alpha']);

      if (!function_exists('exif_read_data')) {
        $this->markTestSkipped('The exif extension is not available, so photos cannot be turned.');
      }
      // Which side of the finished picture the red half must be on, for each EXIF orientation.
      foreach (array(1 => 'left', 2 => 'right', 3 => 'right', 4 => 'left', 5 => 'top', 6 => 'top', 7 => 'bottom', 8 => 'bottom') as $orientation => $side) {
        $saved = $upload($this->makePicture('jpeg', 200, 100, $orientation));
        $width = imagesx($saved);
        $height = imagesy($saved);
        $this->assertSame(($orientation < 5) ? array(200, 100) : array(100, 200), array($width, $height), "Orientation $orientation");

        $points = array('left' => array(5, 50), 'right' => array($width - 5, 50), 'top' => array(50, 5), 'bottom' => array(50, $height - 5));
        $color = imagecolorsforindex($saved, imagecolorat($saved, $points[$side][0], $points[$side][1]));
        $this->assertGreaterThan(200, $color['red'], "Orientation $orientation");
        $this->assertLessThan(60, $color['blue'], "Orientation $orientation");
      }
    });
  }

  /**
   * The form has either the picture with a checkbox to remove it, or a way to upload one, but not both.  This is also
   * true for the address of a picture which came from FlightPath 7.
   */
  public function testSettingsFormShowsOrRemovesPicture(): void {
    $this->withPictureFolder(function ($uid, $folder) {
      global $user;
      $reload = function () use ($uid) {
        global $user;
        unset($GLOBALS['fp_load_user'][$uid]);
        $user = fp_load_user($uid);
        $user->permissions[] = 'change_own_image';
        return user_user_settings_form();
      };

      $form = $reload();
      $this->assertSame('file', $form['user_image']['type']);
      $this->assertArrayNotHasKey('remove_image', $form);
      $this->assertArrayNotHasKey('mark_current_image', $form);
      $this->assertArrayNotHasKey('image_url', $form);

      user_user_settings_form_submit(array(), array('values' => $this->uploadValues($this->makePicture('jpeg', 50, 50))));
      $form = $reload();
      $this->assertArrayNotHasKey('user_image', $form);
      $this->assertSame('checkbox', $form['remove_image']['type']);
      $this->assertStringContainsString("<img src='" . fp_no_html_xss($user->settings['image_url']) . "' alt='Pat O&#039;Test'>", $form['mark_current_image']['value']);

      user_user_settings_form_submit(array(), array('values' => array('remove_image' => TRUE)));
      $this->assertSame('', user_get_setting($uid, 'image_filename'));
      $this->assertSame(array(), glob("$folder/*"));
      $this->assertArrayHasKey('user_image', $reload());

      // The address of a picture, from FlightPath 7.
      user_set_setting($uid, 'image_url', "https://example.com/x' onerror='alert(1)");
      $form = $reload();
      $this->assertArrayNotHasKey('user_image', $form);
      $html = fp_render_array($form);
      $this->assertStringContainsString("<img src='https://example.com/x&#039; onerror=&#039;alert(1)'", $html);
      $this->assertStringNotContainsString("' onerror='", $html);
      user_user_settings_form_submit(array(), array('values' => array('remove_image' => TRUE)));
      $this->assertSame('', $reload() ? $user->settings['image_url'] : NULL);
    });
  }

  /**
   * hook_get_user_image_url() is only called for users who may not upload their own picture.  It then overrides one
   * which they uploaded earlier, and an administrator is not offered to remove it.
   */
  public function testPictureHookIsOnlyForUsersWithoutPermission(): void {
    if (!function_exists('phpunitpicture_get_user_image_url')) {
      eval('function phpunitpicture_get_user_image_url($cwid, $type = "student") { $GLOBALS["phpunit_picture_calls"][] = "$cwid $type"; return $GLOBALS["phpunit_picture_url"]; }');
    }
    $modules = $GLOBALS['fp_system_settings']['modules'];
    $GLOBALS['fp_system_settings']['modules']['phpunitpicture'] = array('enabled' => 1);
    unset($GLOBALS['hook_cache']);
    $GLOBALS['phpunit_picture_url'] = 'https://example.com/school.jpg';
    $rid = $this->addTestRole('phpunit picture', array('change_own_image'));

    try {
      $this->withPictureFolder(function ($uid) use ($rid) {
        user_user_settings_form_submit(array(), array('values' => $this->uploadValues($this->makePicture('jpeg', 50, 50))));
        $load = function () use ($uid) {
          unset($GLOBALS['fp_load_user'][$uid]);
          $GLOBALS['phpunit_picture_calls'] = array();
          return fp_load_user($uid);
        };

        // Without the permission, the hook's picture is used, or none if the hook says so.
        $account = $load();
        $this->assertSame(array('PHPUNIT_PICTURE faculty'), $GLOBALS['phpunit_picture_calls']);
        $this->assertSame('https://example.com/school.jpg', $account->settings['image_url']);
        $form = user_get_image_form_elements($account, 'Remove');
        $this->assertArrayHasKey('mark_current_image', $form);
        $this->assertArrayNotHasKey('remove_image', $form);
        $GLOBALS['phpunit_picture_url'] = FALSE;
        $this->assertSame('', $load()->settings['image_url']);
        $GLOBALS['phpunit_picture_url'] = 'https://example.com/school.jpg';

        // With the permission, the hook is not called.
        db_query('INSERT INTO user_roles (uid, rid) VALUES (?, ?)', array($uid, $rid));
        try {
          $account = $load();
          $this->assertSame(array(), $GLOBALS['phpunit_picture_calls']);
          $this->assertStringContainsString("user-image/{$uid}_", $account->settings['image_url']);
          $this->assertArrayHasKey('remove_image', user_get_image_form_elements($account, 'Remove'));
        }
        finally {
          db_query('DELETE FROM user_roles WHERE uid = ?', array($uid));
        }
      });
    }
    finally {
      db_query('DELETE FROM role_permissions WHERE rid = ?', array($rid));
      db_query('DELETE FROM roles WHERE rid = ?', array($rid));
      $GLOBALS['fp_system_settings']['modules'] = $modules;
      unset($GLOBALS['hook_cache'], $GLOBALS['phpunit_picture_url'], $GLOBALS['phpunit_picture_calls']);
    }
  }

  /**
   * An administrator sees a user's picture on the edit page, and may remove it.
   */
  public function testAdministratorMayRemovePicture(): void {
    $this->withPictureFolder(function ($uid, $folder) {
      global $user;
      user_user_settings_form_submit(array(), array('values' => $this->uploadValues($this->makePicture('jpeg', 50, 50))));
      $this->assertCount(1, glob("$folder/*"));

      $user = fp_load_user(1);
      $_REQUEST['faculty_cwid'] = 'PHPUNIT_PICTURE';
      $form = user_edit_user_form();
      unset($_REQUEST['faculty_cwid']);
      $this->assertStringContainsString("user-image/{$uid}_", $form['mark_current_image']['value']);
      $this->assertSame('checkbox', $form['remove_image']['type']);

      $values = array('uid' => $uid, 'faculty_cwid' => 'PHPUNIT_PICTURE', 'perform_action2' => '', 'email' => '', 'f_name' => 'Pat', 'l_name' => 'Test', 'is_disabled' => 0, 'college_code' => '', 'major_code_csv' => '', 'remove_image' => FALSE);
      user_edit_user_form_submit(array(), array('values' => $values));
      $this->assertCount(1, glob("$folder/*"));
      $values['remove_image'] = TRUE;
      user_edit_user_form_submit(array(), array('values' => $values));
      $this->assertSame(array(), glob("$folder/*"));
      $this->assertSame('', fp_load_user($uid)->settings['image_url']);
    });
  }

  /**
   * Pictures are only sent to users who are logged in.
   */
  public function testPicturesNeedALogin(): void {
    global $user;
    $item = user_menu()['user-image/%'];
    $this->assertSame('user_can_view_image', $item['access_callback']);

    $user = fp_load_user(0);
    $this->assertFalse(user_can_view_image());
    $user = (object) array('uid' => 918274, 'permissions' => array());
    $this->assertTrue(user_can_view_image());
  }

  /**
   * Adds a role with these permissions, for a test.
   *
   * @return int
   *   The new role's id.
   */
  private function addTestRole(string $name, array $perms): int {
    db_query("INSERT INTO roles (name) VALUES (?)", array($name));
    $rid = intval(db_insert_id());
    foreach ($perms as $perm) {
      db_query("INSERT INTO role_permissions (rid, perm) VALUES (?, ?)", array($rid, $perm));
    }
    return $rid;
  }

  /**
   * Removes the roles which addTestRole() added.
   */
  private function removeTestRoles(array $rids): void {
    foreach ($rids as $rid) {
      db_query("DELETE FROM roles WHERE rid = ?", array($rid));
      db_query("DELETE FROM role_permissions WHERE rid = ?", array($rid));
      db_query("DELETE FROM user_roles WHERE rid = ?", array($rid));
    }
  }

  /**
   * Someone who manages users may only assign (or remove) roles whose permissions they have themselves.
   */
  public function testRolesCanOnlyBeAssignedByUsersWithTheSamePermissions(): void {
    global $user;
    $originalUser = clone $user;
    $weak = $this->addTestRole('phpunit weak', array('view_comments'));
    $strong = $this->addTestRole('phpunit strong', array('view_comments', 'can_edit_data_entry'));

    try {
      $user->uid = 16;
      $user->permissions = array('manage_users', 'view_comments');

      $this->assertTrue(user_may_assign_role($weak));
      $this->assertFalse(user_may_assign_role($strong));
      // Everyone has these automatically.
      $this->assertFalse(user_may_assign_role(1));
      $this->assertFalse(user_may_assign_role(2));

      user_save_selected_roles(17, array($weak, $strong));
      $roles = system_get_roles_for_user(17);
      $this->assertArrayHasKey($weak, $roles);
      $this->assertArrayNotHasKey($strong, $roles);

      // A role which the user already has, and which we may not change, is kept.
      db_query("INSERT INTO user_roles (uid, rid) VALUES (17, ?)", array($strong));
      user_save_selected_roles(17, array());
      $roles = system_get_roles_for_user(17);
      $this->assertArrayNotHasKey($weak, $roles);
      $this->assertArrayHasKey($strong, $roles);

      // User 1 may do both.
      $user->uid = 1;
      user_save_selected_roles(17, array($weak));
      $roles = system_get_roles_for_user(17);
      $this->assertArrayHasKey($weak, $roles);
      $this->assertArrayNotHasKey($strong, $roles);
    }
    finally {
      $user = $originalUser;
      $this->removeTestRoles(array($weak, $strong));
    }
  }

  /**
   * An account which could take control of the site may only be edited by someone with the same access.
   */
  public function testPowerfulAccountsNeedAnEditorWithTheSameAccess(): void {
    global $user;
    $originalUser = clone $user;
    $rid = $this->addTestRole('phpunit powerful', array('manage_users', 'can_edit_permissions'));

    try {
      $user->uid = 16;
      $user->permissions = array('manage_users');
      $this->assertTrue(user_may_edit_user_account(17));

      db_query("INSERT INTO user_roles (uid, rid) VALUES (17, ?)", array($rid));
      $this->assertFalse(user_may_edit_user_account(17));

      // You may always edit your own account.
      $user->uid = 17;
      $this->assertTrue(user_may_edit_user_account(17));

      $user->uid = 16;
      $user->permissions = array('manage_users', 'can_edit_permissions');
      $this->assertTrue(user_may_edit_user_account(17));
    }
    finally {
      $user = $originalUser;
      $this->removeTestRoles(array($rid));
    }
  }

  /**
   * Only the permissions for managing users and roles, and the ones which only user 1 may grant, limit who may
   * edit an account.  Ordinary permissions do not.
   */
  public function testOnlyPowerfulPermissionsLimitWhoMayEditAnAccount(): void {
    global $user;
    $originalUser = clone $user;
    $expected = array(
      'view_comments' => TRUE,
      'manage_users' => FALSE,
      'can_edit_user_roles' => FALSE,
      'can_edit_permissions' => FALSE,
    );

    foreach ($expected as $perm => $may_edit) {
      $rid = $this->addTestRole('phpunit ' . $perm, array($perm));
      try {
        db_query("INSERT INTO user_roles (uid, rid) VALUES (17, ?)", array($rid));
        $user->uid = 16;
        $user->permissions = array();
        $this->assertSame($may_edit, user_may_edit_user_account(17), $perm);

        $user->permissions = array($perm);
        $this->assertTrue(user_may_edit_user_account(17), $perm);
      }
      finally {
        $user = clone $originalUser;
        $this->removeTestRoles(array($rid));
      }
    }
  }

  /**
   * With the schools module, users may only be edited by someone who manages users for their school.
   */
  public function testUsersCanOnlyBeEditedWithinAllowedSchools(): void {
    if (!function_exists('schools_user_may_edit_data_for_school')) {
      require_once __DIR__ . '/../../modules/schools/schools.module';
    }
    global $user;
    $originalUser = clone $user;
    $savedModules = $GLOBALS['fp_system_settings']['modules'];
    $savedSchool = db_result(db_query("SELECT school_id FROM users WHERE uid = 17"));

    try {
      $GLOBALS['fp_system_settings']['modules']['schools'] = array('enabled' => 1);
      db_query("UPDATE users SET school_id = 2 WHERE uid = 17");
      $user->uid = 16;

      $user->permissions = array('manage_users');
      $this->assertFalse(user_may_edit_user_in_school(17));
      $this->assertFalse(user_may_edit_user_account(17));

      $user->permissions = array('manage_users', 'manage_2_user_data');
      $this->assertTrue(user_may_edit_user_in_school(17));
      $this->assertTrue(user_may_edit_user_account(17));

      // The default school is not limited, and neither is a site without the schools module.
      $user->permissions = array('manage_users');
      db_query("UPDATE users SET school_id = 0 WHERE uid = 17");
      $this->assertTrue(user_may_edit_user_in_school(17));
      db_query("UPDATE users SET school_id = 2 WHERE uid = 17");
      unset($GLOBALS['fp_system_settings']['modules']['schools']);
      $this->assertTrue(user_may_edit_user_in_school(17));
    }
    finally {
      $user = $originalUser;
      $GLOBALS['fp_system_settings']['modules'] = $savedModules;
      db_query("UPDATE users SET school_id = ? WHERE uid = 17", array($savedSchool));
    }
  }

  /**
   * Returns TRUE if someone is having their turn in user_flood_lock() for a user.
   */
  private function floodLockIsHeld(int $uid): bool {
    return intval(db_result(db_query("SELECT IS_FREE_LOCK(CONCAT('fp_flood_', MD5(CONCAT(DATABASE(), '_', ?))))", array($uid)))) === 0;
  }

  /**
   * Login attempts for the same account take turns, so many guesses sent at the same moment are
   * all counted, and every check uses what is in the database right now.
   */
  public function testLoginAttemptsTakeTurnsAndUseCurrentValues(): void {
    $uid = random_int(800000000, 899999999);
    $blockName = user_flood_block_variable_name($uid);
    $countName = user_flood_failures_variable_name($uid);

    try {
      $this->assertTrue(user_flood_login_begin($uid));
      $this->assertTrue($this->floodLockIsHeld($uid));
      $this->assertFalse($this->floodLockIsHeld($uid + 1));
      user_flood_login_register_failure($uid);
      $this->assertFalse($this->floodLockIsHeld($uid));

      // Another attempt changes the count and then the block, after we already looked at both.
      $this->assertFalse($this->loginIsBlocked($uid));
      db_query('UPDATE variables SET value = ? WHERE name = ?', array(serialize(array('count' => 5, 'last' => time())), $countName));
      user_flood_login_register_failure($uid);
      $this->assertSame(6, intval(variable_get($countName, array())['count']));

      db_query('INSERT INTO variables (name, value) VALUES (?, ?)', array($blockName, serialize(time() + 300)));
      $this->assertTrue($this->loginIsBlocked($uid));
      $this->assertFalse(user_flood_login_begin($uid));
      $this->assertFalse($this->floodLockIsHeld($uid));

      // A successful login ends the turn, too.
      variable_delete($blockName);
      $this->assertTrue(user_flood_login_begin($uid));
      user_flood_clear($uid);
      $this->assertFalse($this->floodLockIsHeld($uid));
    }
    finally {
      user_flood_unlock($uid);
      variable_delete($blockName);
      variable_delete($countName);
    }
  }

  /**
   * An event may only happen so many times within a period, separately for each user and kind of
   * event.  Once they are old enough, the events are forgotten, and cron deletes them.
   */
  public function testFloodEventsAreLimitedForEachUserAndEvent(): void {
    $uid = random_int(800000000, 899999990);
    $name = 'user_flood_event_phpunit_event_' . $uid;

    try {
      // Only checking does not count.
      for ($t = 0; $t < 5; $t++) {
        $this->assertTrue(user_flood_allow_event($uid, 'phpunit_event', 3, 60, FALSE));
      }
      $this->assertFalse($this->variableIsStored($name));
      $this->assertFalse($this->floodLockIsHeld($uid));

      for ($t = 0; $t < 3; $t++) {
        $this->assertTrue(user_flood_allow_event($uid, 'phpunit_event', 3, 60));
      }
      $this->assertFalse(user_flood_allow_event($uid, 'phpunit_event', 3, 60));
      $this->assertFalse(user_flood_allow_event($uid, 'phpunit_event', 3, 60, FALSE));
      $this->assertCount(3, variable_get($name, array())['times']);
      $this->assertFalse($this->floodLockIsHeld($uid));

      $this->assertTrue(user_flood_allow_event($uid, 'phpunit_other', 3, 60));
      $this->assertTrue(user_flood_allow_event($uid + 1, 'phpunit_event', 3, 60));
      $this->assertFalse(user_flood_allow_event(0, 'phpunit_event', 3, 60));

      // Two of them happened too long ago to count.
      variable_set($name, array('times' => array(time() - 100, time() - 90, time() - 10), 'expires' => time() + 50));
      $this->assertTrue(user_flood_allow_event($uid, 'phpunit_event', 2, 60, FALSE));
      $this->assertFalse(user_flood_allow_event($uid, 'phpunit_event', 1, 60, FALSE));
      $this->assertTrue(user_flood_allow_event($uid, 'phpunit_event', 3, 60));

      user_cron();
      $this->assertTrue($this->variableIsStored($name));
      variable_set($name, array('times' => array(time() - 100), 'expires' => time() - 40));
      user_cron();
      $this->assertFalse($this->variableIsStored($name));

      // Another request reached the limit, after we already looked.
      $this->assertTrue(user_flood_allow_event($uid, 'phpunit_event', 3, 60, FALSE));
      db_query('INSERT INTO variables (name, value) VALUES (?, ?)', array($name, serialize(array('times' => array(time(), time(), time()), 'expires' => time() + 60))));
      $this->assertFalse(user_flood_allow_event($uid, 'phpunit_event', 3, 60));
    }
    finally {
      variable_delete($name);
      variable_delete('user_flood_event_phpunit_other_' . $uid);
      variable_delete('user_flood_event_phpunit_event_' . ($uid + 1));
    }
  }
}
