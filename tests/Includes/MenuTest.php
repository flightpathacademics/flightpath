<?php

/**
 * Tests the FlightPath menu helpers.
 */
class MenuTest extends FlightPathTestCase
{
  public function testMenuGetMenuRouterItemFromDbReturnsRealMenuItem()
  {
    $item = menu_get_menu_router_item_from_db('admin-tools/admin');

    $this->assertIsArray($item);
    $this->assertSame('admin-tools/admin', $item['path']);
    $this->assertSame('admin_display_main', $item['page_callback']);
    $this->assertSame([], $item['page_arguments']);

    // This menu item does not specify an access_callback. menu_check_user_access()
    // will therefore use user_has_permission() when checking access, but the
    // inferred callback is not added back to the router item.
    $this->assertTrue(empty($item['access_callback']));
    $this->assertSame(['can_access_admin'], $item['access_arguments']);

    $this->assertSame('FlightPath Admin Console', $item['title']);
    $this->assertSame('This area contains the bulk of settings, degree entry, and other configurations for FlightPath.', $item['description']);
  }

  public function testMenuGetMenuRouterItemFromDbDeserializesPageSettings()
  {
    $item = menu_get_menu_router_item_from_db('admin-tools/admin');

    $this->assertIsArray($item['page_settings']);
    $this->assertArrayHasKey('menu_links', $item['page_settings']);
    $this->assertArrayHasKey('menu_icon', $item['page_settings']);

    $this->assertSame('Admin Tools', $item['page_settings']['menu_links'][0]['text']);
    $this->assertSame('admin-tools', $item['page_settings']['menu_links'][0]['path']);
  }

  public function testMenuGetMenuRouterItemFromDbReturnsNullForUnknownPath()
  {
    $this->assertNull(menu_get_menu_router_item_from_db('__this_path_does_not_exist__'));
  }

  /**
   * Verifies that menu_get_token_query() builds a token for the router path.
   * menu_execute_page_request() checks the token against the router pattern,
   * so one token works for every record on that route but not on another route.
   */
  public function testMenuGetTokenQueryBuildsTokenForRouterPath()
  {
    $router_path = 'student-files/handle-delete/%/%';
    $query = menu_get_token_query($router_path);

    $this->assertSame('token=' . fp_get_token($router_path), $query);

    parse_str($query, $vars);

    $this->assertTrue(fp_token_is_valid($vars['token'], $router_path));
    $this->assertFalse(fp_token_is_valid($vars['token'], 'student-files/handle-delete/123/45'));
    $this->assertFalse(fp_token_is_valid($vars['token'], 'masquerade'));
  }

  public function testMenuGetItemFindsExactRealPath()
  {
    $item = menu_get_item('admin-tools/admin');

    $this->assertIsArray($item);
    $this->assertSame('admin-tools/admin', $item['path']);
    $this->assertSame('admin_display_main', $item['page_callback']);
    $this->assertSame([], $item['page_arguments']);
    $this->assertTrue(empty($item['access_callback']));
    $this->assertSame(['can_access_admin'], $item['access_arguments']);
    $this->assertSame('FlightPath Admin Console', $item['title']);
  }

  public function testMenuGetItemFindsRealWildcardPathAndResolvesPageArgument()
  {
    $original_q = $_REQUEST['q'] ?? NULL;

    try {
      // The database stores page_arguments as [3]. Since URL pieces are
      // zero-based, position 3 in admin/config/watchdog/123 is "123".
      $_REQUEST['q'] = 'admin/config/watchdog/123';

      $item = menu_get_item('admin/config/watchdog/123');

      $this->assertIsArray($item);
      $this->assertSame('admin/config/watchdog/%', $item['path']);
      $this->assertSame('admin_display_watchdog_entry', $item['page_callback']);
      $this->assertSame(['123'], $item['page_arguments']);
    }
    finally {
      if ($original_q === NULL) {
        unset($_REQUEST['q']);
      }
      else {
        $_REQUEST['q'] = $original_q;
      }
    }
  }

  public function testMenuGetItemResolvesMultiplePageArgumentPositions()
  {
    $original_q = $_REQUEST['q'] ?? NULL;

    try {
      // The route has two wildcards. Its page_arguments are
      // [form name, normal, 3, 4], so positions 3 and 4 resolve to
      // the two wildcard values.
      $_REQUEST['q'] = 'admin/degrees/edit-degree/6104/2020';

      $item = menu_get_item('admin/degrees/edit-degree/6104/2020');

      $this->assertIsArray($item);
      $this->assertSame('admin/degrees/edit-degree/%/%', $item['path']);
      $this->assertSame('fp_render_form', $item['page_callback']);
      $this->assertSame(['admin_edit_degree_form', 'normal', '6104', '2020'], $item['page_arguments']);
    }
    finally {
      if ($original_q === NULL) {
        unset($_REQUEST['q']);
      }
      else {
        $_REQUEST['q'] = $original_q;
      }
    }
  }

