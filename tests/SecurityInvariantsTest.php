<?php

require_once __DIR__ . '/bootstrap.php';

/**
 * Security invariants which span every core module: which routes are public,
 * that every route has an access rule, which permissions only user 1 may grant,
 * and which plain GET routes need a per-session token.
 *
 * These tests list today's reviewed state on purpose.  If one fails because you
 * added or changed a route or permission, review the change for security (who
 * can reach it, what it does with request data, whether it checks access to the
 * record it touches), and only then update the list here.
 */
class SecurityInvariantsTest extends FlightPathTestCase {

  /**
   * Returns the names of the core modules (those in the modules/ directory),
   * loading any whose .module file is not already included.
   *
   * @return array
   *   The module names, such as "system" and "advise".
   */
  private function getCoreModules(): array {
    $modules = array();
    foreach (glob(__DIR__ . '/../modules/*', GLOB_ONLYDIR) as $dir) {
      $module = basename($dir);
      $file = $dir . '/' . $module . '.module';
      if (!file_exists($file)) {
        continue;
      }
      require_once $file;
      $modules[] = $module;
    }

    $this->assertNotEmpty($modules);

    return $modules;
  }

  /**
   * Returns every route defined by the core modules' hook_menu() implementations.
   *
   * @return array
   *   Keyed by "module: path", with the route's definition as the value.
   */
  private function getCoreRoutes(): array {
    $routes = array();
    foreach ($this->getCoreModules() as $module) {
      $function = $module . '_menu';
      if (!function_exists($function)) {
        continue;
      }
      foreach ($function() as $path => $item) {
        $routes["$module: $path"] = $item;
      }
    }

    $this->assertNotEmpty($routes);

    return $routes;
  }

  /**
   * Returns TRUE if menu_check_user_access() lets anyone, including anonymous
   * visitors, reach this route.
   *
   * @param array $item
   *   The route's definition from hook_menu().
   *
   * @return bool
   */
  private function routeIsPublic(array $item): bool {
    $callback = $item['access_callback'] ?? NULL;

    return ($callback === TRUE || $callback === 1 || $callback === '1');
  }

  /**
   * Only these routes may be reached without logging in or holding a permission.
   * Each was reviewed: most check a token, signature or record themselves.
   */
  public function testOnlyReviewedRoutesArePublic(): void {
    $expected = array(
      'advise: view/print',
      'advise: what-if/print',
      'batch: batch-ajax-callback/%',
      'batch: batch-finished/%',
      'batch: batch-processing/%',
      'content: content-dialog-handle-after-save',
      'engagements: engagements-handle-incoming-mailgun-email',
      'engagements: engagements-handle-incoming-sms',
      'engagements: engagements-track/%/%/pixel.gif',
      'system: disable-login',
      'system: disable-student-login',
      'system: install-finished',
      'system: login',
      'system: login-help',
      'system: logout',
      'system: main',
      'system: mfa-login',
      'system: popup-contact-form/thank-you',
      'system: system-handle-form-submit',
    );

    $public = array();
    foreach ($this->getCoreRoutes() as $key => $item) {
      if ($this->routeIsPublic($item)) {
        $public[] = $key;
      }
    }

    sort($expected);
    sort($public);

    $this->assertSame($expected, $public, 'The set of public routes changed. Review the new or changed route for security before updating this list.');
  }

  /**
   * Every route must say who may reach it: TRUE, a named access callback, or
   * permission names in access_arguments.  A route with neither would depend
   * on what menu_check_user_access() happens to do with missing values.
   */
  public function testEveryRouteDeclaresAnAccessRule(): void {
    $missing = array();
    foreach ($this->getCoreRoutes() as $key => $item) {
      if ($this->routeIsPublic($item)) {
        continue;
      }

      $callback = $item['access_callback'] ?? '';
      $arguments = $item['access_arguments'] ?? array();

      // A named callback may legitimately take no arguments.
      if (is_string($callback) && $callback !== '') {
        continue;
      }

      if (!is_array($arguments) || count($arguments) == 0 || (string) reset($arguments) === '') {
        $missing[] = $key;
      }
    }

    $this->assertSame(array(), $missing, 'These routes have no access rule.');
  }

