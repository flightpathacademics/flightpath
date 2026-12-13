<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests for Content routes, the Page type, and block declarations.
 */
class ContentTest extends FlightPathTestCase {

  private array $lastAccessRows = array();

  protected function setUp(): void {
    parent::setUp();

    if (!function_exists('content_menu')) {
      require_once __DIR__ . '/../../modules/content/content.module';
    }
  }

  protected function tearDown(): void {
    foreach ($this->lastAccessRows as $row) {
      db_query('DELETE FROM content_last_access WHERE cid = ? AND user_id = ?', array($row['cid'], $row['user_id']));
    }

    parent::tearDown();
  }

  /**
   * Confirms content administration, public-file, and record routes use their
   * dedicated access checks to protect content and attached files.
   */
  public function testMenuDefinesContentManagementAndRecordAccessRoutes(): void {
    $items = content_menu();

    $this->assertSame('content_display_content_admin_list', $items['admin-tools/content']['page_callback']);
    $this->assertSame(array('admin_content'), $items['admin-tools/content']['access_arguments']);
    $this->assertSame(MENU_TYPE_DEFAULT_TAB, $items['admin-tools/content']['type']);
    $this->assertSame(array('admin_public_files'), $items['admin-tools/content/files']['access_arguments']);
    $this->assertSame('content_user_access', $items['content/add/%']['access_callback']);
    $this->assertSame(array('add', 2), $items['content/add/%']['access_arguments']);
    $this->assertSame(array('view', 1), $items['content/%']['access_arguments']);
    $this->assertSame('content_files_user_may_download_file', $items['content-files/handle-download/%']['access_callback']);
  }

  /**
   * Ensures the built-in Page type uses the filtered rich-text body field that
   * is required for administrators to create ordinary public pages safely.
   */
  public function testContentTypeDefinesRichTextPageBody(): void {
    $types = content_content_register_content_type();
    $page = $types['page'];

    $this->assertSame('Page', $page['title']);
    $this->assertSame('This is a basic, publicly visible web page.', $page['description']);
    $this->assertSame('textarea_editor', $page['fields']['body']['type']);
    $this->assertSame('basic', $page['fields']['body']['filter']);
  }

  /**
   * Confirms the Content module advertises its primary block, allowing the
   * theme/block system to discover content rendering without querying records.
   */
  public function testBlocksDeclaresPrimaryContentBlock(): void {
    $this->assertSame(array('primary' => 'Primary content block'), content_blocks());
  }

  /**
   * Ensures file-icon selection recognizes specific MIME families first, then
   * common extensions, and falls back to the generic file icon when unknown.
   */
  public function testFileIconSelectionSupportsMimeExtensionAndFallbackCases(): void {
    $this->assertSame('fa-file-pdf-o', content_get_fontawesome_icon_for_mimetype('application/pdf'));
    $this->assertSame('fa-file-image-o', content_get_fontawesome_icon_for_mimetype('image/webp'));
    $this->assertSame('fa-file-excel-o', content_get_fontawesome_icon_for_mimetype('', 'xlsx'));
    $this->assertSame('fa-file-archive-o', content_get_fontawesome_icon_for_mimetype('', 'zip'));
    $this->assertSame('fa-file-o', content_get_fontawesome_icon_for_mimetype('application/octet-stream', 'unknown'));
  }

  /**
   * Verifies recording content access replaces the prior timestamp for the
   * same user and record, which keeps unread-alert state deterministic.
   */
  public function testLastAccessPersistsAndUpdatesForSameUser(): void {
    $cid = random_int(900000000, 999999999);
    $account = (object) array('id' => 918273, 'cwid' => 'CONTENT-TEST');
    $this->lastAccessRows[] = array('cid' => $cid, 'user_id' => $account->id);

    $this->assertSame(0, content_get_last_access($cid, $account));
    content_set_last_access($cid, $account);
    $first = content_get_last_access($cid, $account);
    content_set_last_access($cid, $account);

    $this->assertGreaterThan(0, $first);
    $this->assertSame(1, intval(db_result(db_query('SELECT COUNT(*) FROM content_last_access WHERE cid = ? AND user_id = ?', array($cid, $account->id)))));
  }

