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
    $userId = random_int(800000000, 899999999);
    try {
      $this->assertSame('fallback-setting', user_get_setting($userId, 'dashboard_layout', 'fallback-setting'));
      $this->assertSame('fallback-attribute', user_get_attribute($userId, 'mobile_phone', 'fallback-attribute'));

      user_set_setting($userId, 'dashboard_layout', 'compact');
      user_set_attribute($userId, 'mobile_phone', '5551234567');

      $this->assertSame('compact', user_get_setting($userId, 'dashboard_layout'));
      $this->assertSame('5551234567', user_get_attribute($userId, 'mobile_phone'));
      $this->assertSame('fallback-attribute', user_get_attribute($userId, 'timezone', 'fallback-attribute'));
    }
    finally {
      db_query('DELETE FROM user_settings WHERE user_id = ?', array($userId));
      db_query('DELETE FROM user_attributes WHERE user_id = ?', array($userId));
    }
  }

  /**
   * Confirms user tokens are stored only as keyed hashes, load only with their
   * own type before they expire, and can be deleted singly or by the cron sweep.
   */
  public function testUserTokensStoreOnlyKeyedHashesAndHonorTypeAndExpiry(): void {
    $userId = random_int(800000000, 899999999);
    try {
      $this->assertTrue(user_token_table_is_ready());

      $token = user_token_create($userId, 'phpunit_token', 60, array('purpose' => 'test'));
      $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);

      $stored = db_result(db_query('SELECT token_hash FROM user_tokens WHERE user_id = ?', array($userId)));
      $this->assertSame(user_token_hash($token), $stored);
      $this->assertNotSame($token, $stored);

      $row = user_token_load($token, 'phpunit_token');
      $this->assertIsArray($row);
      $this->assertSame($userId, intval($row['user_id']));
      $this->assertSame(array('purpose' => 'test'), $row['data']);

      $this->assertFalse(user_token_load($token, 'another_type'));
      $this->assertFalse(user_token_load(strtoupper($token), 'phpunit_token'));
      $this->assertFalse(user_token_load(array($token), 'phpunit_token'));
      $this->assertFalse(user_token_load('', 'phpunit_token'));
      $this->assertFalse(user_token_load(str_repeat('0', 64), 'phpunit_token'));

      $expired = user_token_create($userId, 'phpunit_token', -1);
      $this->assertFalse(user_token_load($expired, 'phpunit_token'));
      $this->assertGreaterThanOrEqual(1, user_token_delete_expired());
      $this->assertSame(1, intval(db_result(db_query('SELECT COUNT(*) FROM user_tokens WHERE user_id = ?', array($userId)))));

      user_token_delete($token, 'another_type');
      $this->assertIsArray(user_token_load($token, 'phpunit_token'));
      user_token_delete($token, 'phpunit_token');
      $this->assertFalse(user_token_load($token, 'phpunit_token'));
    }
    finally {
      db_query('DELETE FROM user_tokens WHERE user_id = ?', array($userId));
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
      $user->id = 16;
      $this->assertFalse(user_may_edit_user_account(1));
      $this->assertFalse(user_may_edit_user_account('1'));
      $this->assertTrue(user_may_edit_user_account(17));
      $this->assertTrue(user_may_edit_user_account(0));

      $user->id = 1;
      $this->assertTrue(user_may_edit_user_account(1));
    }
    finally {
      $user = $originalUser;
    }
  }

  /**
   * Ensures the faculty/staff edit form refuses user 1 for other editors, and refuses
   * hidden user_id / faculty_cwid values which do not agree with each other.
   */
  public function testEditUserFormRefusesAdminAndMismatchedAccountIds(): void {
    global $user;
    $originalUser = clone $user;

    try {
      $user->id = 16;

      // User 1 is the faculty member with CWID "1".
      $this->assertFalse(user_edit_user_form_get_target_user_id(array('faculty_cwid' => '1', 'user_id' => '1')));

      // The ids must agree: CWID 9999997 is user 17.
      $this->assertFalse(user_edit_user_form_get_target_user_id(array('faculty_cwid' => '9999997', 'user_id' => '1')));
      $this->assertFalse(user_edit_user_form_get_target_user_id(array('faculty_cwid' => '9999997', 'user_id' => '16')));

      // A new user does not have a user_id yet.
      $this->assertFalse(user_edit_user_form_get_target_user_id(array('faculty_cwid' => 'new', 'user_id' => '1')));
      $this->assertSame(0, user_edit_user_form_get_target_user_id(array('faculty_cwid' => 'new', 'user_id' => '')));

      // Missing or non-string CWIDs are refused.
      $this->assertFalse(user_edit_user_form_get_target_user_id(array('user_id' => '17')));
      $this->assertFalse(user_edit_user_form_get_target_user_id(array('faculty_cwid' => array('9999997'), 'user_id' => '17')));

      // An ordinary edit is allowed.
      $this->assertSame(17, user_edit_user_form_get_target_user_id(array('faculty_cwid' => '9999997', 'user_id' => '17')));

      // User 1 may edit itself.
      $user->id = 1;
      $this->assertSame(1, user_edit_user_form_get_target_user_id(array('faculty_cwid' => '1', 'user_id' => '1')));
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
      $user->id = 16;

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
      $user->id = 16;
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
      $user->id = 1;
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
    $studentUserId = intval(db_insert_id());
    db_query('INSERT INTO users (user_name, cwid, is_student, is_faculty) VALUES (?, ?, 0, 1)', array('attr_fac_' . $suffix, 'ATTR_FAC_' . $suffix));
    $facultyUserId = intval(db_insert_id());

    try {
      $GLOBALS['user_registered_attributes_cache'] = array('phpunit_attr' => array('title' => 'PHPUnit attribute'));
      $user = new stdClass();
      $user->id = 16;
      $user->cwid = 'ATTR_EDITOR_' . $suffix;
      $user->is_student = FALSE;
      $base = array('access_logged_in_content', 'edit_attribute_phpunit_attr');

      // Without the attribute's permission, or without being logged in, nothing is editable.
      $user->permissions = array('access_logged_in_content', 'view_any_advising_session', 'manage_users');
      $this->assertFalse(user_can_edit_attribute($studentUserId, 'phpunit_attr'));
      $this->assertFalse(user_can_edit_attribute($facultyUserId, 'phpunit_attr'));
      $user->permissions = array('edit_attribute_phpunit_attr', 'view_any_advising_session', 'manage_users');
      $this->assertFalse(user_can_edit_attribute($studentUserId, 'phpunit_attr'));

      // A student: only if the editor may pull up that student.
      $user->permissions = $base;
      $this->assertFalse(user_can_edit_attribute($studentUserId, 'phpunit_attr'));
      $user->permissions = array_merge($base, array('view_any_advising_session'));
      $this->assertTrue(user_can_edit_attribute($studentUserId, 'phpunit_attr'));
      $this->assertTrue(user_can_edit_attribute((string) $studentUserId, 'phpunit_attr'));

      // Any other account needs manage_users.
      $this->assertFalse(user_can_edit_attribute($facultyUserId, 'phpunit_attr'));
      $user->permissions = array_merge($base, array('manage_users'));
      $this->assertTrue(user_can_edit_attribute($facultyUserId, 'phpunit_attr'));

      // Unregistered attributes, bad or unknown ids, and user 1 are refused.
      $user->permissions = array_merge($base, array('manage_users', 'view_any_advising_session', 'edit_attribute_unregistered'));
      $this->assertFalse(user_can_edit_attribute($facultyUserId, 'unregistered'));
      $this->assertFalse(user_can_edit_attribute($facultyUserId, ''));
      $this->assertFalse(user_can_edit_attribute($facultyUserId, array('phpunit_attr')));
      foreach (array(0, -1, '0', 'abc', $facultyUserId . 'x', array($facultyUserId), 2147480000) as $badId) {
        $this->assertFalse(user_can_edit_attribute($badId, 'phpunit_attr'));
      }
      $this->assertFalse(user_can_edit_attribute(1, 'phpunit_attr'));

      // A student granted the permission may edit their own attribute, and nobody else's.
      $user = new stdClass();
      $user->id = $studentUserId;
      $user->cwid = 'ATTR_STU_' . $suffix;
      $user->is_student = TRUE;
      $user->permissions = array_merge($base, array('view_own_advising_session'));
      $this->assertTrue(user_can_edit_attribute($studentUserId, 'phpunit_attr'));
      $this->assertFalse(user_can_edit_attribute($facultyUserId, 'phpunit_attr'));

      // User 1 may edit user 1.
      $user = clone $originalUser;
      $user->id = 1;
      $this->assertTrue(user_can_edit_attribute(1, 'phpunit_attr'));
    }
    finally {
      $user = $originalUser;
      unset($GLOBALS['user_registered_attributes_cache']);
      db_query('DELETE FROM users WHERE user_id IN (?, ?)', array($studentUserId, $facultyUserId));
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
    $studentUserId = intval(db_insert_id());
    $savedMessages = $_SESSION['fp_messages'] ?? NULL;

    try {
      $GLOBALS['user_registered_attributes_cache'] = array('phpunit_attr' => array('title' => 'PHPUnit attribute'));
      $user = new stdClass();
      $user->id = 16;
      $user->cwid = 'ATTR_EDITOR_' . $suffix;
      $user->is_student = FALSE;
      $form = array(
        'attribute_name' => array('type' => 'value', 'value' => 'phpunit_attr'),
        'user_id' => array('type' => 'value', 'value' => $studentUserId),
      );
      $values = array('phpunit_attr__status' => 'changed', 'other_attr__status' => 'changed');

      // No access to this student: nothing is saved.
      $user->permissions = array('access_logged_in_content', 'edit_attribute_phpunit_attr');
      $this->assertFalse(user_edit_attribute_form_submit($form, array('values' => $values)));
      $this->assertSame('', (string) user_get_attribute($studentUserId, 'phpunit_attr__status', ''));

      // With access, only this attribute's fields are saved.
      $user->permissions[] = 'view_any_advising_session';
      user_edit_attribute_form_submit($form, array('values' => $values));
      $this->assertSame('changed', user_get_attribute($studentUserId, 'phpunit_attr__status'));
      $this->assertSame('', (string) user_get_attribute($studentUserId, 'other_attr__status', ''));
    }
    finally {
      $user = $originalUser;
      unset($GLOBALS['user_registered_attributes_cache']);
      if ($savedMessages === NULL) unset($_SESSION['fp_messages']); else $_SESSION['fp_messages'] = $savedMessages;
      db_query('DELETE FROM user_attributes WHERE user_id = ?', array($studentUserId));
      db_query('DELETE FROM users WHERE user_id = ?', array($studentUserId));
    }
  }

  /**
   * Verifies login flood control (FP-33): the seventh failure within the window blocks
   * the account, clearing it (after a good login or a password reset) lifts the block,
   * and failures older than the window are forgotten.
   */
  public function testLoginFloodBlocksAfterSevenFailuresAndCanBeCleared(): void {
    $userId = random_int(800000000, 899999999);
    $blockName = user_flood_block_variable_name($userId);
    $countName = user_flood_failures_variable_name($userId);

    try {
      $this->assertSame('user_flood_block_login_' . $userId . '_until', $blockName);
      $this->assertSame(7, USER_FLOOD_LOGIN_MAX_FAILURES);
      $this->assertSame(300, USER_FLOOD_LOGIN_BLOCK_SECONDS);
      $this->assertFalse($this->loginIsBlocked($userId));

      for ($t = 1; $t < USER_FLOOD_LOGIN_MAX_FAILURES; $t++) {
        $this->assertFalse(user_flood_login_register_failure($userId));
        $this->assertFalse($this->loginIsBlocked($userId));
      }
      $failures = variable_get($countName, array());
      $this->assertSame(USER_FLOOD_LOGIN_MAX_FAILURES - 1, intval($failures['count']));

      $this->assertTrue(user_flood_login_register_failure($userId));
      $this->assertTrue($this->loginIsBlocked($userId));
      $this->assertGreaterThanOrEqual(time() + USER_FLOOD_LOGIN_BLOCK_SECONDS - 5, intval(variable_get($blockName, 0)));
      $this->assertFalse($this->variableIsStored($countName));

      user_flood_clear($userId);
      $this->assertFalse($this->loginIsBlocked($userId));
      $this->assertFalse($this->variableIsStored($blockName));

      // Failures older than the window are forgotten, so the count starts again.
      variable_set($countName, array('count' => 6, 'last' => time() - USER_FLOOD_LOGIN_FAILURE_WINDOW - 10));
      $this->assertFalse(user_flood_login_register_failure($userId));
      $failures = variable_get($countName, array());
      $this->assertSame(1, intval($failures['count']));

      // A block which has ended no longer blocks, and ids which cannot be users are ignored.
      variable_set($blockName, time() - 1);
      $this->assertFalse($this->loginIsBlocked($userId));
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
  private function loginIsBlocked(int $userId): bool {
    $allowed = user_flood_login_begin($userId);
    user_flood_unlock($userId);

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
   * A user's image is shown to other people, so a new Image URL must be an https address.  An address
   * which was saved earlier does not stop the user from saving their other settings.
   */
  public function testSettingsRequireHttpsImageUrl(): void {
    global $user;

    $has_error = function ($image_url, $saved_url = '') use ($user) {
      unset($_SESSION['fp_form_errors']);
      $user->settings = array('image_url' => $saved_url);
      user_user_settings_form_validate(array(), array('values' => array('image_url' => $image_url)));
      $rtn = !empty($_SESSION['fp_form_errors']);
      unset($_SESSION['fp_form_errors']);
      return $rtn;
    };

    $this->assertFalse($has_error('https://example.com/me.jpg'));
    $this->assertFalse($has_error(''));
    $this->assertFalse($has_error('', 'http://example.com/old.jpg'));
    $this->assertFalse($has_error('http://example.com/old.jpg', 'http://example.com/old.jpg'));

    $this->assertTrue($has_error('http://example.com/me.jpg'));
    $this->assertTrue($has_error("https://example.com/x' onerror='alert(1)"));
    $this->assertTrue($has_error('javascript:alert(1)'));
  }

  /**
   * Only users with the change_own_image permission can save an Image URL, and it is escaped where it
   * is shown.
   */
  public function testImageUrlNeedsPermissionAndIsEscaped(): void {
    global $user;
    $user_id = 918274;
    $user = (object) array(
      'id' => $user_id,
      'cwid' => 'USER-IMAGE-TEST',
      'f_name' => 'Image',
      'l_name' => 'Test',
      'email' => 'image@example.com',
      'is_faculty' => TRUE,
      'is_student' => FALSE,
      'school_id' => 0,
      'roles' => array(),
      'permissions' => array('access_logged_in_content'),
      'settings' => array(),
    );
    $form_state = array('values' => array('image_url' => 'https://example.com/me.jpg', 'timezone' => 'America/Chicago'));

    try {
      user_user_settings_form_submit(array(), $form_state);
      $this->assertSame('America/Chicago', user_get_setting($user_id, 'timezone', ''));
      $this->assertSame('none', user_get_setting($user_id, 'image_url', 'none'));

      $user->permissions[] = 'change_own_image';
      user_user_settings_form_submit(array(), $form_state);
      $this->assertSame('https://example.com/me.jpg', user_get_setting($user_id, 'image_url', 'none'));

      $user->settings['image_url'] = "x' onerror='alert(1)";
      $html = fp_render_array(user_user_settings_form());
      $this->assertStringContainsString("<img src='x&#039; onerror=&#039;alert(1)'>", $html);
      $this->assertStringNotContainsString("' onerror='", $html);
    }
    finally {
      db_query('DELETE FROM user_settings WHERE user_id = ?', array($user_id));
    }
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
      $user->id = 16;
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
      db_query("INSERT INTO user_roles (user_id, rid) VALUES (17, ?)", array($strong));
      user_save_selected_roles(17, array());
      $roles = system_get_roles_for_user(17);
      $this->assertArrayNotHasKey($weak, $roles);
      $this->assertArrayHasKey($strong, $roles);

      // User 1 may do both.
      $user->id = 1;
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
      $user->id = 16;
      $user->permissions = array('manage_users');
      $this->assertTrue(user_may_edit_user_account(17));

      db_query("INSERT INTO user_roles (user_id, rid) VALUES (17, ?)", array($rid));
      $this->assertFalse(user_may_edit_user_account(17));

      // You may always edit your own account.
      $user->id = 17;
      $this->assertTrue(user_may_edit_user_account(17));

      $user->id = 16;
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
        db_query("INSERT INTO user_roles (user_id, rid) VALUES (17, ?)", array($rid));
        $user->id = 16;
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
    $savedSchool = db_result(db_query("SELECT school_id FROM users WHERE user_id = 17"));

    try {
      $GLOBALS['fp_system_settings']['modules']['schools'] = array('enabled' => 1);
      db_query("UPDATE users SET school_id = 2 WHERE user_id = 17");
      $user->id = 16;

      $user->permissions = array('manage_users');
      $this->assertFalse(user_may_edit_user_in_school(17));
      $this->assertFalse(user_may_edit_user_account(17));

      $user->permissions = array('manage_users', 'manage_2_user_data');
      $this->assertTrue(user_may_edit_user_in_school(17));
      $this->assertTrue(user_may_edit_user_account(17));

      // The default school is not limited, and neither is a site without the schools module.
      $user->permissions = array('manage_users');
      db_query("UPDATE users SET school_id = 0 WHERE user_id = 17");
      $this->assertTrue(user_may_edit_user_in_school(17));
      db_query("UPDATE users SET school_id = 2 WHERE user_id = 17");
      unset($GLOBALS['fp_system_settings']['modules']['schools']);
      $this->assertTrue(user_may_edit_user_in_school(17));
    }
    finally {
      $user = $originalUser;
      $GLOBALS['fp_system_settings']['modules'] = $savedModules;
      db_query("UPDATE users SET school_id = ? WHERE user_id = 17", array($savedSchool));
    }
  }

  /**
   * Returns TRUE if someone is having their turn in user_flood_lock() for a user.
   */
  private function floodLockIsHeld(int $userId): bool {
    return intval(db_result(db_query("SELECT IS_FREE_LOCK(CONCAT('fp_flood_', MD5(CONCAT(DATABASE(), '_', ?))))", array($userId)))) === 0;
  }

  /**
   * Login attempts for the same account take turns, so many guesses sent at the same moment are
   * all counted, and every check uses what is in the database right now.
   */
  public function testLoginAttemptsTakeTurnsAndUseCurrentValues(): void {
    $userId = random_int(800000000, 899999999);
    $blockName = user_flood_block_variable_name($userId);
    $countName = user_flood_failures_variable_name($userId);

    try {
      $this->assertTrue(user_flood_login_begin($userId));
      $this->assertTrue($this->floodLockIsHeld($userId));
      $this->assertFalse($this->floodLockIsHeld($userId + 1));
      user_flood_login_register_failure($userId);
      $this->assertFalse($this->floodLockIsHeld($userId));

      // Another attempt changes the count and then the block, after we already looked at both.
      $this->assertFalse($this->loginIsBlocked($userId));
      db_query('UPDATE variables SET value = ? WHERE name = ?', array(serialize(array('count' => 5, 'last' => time())), $countName));
      user_flood_login_register_failure($userId);
      $this->assertSame(6, intval(variable_get($countName, array())['count']));

      db_query('INSERT INTO variables (name, value) VALUES (?, ?)', array($blockName, serialize(time() + 300)));
      $this->assertTrue($this->loginIsBlocked($userId));
      $this->assertFalse(user_flood_login_begin($userId));
      $this->assertFalse($this->floodLockIsHeld($userId));

      // A successful login ends the turn, too.
      variable_delete($blockName);
      $this->assertTrue(user_flood_login_begin($userId));
      user_flood_clear($userId);
      $this->assertFalse($this->floodLockIsHeld($userId));
    }
    finally {
      user_flood_unlock($userId);
      variable_delete($blockName);
      variable_delete($countName);
    }
  }

  /**
   * An event may only happen so many times within a period, separately for each user and kind of
   * event.  Once they are old enough, the events are forgotten, and cron deletes them.
   */
  public function testFloodEventsAreLimitedForEachUserAndEvent(): void {
    $userId = random_int(800000000, 899999990);
    $name = 'user_flood_event_phpunit_event_' . $userId;

    try {
      // Only checking does not count.
      for ($t = 0; $t < 5; $t++) {
        $this->assertTrue(user_flood_allow_event($userId, 'phpunit_event', 3, 60, FALSE));
      }
      $this->assertFalse($this->variableIsStored($name));
      $this->assertFalse($this->floodLockIsHeld($userId));

      for ($t = 0; $t < 3; $t++) {
        $this->assertTrue(user_flood_allow_event($userId, 'phpunit_event', 3, 60));
      }
      $this->assertFalse(user_flood_allow_event($userId, 'phpunit_event', 3, 60));
      $this->assertFalse(user_flood_allow_event($userId, 'phpunit_event', 3, 60, FALSE));
      $this->assertCount(3, variable_get($name, array())['times']);
      $this->assertFalse($this->floodLockIsHeld($userId));

      $this->assertTrue(user_flood_allow_event($userId, 'phpunit_other', 3, 60));
      $this->assertTrue(user_flood_allow_event($userId + 1, 'phpunit_event', 3, 60));
      $this->assertFalse(user_flood_allow_event(0, 'phpunit_event', 3, 60));

      // Two of them happened too long ago to count.
      variable_set($name, array('times' => array(time() - 100, time() - 90, time() - 10), 'expires' => time() + 50));
      $this->assertTrue(user_flood_allow_event($userId, 'phpunit_event', 2, 60, FALSE));
      $this->assertFalse(user_flood_allow_event($userId, 'phpunit_event', 1, 60, FALSE));
      $this->assertTrue(user_flood_allow_event($userId, 'phpunit_event', 3, 60));

      user_cron();
      $this->assertTrue($this->variableIsStored($name));
      variable_set($name, array('times' => array(time() - 100), 'expires' => time() - 40));
      user_cron();
      $this->assertFalse($this->variableIsStored($name));

      // Another request reached the limit, after we already looked.
      $this->assertTrue(user_flood_allow_event($userId, 'phpunit_event', 3, 60, FALSE));
      db_query('INSERT INTO variables (name, value) VALUES (?, ?)', array($name, serialize(array('times' => array(time(), time(), time()), 'expires' => time() + 60))));
      $this->assertFalse(user_flood_allow_event($userId, 'phpunit_event', 3, 60));
    }
    finally {
      variable_delete($name);
      variable_delete('user_flood_event_phpunit_other_' . $userId);
      variable_delete('user_flood_event_phpunit_event_' . ($userId + 1));
    }
  }
}