  public function testMenuGetItemResolvesNumericAccessArgument()
  {
    $original_q = $_REQUEST['q'] ?? NULL;

    try {
      // This route stores access_arguments as ["add", 2].
      // Position 2 is the first wildcard value in the URL.
      $_REQUEST['q'] = 'content/add/foo/bar/baz/qux/quux';

      $item = menu_get_item('content/add/foo/bar/baz/qux/quux');

      $this->assertIsArray($item);
      $this->assertSame('content/add/%/%/%/%/%', $item['path']);
      $this->assertSame('content_user_access', $item['access_callback']);
      $this->assertSame(['add', 'foo'], $item['access_arguments']);
    }
    finally {
      if ($original_q === NULL) {
        unset($_REQUEST['q']);
      }
      else {
        $_REQUEST['q'] = $original_q;
      }
    }
  }

  public function testMenuGetItemResolvesMultipleNumericPageArguments()
  {
    $original_q = $_REQUEST['q'] ?? NULL;

    try {
      // user/%/edit-attribute/% stores page_arguments as
      // [form name, empty string, 1, 3]. Positions 1 and 3 therefore
      // resolve to the two wildcard values in the requested URL.
      $_REQUEST['q'] = 'user/12345/edit-attribute/email';

      $item = menu_get_item('user/12345/edit-attribute/email');

      $this->assertIsArray($item);
      $this->assertSame('user/%/edit-attribute/%', $item['path']);
      $this->assertSame('fp_render_form', $item['page_callback']);
      $this->assertSame(['user_edit_attribute_form', '', '12345', 'email'], $item['page_arguments']);
    }
    finally {
      if ($original_q === NULL) {
        unset($_REQUEST['q']);
      }
      else {
        $_REQUEST['q'] = $original_q;
      }
    }
  }

  public function testMenuGetItemReturnsNullForUnknownPath()
  {
    $this->assertNull(menu_get_item('__this_path_does_not_exist__'));
  }

  public function testMenuGetItemsBeginningWithReturnsRealMenuItems()
  {
    $items = menu_get_items_beginning_with('admin/config/watchdog');

    $paths = array_map(static function ($item) {
      return $item['path'];
    }, $items);

      $this->assertContains('admin/config/watchdog', $paths);
      $this->assertContains('admin/config/watchdog/%', $paths);
  }

  public function testMenuGetItemsBeginningWithIncludesChildPaths()
  {
    $items = menu_get_items_beginning_with('admin/degrees');

    $paths = array_map(static function ($item) {
      return $item['path'];
    }, $items);

      $this->assertContains('admin/degrees', $paths);
      $this->assertContains('admin/degrees/add-degree', $paths);
      $this->assertContains('admin/degrees/copy-degree', $paths);
      $this->assertContains('admin/degrees/edit-degree/%/%', $paths);
  }

  public function testMenuGetItemsInTabFamilyReturnsRealTabFamilyItems()
  {
    $items = menu_get_items_in_tab_family('users');

    $paths = array_map(static function ($item) {
      return $item['path'];
    }, $items);

      $this->assertSame(['admin/users/faculty', 'admin/users/students'], $paths);
  }

  public function testMenuGetItemsInTabFamilyReturnsItemsInWeightOrder()
  {
    $items = menu_get_items_in_tab_family('advise-toolbox');

    $paths = array_map(static function ($item) {
      return $item['path'];
    }, $items);

      $this->assertSame([
        'advise/popup-toolbox/transfers',
        'advise/popup-toolbox/substitutions',
        'advise/popup-toolbox/moved',
        'advise/popup-toolbox/courses',
      ], $paths);
  }

  public function testMenuCheckUserAccessAcceptsLiteralOne()
  {
    $router_item = [
      'access_callback' => '1',
      'access_arguments' => [],
    ];

    $this->assertTrue(menu_check_user_access($router_item));
  }

  public function testMenuCheckUserAccessAcceptsIntegerOne()
  {
    $router_item = [
      'access_callback' => 1,
      'access_arguments' => [],
    ];

    $this->assertTrue(menu_check_user_access($router_item));
  }

  public function testMenuCheckUserAccessAcceptsBooleanTrue()
  {
    $router_item = [
      'access_callback' => TRUE,
      'access_arguments' => [],
    ];

    $this->assertTrue(menu_check_user_access($router_item));
  }

  public function testMenuCheckUserAccessRejectsMissingRouterItem()
  {
    $this->assertFalse(menu_check_user_access(NULL));
    $this->assertFalse(menu_check_user_access(FALSE));
    $this->assertFalse(menu_check_user_access(''));
  }

