<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests for the announcements module's content-type and permission hooks.
 */
class AnnouncementsTest extends FlightPathTestCase {

  protected function setUp(): void {
    parent::setUp();

    if (!function_exists('announcements_content_register_content_type')) {
      require_once __DIR__ . '/../../modules/announcements/announcements.module';
    }
  }

  /**
   * Confirms announcements expose the content fields and visibility choices
   * needed to publish dated public or faculty-only notices.
   */
  public function testAnnouncementContentTypeDefinesExpectedFields(): void {
    $types = announcements_content_register_content_type();

    $this->assertArrayHasKey('announcement', $types);
    $announcement = $types['announcement'];
    $this->assertSame('Announcement', $announcement['title']);
    $this->assertSame(
      'This is a short announcement to the user, meant to be displayed like news items in a block.',
      $announcement['description']
    );
    $this->assertSame(array('activity_datetime', 'msg', 'visibility'), array_keys($announcement['fields']));
    $this->assertSame('datetime-local', $announcement['fields']['activity_datetime']['type']);
    $this->assertSame('now', $announcement['fields']['activity_datetime']['value']);
    $this->assertTrue($announcement['fields']['activity_datetime']['required']);
    $this->assertSame('textarea_editor', $announcement['fields']['msg']['type']);
    $this->assertSame('basic', $announcement['fields']['msg']['filter']);
    $this->assertSame(array(
      'public' => 'Anyone (incl. student)',
      'faculty' => 'Faculty/Staff only',
    ), $announcement['fields']['visibility']['options']);
  }

  /**
   * The announcements module defines its own permission for "Faculty/Staff only"
   * announcements.
   */
  public function testPermissionDefinesFacultyAnnouncementAccess(): void {
    $permissions = announcements_perm();

    $this->assertSame(array('view_faculty_announcements'), array_keys($permissions));
    $this->assertSame('View faculty announcements', $permissions['view_faculty_announcements']['title']);
  }

  /**
   * The dashboard shows a "Faculty/Staff only" announcement only to users with
   * view_faculty_announcements.  The engagements permission
   * (can_view_faculty_engagements) has nothing to do with it.
   */
  public function testDashboardShowsFacultyAnnouncementsOnlyWithAnnouncementPermission(): void {
    global $user;

    $originalUser = $user;
    $loggedInExisted = array_key_exists('fp_logged_in', $_SESSION);
    $originalLoggedIn = $_SESSION['fp_logged_in'] ?? NULL;
    $title = 'PHPUnit faculty announcement ' . uniqid();
    $cid = 0;

    try {
      // A published, faculty-only announcement, dated in the future so it is among the newest shown.
      db_query("INSERT INTO content (vid, user_id, type, title, posted, updated, published, delete_flag) VALUES (0, 1, 'announcement', ?, ?, ?, 1, 0)", array($title, time(), time()));
      $cid = intval(db_insert_id());
      $vid = $cid + 900000000;
      db_query('UPDATE content SET vid = ? WHERE cid = ?', array($vid, $cid));
      db_query("INSERT INTO content__announcement (cid, vid, field__activity_datetime, field__msg, field__visibility) VALUES (?, ?, '2099-01-01 00:00:00', '', 'faculty')", array($cid, $vid));

      $renderDashboard = function (array $permissions) use ($cid, $vid, $title) {
        global $user;
        $user = (object) array(
          'id' => 987657,
          'cwid' => 'TEST-ANNOUNCE-FACULTY',
          'name' => 'testannounce',
          'f_name' => '',
          'l_name' => '',
          'is_student' => FALSE,
          'is_faculty' => TRUE,
          'school_id' => 0,
          'roles' => array(),
          'settings' => array(),
          'permissions' => array_merge(array('access_logged_in_content'), $permissions),
        );
        $GLOBALS['content_cache'][$cid] = (object) array(
          'cid' => $cid,
          'vid' => $vid,
          'type' => 'announcement',
          'title' => $title,
          'published' => 1,
          'user_id' => 1,
          'field__activity_datetime' => array('value' => '2099-01-01 00:00:00'),
          'field__msg' => array('value' => '', 'display_value' => ''),
          'field__visibility' => array('value' => 'faculty'),
        );
        $output = system_display_dashboard_page();
        if (is_array($output)) {
          $output = fp_render_content($output);
        }
        return (string) $output;
      };

      $_SESSION['fp_logged_in'] = TRUE;

      $this->assertStringNotContainsString($title, $renderDashboard(array()));
      $this->assertStringNotContainsString($title, $renderDashboard(array('can_view_faculty_engagements')));
      $this->assertStringContainsString($title, $renderDashboard(array('view_faculty_announcements')));
    }
    finally {
      $user = $originalUser;
      unset($GLOBALS['content_cache']);
      if ($cid) {
        db_query('DELETE FROM content__announcement WHERE cid = ?', array($cid));
        db_query('DELETE FROM content WHERE cid = ?', array($cid));
      }
      if ($loggedInExisted) {
        $_SESSION['fp_logged_in'] = $originalLoggedIn;
      }
      else {
        unset($_SESSION['fp_logged_in']);
      }
    }
  }