  /**
   * Verifies content access honors publication, visibility, student ownership,
   * and own-versus-any edit rights without leaking protected records.
   */
  public function testContentUserAccessHonorsVisibilityOwnershipAndPermissions(): void {
    global $user;
    $contentId = random_int(800000000, 899999999);
    $originalUser = $user;
    $cacheExisted = array_key_exists('content_cache', $GLOBALS);
    $originalCache = $GLOBALS['content_cache'] ?? NULL;
    $content = (object) array(
      'cid' => $contentId,
      'type' => 'announcement',
      'published' => 1,
      'user_id' => 62,
      'field__visibility' => array('value' => 'faculty'),
      'field__student_id' => array('value' => 'STUDENT_A'),
    );
    try {
      $GLOBALS['content_cache'][$contentId] = $content;

      $user = (object) array('id' => 1, 'cwid' => 'ADMIN', 'is_student' => FALSE, 'permissions' => array());
      $this->assertTrue(content_user_access('view', $contentId));

      // A "Faculty/Staff only" announcement also needs view_faculty_announcements to be viewed.
      $user = (object) array('id' => 62, 'cwid' => 'FACULTY', 'is_student' => FALSE, 'permissions' => array('view_announcement_content', 'edit_own_announcement_content'));
      $this->assertFalse(content_user_access('view', $contentId));
      $this->assertTrue(content_user_access('edit', $contentId));

      $user->permissions[] = 'view_faculty_announcements';
      $this->assertTrue(content_user_access('view', $contentId));
      $this->assertTrue(content_user_access('edit', $contentId));

      // The permission alone is not enough without view_announcement_content.
      $user->permissions = array('view_faculty_announcements');
      $this->assertFalse(content_user_access('view', $contentId));

      // view_faculty_announcements only matters for announcements: other faculty-only content does not need it.
      $content->type = 'engagement';
      $user->permissions = array('view_engagement_content');
      $this->assertTrue(content_user_access('view', $contentId));
      $content->type = 'announcement';

      $user = (object) array('id' => 63, 'cwid' => 'STUDENT_A', 'is_student' => TRUE, 'permissions' => array('view_announcement_content'));
      $this->assertFalse(content_user_access('view', $contentId));

      $content->field__visibility['value'] = 'public';
      $this->assertTrue(content_user_access('view', $contentId));
      $content->field__student_id['value'] = 'STUDENT_B';
      $this->assertFalse(content_user_access('view', $contentId));

      $user = (object) array('id' => 64, 'cwid' => 'FACULTY_OTHER', 'is_student' => FALSE, 'permissions' => array('edit_any_announcement_content', 'add_announcement_content'));
      $this->assertTrue(content_user_access('edit', $contentId));
      $this->assertTrue(content_user_access('add', 'announcement'));
    }
    finally {
      $user = $originalUser;
      if ($cacheExisted) $GLOBALS['content_cache'] = $originalCache; else unset($GLOBALS['content_cache']);
    }
  }

  /**
   * A file with no cid may be downloaded only if it is a public file, and a missing file is
   * refused (FP-17).  User 1 may download any existing file.
   */
  public function testFileDownloadAllowsCidZeroOnlyForPublicFiles(): void {
    global $user;
    $originalUser = clone $user;
    db_query("INSERT INTO content_files (cid, original_filename, filename, mimetype, is_encrypted, posted, `attributes`) VALUES (0, 'public.pdf', 'public.pdf', 'application/pdf', 0, ?, ?)", array(time(), CONTENT_PUBLIC_FILE));
    $publicFid = intval(db_insert_id());
    db_query("INSERT INTO content_files (cid, original_filename, filename, mimetype, is_encrypted, posted, `attributes`) VALUES (0, 'private.pdf', 'private.pdf', 'application/pdf', 0, ?, ?)", array(time(), CONTENT_ENCRYPTED_FILE));
    $privateFid = intval(db_insert_id());

    try {
      $user = fp_load_user(0);
      $this->assertTrue(content_files_user_may_download_file($publicFid));
      $this->assertFalse(content_files_user_may_download_file($privateFid));
      $this->assertFalse(content_files_user_may_download_file(2147480000));

      $user = clone $originalUser;
      $user->id = 1;
      $this->assertTrue(content_files_user_may_download_file($privateFid));
    }
    finally {
      $user = $originalUser;
      db_query('DELETE FROM content_files WHERE fid IN (?, ?)', array($publicFid, $privateFid));
    }
  }