  public function testMenuCheckUserAccessUsesUserHasPermissionWhenCallbackMissing()
  {
    $router_item = [
      'access_callback' => NULL,
      'access_arguments' => ['can_access_admin'],
    ];

    // user_has_permission() is the default callback when access_callback
    // is missing but access_arguments are present.
    $this->assertTrue(menu_check_user_access($router_item));
  }

  public function testMenuCheckUserAccessCallsNamedCallbackWithArguments()
  {
    $router_item = [
      'access_callback' => 'menu_test_access_callback',
      'access_arguments' => ['allowed', 42],
    ];

    $this->assertTrue(menu_check_user_access($router_item));
  }

  public function testMenuCheckUserAccessReturnsFalseWhenNamedCallbackDeniesAccess()
  {
    $router_item = [
      'access_callback' => 'menu_test_deny_access_callback',
      'access_arguments' => [],
    ];

    $this->assertFalse(menu_check_user_access($router_item));
  }

  public function testMenuGetModulePathReturnsFalseForUnknownModule()
  {
    $this->assertFalse(menu_get_module_path('__definitely_not_a_real_module__'));
  }

  /**
   * Verifies that fp_get_internal_referer() only ever returns a page on this
   * site, as an internal path and query, with or without clean URLs.
   */
  public function testInternalRefererIsOnlyEverAPageOnThisSite()
  {
    $originalBaseUrl = $GLOBALS['fp_system_settings']['base_url'] ?? NULL;
    $refererExisted = array_key_exists('HTTP_REFERER', $_SERVER);
    $originalReferer = $_SERVER['HTTP_REFERER'] ?? NULL;

    try {
      $GLOBALS['fp_system_settings']['base_url'] = 'https://fp.example.edu/flightpath';

      unset($_SERVER['HTTP_REFERER']);
      $this->assertFalse(fp_get_internal_referer());

      $_SERVER['HTTP_REFERER'] = 'https://fp.example.edu/flightpath/admin-tools/admin';
      $this->assertSame(array('path' => 'admin-tools/admin', 'vars' => array()), fp_get_internal_referer());

      $_SERVER['HTTP_REFERER'] = 'https://fp.example.edu/flightpath/history?current_student_cwid=123&token=abc#top';
      $this->assertSame(array('path' => 'history', 'vars' => array('current_student_cwid' => '123', 'token' => 'abc')), fp_get_internal_referer());

      // Without clean URLs, the path is in "q".
      $_SERVER['HTTP_REFERER'] = 'https://fp.example.edu/flightpath/index.php?q=admin-tools/admin&x=1';
      $this->assertSame(array('path' => 'admin-tools/admin', 'vars' => array('x' => '1')), fp_get_internal_referer());

      // Another site, a look-alike host, and anything which is not an internal path are refused.
      foreach (array(
        'https://evil.example.com/flightpath/admin-tools/admin',
        'https://fp.example.edu.evil.example.com/flightpath/admin-tools/admin',
        'https://fp.example.edu/flightpathother/admin-tools/admin',
        'https://fp.example.edu/flightpath/index.php?q=https://evil.example.com/',
        'https://fp.example.edu/flightpath//evil.example.com/',
        'https://fp.example.edu/flightpath/',
      ) as $referer) {
        $_SERVER['HTTP_REFERER'] = $referer;
        $this->assertFalse(fp_get_internal_referer(), $referer);
      }

      // With no base URL configured, we cannot tell what is on this site.
      $GLOBALS['fp_system_settings']['base_url'] = '';
      $_SERVER['HTTP_REFERER'] = 'https://fp.example.edu/flightpath/admin-tools/admin';
      $this->assertFalse(fp_get_internal_referer());
    }
    finally {
      $GLOBALS['fp_system_settings']['base_url'] = $originalBaseUrl;
      if ($refererExisted) $_SERVER['HTTP_REFERER'] = $originalReferer; else unset($_SERVER['HTTP_REFERER']);
    }
  }