  /**
   * Schema update 1 gives view_faculty_announcements to every role which had
   * can_view_faculty_engagements (the permission the dashboard used to check),
   * so nobody loses access on upgrade.  It never adds a duplicate grant, never
   * touches other roles, and does nothing once the site is on schema 1.
   */
  public function testUpdateCopiesFacultyEngagementGrantToAnnouncementPermission(): void {
    if (!function_exists('announcements_update')) {
      require_once __DIR__ . '/../../modules/announcements/announcements.install';
    }

    $engagementsOnly = 987001;
    $both = 987002;
    $neither = 987003;
    $testRids = array($engagementsOnly, $both, $neither);
    $maxPid = intval(db_result(db_query('SELECT COALESCE(MAX(pid), 0) FROM role_permissions')));
    $maxWid = intval(db_result(db_query('SELECT COALESCE(MAX(wid), 0) FROM watchdog')));

    $countGrants = function ($rid) {
      return intval(db_result(db_query("SELECT COUNT(*) FROM role_permissions WHERE rid = ? AND perm = 'view_faculty_announcements'", array($rid))));
    };

    try {
      db_query("INSERT INTO role_permissions (rid, perm) VALUES (?, 'can_view_faculty_engagements')", array($engagementsOnly));
      db_query("INSERT INTO role_permissions (rid, perm) VALUES (?, 'can_view_faculty_engagements')", array($both));
      db_query("INSERT INTO role_permissions (rid, perm) VALUES (?, 'view_faculty_announcements')", array($both));
      db_query("INSERT INTO role_permissions (rid, perm) VALUES (?, 'view_announcement_content')", array($neither));

      announcements_update(0, 1);

      $this->assertSame(1, $countGrants($engagementsOnly));
      $this->assertSame(1, $countGrants($both));
      $this->assertSame(0, $countGrants($neither));

      // Already on schema 1: nothing more is added, even for a role granted the old permission since.
      db_query("INSERT INTO role_permissions (rid, perm) VALUES (?, 'can_view_faculty_engagements')", array($neither));
      announcements_update(1, 1);

      $this->assertSame(1, $countGrants($engagementsOnly));
      $this->assertSame(1, $countGrants($both));
      $this->assertSame(0, $countGrants($neither));
    }
    finally {
      $placeholders = implode(',', array_fill(0, count($testRids), '?'));
      db_query("DELETE FROM role_permissions WHERE rid IN ($placeholders)", $testRids);
      // The update also runs over any real roles in the test database; undo only what it added there.
      db_query("DELETE FROM role_permissions WHERE pid > ? AND perm = 'view_faculty_announcements'", array($maxPid));
      db_query("DELETE FROM watchdog WHERE wid > ? AND type = 'announcements'", array($maxWid));
    }
  }
}