  /**
   * A misspelled access callback must be caught here, not discovered in production.
   */
  public function testNamedAccessCallbacksExist(): void {
    $unknown = array();
    foreach ($this->getCoreRoutes() as $key => $item) {
      $callback = $item['access_callback'] ?? '';
      if (!is_string($callback) || $callback === '' || $callback === '1') {
        continue;
      }
      if (!function_exists($callback)) {
        $unknown[] = "$key -> $callback";
      }
    }

    $this->assertSame(array(), $unknown, 'These routes name an access callback which does not exist.');
  }

  /**
   * These permissions lead to code execution, impersonation or full control of
   * accounts, so only user 1 may grant them.  user_permissions_form_submit()
   * enforces "admin_restricted" on save (see UserModuleTest).
   */
  public function testDangerousPermissionsStayAdminRestricted(): void {
    $expected = array(
      'batch: batch_run_test',
      'encryption: administer_encryption',
      'engagements: administer_engagements',
      'masquerade: access_masquerade',
      'student_search: administer_student_search',
      'system: administer_modules',
      'system: execute_php',
      'system: view_fpm_debug',
      'user: can_edit_permissions',
      'user: delete_users',
    );

    $restricted = array();
    foreach ($this->getCoreModules() as $module) {
      $function = $module . '_perm';
      if (!function_exists($function)) {
        continue;
      }
      foreach ($function() as $perm => $definition) {
        if (is_array($definition) && !empty($definition['admin_restricted'])) {
          $restricted[] = "$module: $perm";
        }
      }
    }

    sort($expected);
    sort($restricted);

    // A permission may be added to this set after review, but none may leave it.
    foreach ($expected as $perm) {
      $this->assertContains($perm, $restricted, "$perm must stay admin_restricted.");
    }
  }

  /**
   * These routes change data on a plain GET request, so they need a per-session
   * token (see menu_execute_page_request()), or a link in an email or another
   * site could perform them for a logged-in user.
   */
  public function testStateChangingGetRoutesKeepTheirToken(): void {
    $expected = array(
      'advise: admin-tools/clear-advising-cache',
      'comments: comments/delete-comment',
      'masquerade: masquerade',
      'student_files: student-files/handle-delete/%/%',
      'system: admin-tools/clear-cache',
      'system: admin/config/clear-menu-cache',
      'system: admin/config/run-cron',
      'system: system/uninstall-module',
    );

    $routes = $this->getCoreRoutes();
    foreach ($expected as $key) {
      $this->assertArrayHasKey($key, $routes, "Route $key no longer exists.");
      $this->assertTrue(!empty($routes[$key]['page_settings']['token_required']), "Route $key must keep token_required.");
    }
  }

  /**
   * Before PHP 8.1, htmlentities() and htmlspecialchars() leave single quotes alone unless they are given
   * ENT_QUOTES.  These files print values inside of single quotes.
   */
  public function testValuesPrintedInQuotesAreEscapedWithEntQuotes(): void {
    foreach (array('includes/render.inc', 'includes/theme.inc', 'modules/stats/stats.module', 'modules/course_search/course_search.module') as $file) {
      foreach (file(__DIR__ . '/../' . $file) as $number => $line) {
        if (preg_match('/^\s*(\/\/|\*)/', $line) || !preg_match('/\b(htmlentities|htmlspecialchars)\(/', $line)) {
          continue;
        }
        $this->assertStringContainsString('ENT_QUOTES', $line, $file . ':' . ($number + 1));
      }
    }
    $this->addToAssertionCount(1);
  }

}