  /**
   * The content upload folders get FlightPath's .htaccess (FP-18): content_uploads/ denies all
   * direct access, and public_uploads/ allows downloads but runs no scripts.
   */
  public function testUploadFoldersGetProtectiveHtaccess(): void {
    $originalPath = $GLOBALS['fp_system_settings']['file_system_path'];
    $root = sys_get_temp_dir() . '/fp_content_htaccess_' . substr(sha1(uniqid('', TRUE)), 0, 10);
    mkdir($root . '/custom/files/content_uploads/public_uploads', 0777, TRUE);

    try {
      $GLOBALS['fp_system_settings']['file_system_path'] = $root;
      content_protect_upload_directories();

      $uploads = $root . '/custom/files/content_uploads';
      $this->assertSame(system_get_private_htaccess(TRUE), file_get_contents($uploads . '/.htaccess'));
      $this->assertSame(system_get_private_htaccess(FALSE), file_get_contents($uploads . '/public_uploads/.htaccess'));
    }
    finally {
      $GLOBALS['fp_system_settings']['file_system_path'] = $originalPath;
      @unlink($root . '/custom/files/content_uploads/public_uploads/.htaccess');
      @unlink($root . '/custom/files/content_uploads/.htaccess');
      foreach (array('/custom/files/content_uploads/public_uploads', '/custom/files/content_uploads', '/custom/files', '/custom', '') as $dir) {
        @rmdir($root . $dir);
      }
    }
  }

  /**
   * Content types may have fields with no type (plain markup, as in survey_submission), and
   * cfieldset fields whose elements have no saved value.  Loading and viewing such content must not
   * raise PHP warnings or deprecations (which were emailed in the PHP error report).
   */
  public function testContentLoadAndViewHandleUntypedFieldsAndEmptyFieldsets(): void {
    $cid = 990100;
    $hadTypesCache = array_key_exists('content_types_cache', $GLOBALS);
    $originalTypesCache = $GLOBALS['content_types_cache'] ?? NULL;
    $errors = array();
    $handlerActive = FALSE;

    try {
      $types = content_get_types();
      $types['page']['fields'] = array(
        'mark_top' => array(
          'value' => '<p>Intro</p>',
          'weight' => 1,
        ),
        'body' => array(
          'type' => 'textarea',
          'label' => 'Body',
        ),
        'advanced_fs' => array(
          'type' => 'cfieldset',
          'label' => 'Advanced',
          'elements' => array(
            0 => array(
              'not_saved' => array(
                'type' => 'textarea',
                'label' => 'Not saved',
              ),
            ),
          ),
        ),
      );
      $GLOBALS['content_types_cache'] = $types;
      unset($GLOBALS['content_cache'][$cid]);

      db_query("INSERT INTO content (cid, vid, type, title, published, delete_flag, user_id, posted, updated) VALUES (?, ?, 'page', 'phpunit page', 1, 0, 1, ?, ?)",
               array($cid, $cid, time(), time()));
      db_query("INSERT INTO content__page (cid, vid, field__body) VALUES (?, ?, ?)", array($cid, $cid, 'Hello'));

      set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$errors) {
        // Skip errors silenced with @ (as FlightPath's own error handler does).
        if (!(error_reporting() & $errno)) {
          return TRUE;
        }
        $errors[] = "$errstr ($errline) " . basename($errfile);
        return TRUE;
      });
      $handlerActive = TRUE;

      $content = content_load($cid, TRUE);
      $this->assertSame('Hello', $content->field__body['display_value']);
      $this->assertSame('', $content->field__not_saved['display_value']);

      $render = content_view_content($cid);
      restore_error_handler();
      $handlerActive = FALSE;

      $this->assertSame(array(), $errors);
      $this->assertNotEmpty($render);
    }
    finally {
      if ($handlerActive) {
        // An assertion failed before the handler was restored above.
        restore_error_handler();
      }
      db_query("DELETE FROM content WHERE cid = ?", array($cid));
      db_query("DELETE FROM content__page WHERE cid = ?", array($cid));
      unset($GLOBALS['content_cache'][$cid]);
      if ($hadTypesCache) {
        $GLOBALS['content_types_cache'] = $originalTypesCache;
      }
      else {
        unset($GLOBALS['content_types_cache']);
      }
    }
  }
}
