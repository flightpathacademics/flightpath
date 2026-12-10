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
}
