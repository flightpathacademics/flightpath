<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests for the schools module's "Override Default school value?" save handler.
 */
class SchoolsTest extends FlightPathTestCase {

  protected function setUp(): void {
    parent::setUp();
    if (!function_exists('schools_override_elements_form_submit')) {
      require_once __DIR__ . '/../../modules/schools/schools.module';
    }
  }

  protected function tearDown(): void {
    variable_set('school_override__rhh_text~~school_2', '');
    variable_set('school_override__rhh_boxes~~school_2', '');
    parent::tearDown();
  }

  public function testOverrideSavesForTextfieldAndCheckboxesFields(): void {
    $form_state = array(
      'values' => array('school_id' => 2),
      'POST' => array(
        'fields_to_check_override' => 'rhh_text~~school_2,rhh_boxes~~school_2,',
        'school_override__rhh_text~~school_2' => 'yes',
        // Checkboxes fields post their override box under the inner-wrapper- name.
        'school_override__inner-wrapper-rhh_boxes~~school_2' => 'yes',
      ),
    );
    schools_override_elements_form_submit(array(), $form_state);

    $this->assertSame('yes', variable_get('school_override__rhh_text~~school_2'));
    $this->assertSame('yes', variable_get('school_override__rhh_boxes~~school_2'));
  }

  public function testUncheckedOverrideSavesNo(): void {
    $form_state = array(
      'values' => array('school_id' => 2),
      'POST' => array('fields_to_check_override' => 'rhh_boxes~~school_2,'),
    );
    schools_override_elements_form_submit(array(), $form_state);
    $this->assertSame('no', variable_get('school_override__rhh_boxes~~school_2'));
  }





  /**
   * Confirms the built-in default school is available consistently through
   * structured definitions, Form API options, and human-readable lookups.
   */
  public function testDefaultSchoolDefinitionsAndFapiOptionsAreAvailable(): void {
    $definitions = schools_get_school_definitions(TRUE);
    $options = schools_get_schools_for_fapi(TRUE, FALSE, 'degree', TRUE);

    $this->assertSame(0, intval($definitions[0]['school_id']));
    $this->assertSame('', $definitions[0]['school_code']);
    $this->assertSame('Default', $definitions[0]['name']);
    $this->assertStringContainsString('Default', $options[0]);
    $this->assertSame('Default', schools_get_school_name_for_id(0));
    $this->assertSame('-', schools_get_school_code_for_id(0));
  }

  /**
   * Confirms Schools converts default configuration routes into tab-family
   * defaults and adds per-entity access callbacks to editable data routes.
   */
  public function testMenuAlterAssignsSchoolTabsAndEntityAccessChecks(): void {
    $items = array(
      'admin/config/school-data' => array('type' => MENU_TYPE_NORMAL_ITEM, 'tab_parent' => 'admin-tools/admin', 'page_settings' => array()),
      'admin/config/course-search' => array('type' => MENU_TYPE_NORMAL_ITEM, 'tab_parent' => 'admin-tools/admin', 'page_settings' => array()),
      'admin/degrees/edit-degree/%/%' => array(),
      'admin/groups/edit-group' => array(),
      'admin/courses/edit-course' => array(),
    );

    schools_menu_alter($items);

    $this->assertSame(MENU_TYPE_DEFAULT_TAB, $items['admin/config/school-data']['type']);
    $this->assertSame('config_school_settings', $items['admin/config/school-data']['tab_family']);
    $this->assertSame('Default', $items['admin/config/school-data']['page_settings']['tab_title']);
    $this->assertArrayNotHasKey('tab_parent', $items['admin/config/school-data']);
    $this->assertSame('course_search_settings', $items['admin/config/course-search']['tab_family']);
    $this->assertSame('schools_check_access', $items['admin/degrees/edit-degree/%/%']['access_callback']);
    $this->assertSame(array(2, 3, 4), $items['admin/degrees/edit-degree/%/%']['access_arguments']);
    $this->assertSame(array(2, 'request_group_id', 'group_catalog_year'), $items['admin/groups/edit-group']['access_arguments']);
    $this->assertSame(array(2, 'request_course_id', 'course_catalog_year'), $items['admin/courses/edit-course']['access_arguments']);
  }