  /**
   * Verifies where the user is sent when a link's token is missing or out of
   * date: back to the ordinary page they came from (without its own stale
   * token), and otherwise to the fallback (the front page, unless the caller
   * names one).  Also verifies the message they are shown is only added once.
   */
  public function testInvalidTokenSendsUserBackToThePageTheyCameFrom()
  {
    $originalBaseUrl = $GLOBALS['fp_system_settings']['base_url'] ?? NULL;
    $refererExisted = array_key_exists('HTTP_REFERER', $_SERVER);
    $originalReferer = $_SERVER['HTTP_REFERER'] ?? NULL;
    $messagesExisted = array_key_exists('fp_messages', $_SESSION);
    $originalMessages = $_SESSION['fp_messages'] ?? NULL;
    $front = array('path' => '<front>', 'query' => '');
    $originalPageSettings = (string) db_result(db_query('SELECT page_settings FROM menu_router WHERE path = ?', array('admin-tools/admin')));

    try {
      $GLOBALS['fp_system_settings']['base_url'] = 'https://fp.example.edu/flightpath';

      // The usual case: a link on the Admin Console.
      $_SERVER['HTTP_REFERER'] = 'https://fp.example.edu/flightpath/admin-tools/admin';
      $this->assertSame(array('path' => 'admin-tools/admin', 'query' => ''), menu_get_invalid_token_redirect());

      // The page they came from keeps its query, but not a token of its own.
      $_SERVER['HTTP_REFERER'] = 'https://fp.example.edu/flightpath/admin-tools/admin?token=stale&current_student_cwid=123';
      $this->assertSame(array('path' => 'admin-tools/admin', 'query' => 'current_student_cwid=123'), menu_get_invalid_token_redirect());

      // No Referer, another site, a page which does not exist, or a page which requires a token itself.
      unset($_SERVER['HTTP_REFERER']);
      $this->assertSame($front, menu_get_invalid_token_redirect());
      $_SERVER['HTTP_REFERER'] = 'https://evil.example.com/flightpath/admin-tools/admin';
      $this->assertSame($front, menu_get_invalid_token_redirect());
      $_SERVER['HTTP_REFERER'] = 'https://fp.example.edu/flightpath/no-such-page-phpunit';
      $this->assertSame($front, menu_get_invalid_token_redirect());
      // (We mark the Admin Console as requiring a token for a moment, so this does not depend on which
      // routes the test database has cached.)
      $settings = unserialize($originalPageSettings, array('allowed_classes' => FALSE));
      if (!is_array($settings)) {
        $settings = array();
      }
      $settings['token_required'] = TRUE;
      db_query('UPDATE menu_router SET page_settings = ? WHERE path = ?', array(serialize($settings), 'admin-tools/admin'));
      $token_item = menu_get_item('admin-tools/admin');
      $this->assertNotEmpty($token_item['page_settings']['token_required']);
      $_SERVER['HTTP_REFERER'] = 'https://fp.example.edu/flightpath/admin-tools/admin?token=stale';
      $this->assertSame($front, menu_get_invalid_token_redirect());
      db_query('UPDATE menu_router SET page_settings = ? WHERE path = ?', array($originalPageSettings, 'admin-tools/admin'));

      // A form can name its own page as the fallback (ex: the Degree tab), used only when we cannot go back.
      $view = array('path' => 'view', 'query' => 'current_student_cwid=123');
      unset($_SERVER['HTTP_REFERER']);
      $this->assertSame($view, menu_get_invalid_token_redirect('view', 'current_student_cwid=123'));
      $_SERVER['HTTP_REFERER'] = 'https://evil.example.com/flightpath/view';
      $this->assertSame($view, menu_get_invalid_token_redirect('view', 'current_student_cwid=123'));
      $_SERVER['HTTP_REFERER'] = 'https://fp.example.edu/flightpath/view?current_student_cwid=456';
      $this->assertSame(array('path' => 'view', 'query' => 'current_student_cwid=456'), menu_get_invalid_token_redirect('what-if'));

      // The message is a warning, and repeating it on the same page does not show it twice.
      $_SESSION['fp_messages'] = array();
      fp_add_expired_token_message();
      fp_add_expired_token_message();
      $this->assertCount(1, $_SESSION['fp_messages']);
      $this->assertSame('warning', $_SESSION['fp_messages'][0]['type']);
      $this->assertStringContainsString('idle', $_SESSION['fp_messages'][0]['msg']);
      $this->assertStringContainsString('try your action again', $_SESSION['fp_messages'][0]['msg']);
    }
    finally {
      $GLOBALS['fp_system_settings']['base_url'] = $originalBaseUrl;
      if ($refererExisted) $_SERVER['HTTP_REFERER'] = $originalReferer; else unset($_SERVER['HTTP_REFERER']);
      if ($messagesExisted) $_SESSION['fp_messages'] = $originalMessages; else unset($_SESSION['fp_messages']);
      db_query('UPDATE menu_router SET page_settings = ? WHERE path = ?', array($originalPageSettings, 'admin-tools/admin'));
    }
  }
}


/**
 * Test callback used by menu_check_user_access().
 *
 * These functions exist only to verify that menu_check_user_access() resolves
 * the callback name from the router item and passes access_arguments to it.
 */
function menu_test_access_callback($first, $second)
{
  return $first === 'allowed' && $second === 42;
}

function menu_test_deny_access_callback()
{
  return FALSE;
}