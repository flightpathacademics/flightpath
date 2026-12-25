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

  /**
   * Text which looks like serialized data is returned as the text it is, since anyone may have typed
   * it.  Only fields which accept multiple values are unserialized, and never into objects.
   */
  public function testFieldValuesAreOnlyUnserializedForMultipleValueFields(): void {
    $list = serialize(array('a', 'b'));
    $object = serialize(new ArrayObject(array('a')));

    foreach (array($list, $object, 'b:0;', 'i:5;', 'Hello', '') as $text) {
      $this->assertSame($text, content_get_field_value_from_db($text, array('type' => 'textarea')));
      $this->assertSame($text, content_get_field_value_from_db($text, array('type' => 'textfield', 'multiple' => FALSE)));
      $this->assertSame($text, content_get_field_value_from_db($text, array('type' => 'file', 'multiple' => TRUE)));
    }

    $multiple = array('type' => 'select', 'multiple' => TRUE);
    $this->assertSame(array('a', 'b'), content_get_field_value_from_db($list, $multiple));
    $this->assertSame($object, content_get_field_value_from_db($object, $multiple));
    $this->assertSame('Hello', content_get_field_value_from_db('Hello', $multiple));
    $this->assertNull(content_get_field_value_from_db(NULL, $multiple));

    $nested = content_get_field_value_from_db(serialize(array(new ArrayObject(array('a')))), $multiple);
    $this->assertNotInstanceOf(ArrayObject::class, $nested[0]);
  }

  /**
   * Content whose text looks like serialized data can still be loaded and viewed.
   */
  public function testContentWithSerializedLookingTextStillLoads(): void {
    $cid = 990101;

    try {
      foreach (array(serialize(array('a' => 'b')), serialize(new ArrayObject(array('a')))) as $text) {
        db_query("INSERT INTO content (cid, vid, type, title, published, delete_flag, user_id, posted, updated) VALUES (?, ?, 'page', 'phpunit page', 1, 0, 1, ?, ?)",
                 array($cid, $cid, time(), time()));
        db_query("INSERT INTO content__page (cid, vid, field__body) VALUES (?, ?, ?)", array($cid, $cid, $text));

        $content = content_load($cid, TRUE);
        $this->assertSame($text, $content->field__body['value']);
        $this->assertIsString($content->field__body['display_value']);
        $this->assertNotEmpty(content_view_content($cid));

        db_query("DELETE FROM content WHERE cid = ?", array($cid));
        db_query("DELETE FROM content__page WHERE cid = ?", array($cid));
      }
    }
    finally {
      db_query("DELETE FROM content WHERE cid = ?", array($cid));
      db_query("DELETE FROM content__page WHERE cid = ?", array($cid));
      unset($GLOBALS['content_cache'][$cid]);
    }
  }

  /**
   * Ordinary filenames are not changed, and names which could be run or read by the web server are.
   */
  public function testSafeFilenames(): void {
    foreach (array('Report 2024.pdf', 'transcript.final.docx', "O'Brien (1).JPG", 'no_extension', 'résumé.pdf', 'notes.v2.txt', 'php notes.pdf') as $name) {
      $this->assertSame($name, content_get_safe_filename($name));
      $this->assertSame($name, content_get_safe_filename($name, TRUE));
    }

    $unsafe = array(
      'x.php' => 'x_php.txt',
      'x.PhP5' => 'x_PhP5.txt',
      'x.php.jpg' => 'x_php.jpg',
      'x.phtml' => 'x_phtml.txt',
      'x.php.' => 'x_php.txt',
      "x.php\x00.jpg" => 'x_php.jpg',
      'x.php:stream' => 'x_phpstream.txt',
      '.htaccess' => 'htaccess',
      '../../../index.pdf' => 'index.pdf',
      '..\\..\\index.pdf' => 'index.pdf',
      '../..' => 'file',
      '' => 'file',
    );
    foreach ($unsafe as $name => $expected) {
      $this->assertSame($expected, content_get_safe_filename($name), $name);
      $this->assertSame($expected, content_get_safe_filename($name, TRUE), $name);
    }

    // For public files, the types a browser opens as a page are decided by the allowed extensions setting.
    $this->assertSame('logo_svg.txt', content_get_safe_filename('logo.svg'));
    $this->assertSame('logo.svg', content_get_safe_filename('logo.svg', TRUE));
    $this->assertSame('site.css', content_get_safe_filename('site.css', TRUE));

    $this->assertSame('pdf', content_get_safe_file_extension('PDF'));
    $this->assertSame('txt', content_get_safe_file_extension('php7'));
    $this->assertSame('bin', content_get_safe_file_extension(''));
  }

  /**
   * An attachment is saved on the server under a safe name and keeps the name its sender gave it,
   * whichever way FlightPath was asked to name it.
   */
  public function testUploadedFilesAreSavedUnderSafeNames(): void {
    $originalPath = $GLOBALS['fp_system_settings']['file_system_path'];
    $root = sys_get_temp_dir() . '/fp_content_upload_' . substr(sha1(uniqid('', TRUE)), 0, 10);
    $uploads = $root . '/custom/files/content_uploads';
    mkdir($uploads . '/public_uploads', 0777, TRUE);
    $tmpName = str_replace('\\', '/', tempnam(sys_get_temp_dir(), 'fpt'));
    file_put_contents($tmpName, 'phpunit');
    $longName = str_repeat('a', 110) . '.php';
    $fids = array();

    try {
      $GLOBALS['fp_system_settings']['file_system_path'] = $root;

      foreach (array('../note.php', 'note.php.jpg', $longName, 'note.pdf') as $name) {
        foreach (array(TRUE, FALSE) as $overrideName) {
          foreach (array(CONTENT_ENCRYPTED_FILE, CONTENT_PUBLIC_FILE) as $attributes) {
            $file = array('name' => $name, 'type' => 'text/plain', 'tmp_name' => $tmpName);
            $fid = intval(content_add_new_uploaded_file($file, 0, $overrideName, $attributes));
            $this->assertGreaterThan(0, $fid);
            $fids[] = $fid;

            $row = db_fetch_array(db_query("SELECT * FROM content_files WHERE fid = ?", array($fid)));
            $this->assertSame($name, $row['original_filename']);
            $this->assertDoesNotMatchRegularExpression('/\.php|\.\.|[\/\\\\]/i', $row['filename']);

            $folder = ($attributes === CONTENT_PUBLIC_FILE) ? $uploads . '/public_uploads/' : $uploads . '/';
            $this->assertFileExists($folder . $row['filename']);
          }
        }
      }
    }
    finally {
      $GLOBALS['fp_system_settings']['file_system_path'] = $originalPath;
      foreach ($fids as $fid) {
        db_query('DELETE FROM content_files WHERE fid = ?', array($fid));
      }
      @unlink($tmpName);
      foreach (array($uploads . '/public_uploads', $uploads) as $dir) {
        foreach (array_diff(scandir($dir), array('.', '..', 'public_uploads')) as $filename) {
          @unlink($dir . '/' . $filename);
        }
      }
      foreach (array('/custom/files/content_uploads/public_uploads', '/custom/files/content_uploads', '/custom/files', '/custom', '') as $dir) {
        @rmdir($root . $dir);
      }
    }
  }

  /**
   * The list of a field's existing files comes back from the browser, so files which belong to other
   * content are left out of it.
   */
  public function testPreviousUploadsOnlyKeepFilesOfThisContent(): void {
    $fids = array();
    foreach (array('own' => 990102, 'other' => 990103, 'none' => 0) as $key => $cid) {
      db_query("INSERT INTO content_files (cid, original_filename, filename, mimetype, is_encrypted, posted, `attributes`) VALUES (?, 'a.pdf', 'a.pdf', 'application/pdf', 0, ?, ?)", array($cid, time(), CONTENT_ENCRYPTED_FILE));
      $fids[$key] = intval(db_insert_id());
    }

    try {
      $content = (object) array('cid' => 990102, 'field__attachment' => array('value' => ''));
      $submitted = $fids['own'] . ',' . $fids['other'] . ',' . $fids['none'] . ',2147480000,abc,,' . $fids['own'];
      $this->assertSame((string) $fids['own'], content_filter_previous_upload_fids($submitted, $content, 'attachment'));

      // A file which is already saved in this field is always kept.
      $content->field__attachment['value'] = $fids['own'] . ',' . $fids['none'];
      $this->assertSame($fids['own'] . ',' . $fids['none'], content_filter_previous_upload_fids($submitted, $content, 'attachment'));

      // The user deleted one of the files.
      $this->assertSame((string) $fids['none'], content_filter_previous_upload_fids($fids['none'], $content, 'attachment'));
      $this->assertSame('', content_filter_previous_upload_fids('', $content, 'attachment'));
    }
    finally {
      db_query('DELETE FROM content_files WHERE fid IN (?, ?, ?)', array_values($fids));
    }
  }

  /**
   * Removing content checks, when the form is submitted, that the user may edit that content.  The id
   * also stays on the server, instead of being sent to the browser.
   */
  public function testRemovingContentRechecksAccess(): void {
    global $user;
    $cid = 990104;

    try {
      db_query("INSERT INTO content (cid, vid, type, title, published, delete_flag, user_id, posted, updated) VALUES (?, ?, 'page', ?, 1, 0, 987663, ?, ?)",
               array($cid, $cid, 'Title <b>x</b>', time(), time()));
      db_query("INSERT INTO content__page (cid, vid, field__body) VALUES (?, ?, 'Hello')", array($cid, $cid));

      $form = content_unpublish_content_form($cid);
      $this->assertSame('value', $form['cid']['type']);
      $this->assertStringContainsString('Title &lt;b&gt;x&lt;/b&gt;', $form['mark_top']['value']);

      $form_state = array('values' => array('cid' => $cid));
      $user = (object) array('id' => 987664, 'cwid' => 'CONTENT-TEST', 'name' => 'phpunit', 'is_student' => FALSE, 'permissions' => array('edit_own_page_content'));
      content_unpublish_content_form_submit($form, $form_state);
      $this->assertSame(1, intval(content_load($cid, TRUE)->published));

      // The owner can still remove it.
      $user->id = 987663;
      content_unpublish_content_form_submit($form, $form_state);
      $this->assertSame(0, intval(content_load($cid, TRUE)->published));
    }
    finally {
      db_query("DELETE FROM content WHERE cid = ?", array($cid));
      db_query("DELETE FROM content__page WHERE cid = ?", array($cid));
      unset($GLOBALS['content_cache'][$cid]);
    }
  }

  /**
   * The link which deletes a public file has a token, which only works for that file.
   */
  public function testPublicFileDeleteLinkHasAToken(): void {
    db_query('INSERT INTO content_files (cid, original_filename, filename, mimetype, posted, attributes) VALUES (0, ?, ?, ?, ?, ?)',
             array('phpunit.txt', 'phpunit_public.txt', 'text/plain', time() + 1000, CONTENT_PUBLIC_FILE));
    $fid = intval(db_insert_id());

    try {
      $form = content_public_files_form();
      // Each confirmation link has what to do next as its last value, in base64.
      preg_match_all('/"base64","([^"]+)"/', $form['mark_files_table']['value'], $links);
      $actions = join("\n", array_map('base64_decode', $links[1]));

      $this->assertSame(1, preg_match('/del=' . $fid . '&token=([^"&]+)/', $actions, $matches));
      $this->assertTrue(fp_token_is_valid(urldecode($matches[1]), "admin-tools/content/files/delete/$fid"));
      $this->assertFalse(fp_token_is_valid(urldecode($matches[1]), 'admin-tools/content/files/delete/' . ($fid + 1)));
    }
    finally {
      db_query('DELETE FROM content_files WHERE fid = ?', array($fid));
    }
  }
}