  /**
   * Ensures school-specific degree, group, course, user-management, and search
   * permissions are generated for the built-in default school.
   */
  public function testPermissionsIncludeDefaultSchoolCapabilities(): void {
    $permissions = schools_perm();

    $this->assertArrayHasKey('administer_schools', $permissions);
    $this->assertArrayHasKey('administer_0_degree_data', $permissions);
    $this->assertArrayHasKey('administer_0_group_data', $permissions);
    $this->assertArrayHasKey('administer_0_course_data', $permissions);
    $this->assertArrayHasKey('manage_0_user_data', $permissions);
    $this->assertArrayHasKey('search_students_0', $permissions);
  }

  /**
   * Editing data for a school needs that school's own permission.
   */
  public function testEditingDataNeedsPermissionForTheSchool(): void {
    global $user;
    $user->uid = 16;
    $user->permissions = array('administer_2_degree_data', 'manage_3_user_data');

    $this->assertTrue(schools_user_may_edit_data_for_school(0, 'degree'));
    $this->assertTrue(schools_user_may_edit_data_for_school(2, 'degree'));
    $this->assertFalse(schools_user_may_edit_data_for_school(2, 'group'));
    $this->assertFalse(schools_user_may_edit_data_for_school(3, 'degree'));
    $this->assertTrue(schools_user_may_edit_data_for_school(3, 'user'));
    $this->assertFalse(schools_user_may_edit_data_for_school(2, 'user'));
  }

  /**
   * A record is only moved to another school if the user may edit both the present school and the new one.
   */
  public function testSchoolChangeIsRefusedWithoutPermission(): void {
    global $user;
    $groupId = 5990001;
    db_query("INSERT INTO draft_groups (group_id, group_name, catalog_year, school_id) VALUES (?, 'phpunit_school', 2006, 2)", array($groupId));

    try {
      $user->uid = 16;
      $user->permissions = array('can_edit_data_entry', 'administer_3_group_data');
      $form = array('schools_school' => array('type' => 'select', 'value' => 2, 'options' => array(0 => 'Default', 3 => 'Three')));
      $values = array('schools_entity_type' => 'group', 'schools_entity_id' => $groupId, 'schools_school' => 3, 'group_id' => $groupId, 'de_catalog_year' => 2006);

      // Not allowed to edit school 2.
      $state = array('values' => $values);
      schools_data_form_submit($form, $state);
      $this->assertSame(2, $this->getDraftGroupSchool($groupId));
      $this->assertSame(2, intval($state['values']['schools_school']));

      // Allowed to edit school 2, but school 4 was not one of the options.
      $user->permissions[] = 'administer_2_group_data';
      $state = array('values' => array('schools_school' => 4) + $values);
      schools_data_form_submit($form, $state);
      $this->assertSame(2, $this->getDraftGroupSchool($groupId));

      $state = array('values' => $values);
      schools_data_form_submit($form, $state);
      $this->assertSame(3, $this->getDraftGroupSchool($groupId));
    }
    finally {
      db_query("DELETE FROM draft_groups WHERE group_id = ?", array($groupId));
    }
  }

  /**
   * The school which is checked belongs to the same record as the one which the form will edit.
   */
  public function testAccessCheckReadsTheIdTheSameWayAsTheForm(): void {
    global $user;
    $groupId = 5990002;
    db_query("INSERT INTO draft_groups (group_id, group_name, catalog_year, school_id) VALUES (?, 'phpunit_school', 2006, 2)", array($groupId));

    try {
      $user->uid = 16;
      $user->permissions = array('can_edit_data_entry', 'administer_0_group_data');

      foreach (array('5990002', '5;990002', ' 5 990002') as $id) {
        $_REQUEST['group_id'] = $id;
        $this->assertSame((string) $groupId, fp_clean_id($id));
        $this->assertFalse(schools_check_access('edit-group', '', ''), $id);
      }

      $user->permissions[] = 'administer_2_group_data';
      $this->assertTrue(schools_check_access('edit-group', '', ''));
    }
    finally {
      unset($_REQUEST['group_id']);
      db_query("DELETE FROM draft_groups WHERE group_id = ?", array($groupId));
    }
  }

  /**
   * Returns the school of a draft group.
   */
  private function getDraftGroupSchool(int $groupId): int {
    return intval(db_result(db_query("SELECT school_id FROM draft_groups WHERE group_id = ?", array($groupId))));
  }

}