<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests for Student Files routes, upload forms, and access permissions.
 */
class StudentFilesTest extends FlightPathTestCase {

  protected function setUp(): void {
    parent::setUp();

    if (!function_exists('student_files_menu')) {
      require_once __DIR__ . '/../../modules/student_files/student_files.module';
    }
  }

  /**
   * Confirms settings, upload, download, and delete routes use the correct
   * callbacks and record-level access callbacks for protected file actions.
   */
  public function testMenuDefinesProtectedFileManagementRoutes(): void {
    $items = student_files_menu();

    $this->assertSame('fp_render_form', $items['admin/config/student-files']['page_callback']);
    $this->assertSame(array('student_files_settings_form', 'system_settings'), $items['admin/config/student-files']['page_arguments']);
    $this->assertSame(array('administer_student_files'), $items['admin/config/student-files']['access_arguments']);
    // Files are uploaded through the form on the History tab, which has its own checks.
    $this->assertArrayNotHasKey('student-files/handle-upload/%', $items);
    $this->assertSame('student_files_user_may_download_student_file', $items['student-files/handle-download/%/%']['access_callback']);
    $this->assertSame('student_files_user_may_delete_student_file', $items['student-files/handle-delete/%/%']['access_callback']);
  }

  /**
   * Confirms deleting a file, which runs on a plain GET link, requires a
   * per-session token, while downloading a file does not.
   */
  public function testMenuRequiresTokenForFileDelete(): void {
    $items = student_files_menu();

    $this->assertTrue(!empty($items['student-files/handle-delete/%/%']['page_settings']['token_required']));
    $this->assertTrue(empty($items['student-files/handle-download/%/%']['page_settings']['token_required']));
  }

  /**
   * Ensures the bulk-upload form accepts multiple files and defaults to the
   * filename-based, faculty-visible workflow used by staff upload tools.
   */
  public function testBulkUploadFormDefinesExpectedDefaults(): void {
    $form = student_files_upload_any_student_files_form();

    $this->assertSame('multipart/form-data', $form['#attributes']['enctype']);
    $this->assertSame('radios', $form['student_method']['type']);
    $this->assertSame('filename', $form['student_method']['value']);
    $this->assertTrue($form['student_method']['required']);
    $this->assertSame('textfield', $form['manual_cwid']['type']);
    $this->assertSame('faculty', $form['access_type']['value']);
    $this->assertSame('file', $form['student_files']['type']);
    $this->assertTrue($form['student_files']['multiple']);
  }

  /**
   * Confirms the smaller History-tab upload form preserves the student ID and
   * defaults new files to faculty visibility before submission.
   */
  public function testLittleUploadFormKeepsStudentContext(): void {
    $form = student_files_little_upload_form('991234567');

    $this->assertSame('multipart/form-data', $form['#attributes']['enctype']);
    $this->assertSame('991234567', $form['student_cwid']['value']);
    $this->assertSame('991234567', $form['current_student_cwid']['value']);
    $this->assertSame('faculty', $form['access_type']['value']);
    $this->assertSame('Upload', $form['submit_btn']['value']);
  }

  /**
   * Verifies permissions distinguish administrative configuration, uploading,
   * deletion, and advising-file download access.
   */
  public function testPermissionDefinesFileAccessCapabilities(): void {
    $permissions = student_files_perm();

    $this->assertArrayHasKey('administer_student_files', $permissions);
    $this->assertArrayHasKey('upload_any_student_files', $permissions);
    $this->assertArrayHasKey('delete_own_student_files', $permissions);
    $this->assertArrayHasKey('delete_any_student_files', $permissions);
    $this->assertArrayHasKey('download_advising_student_files', $permissions);
    $this->assertSame('Upload student files', $permissions['upload_student_files']['title']);
  }

  /**
   * Ensures file download authorization permits administrators and students
   * viewing their own non-faculty file, but protects faculty-only material.
   */
  public function testDownloadAccessDistinguishesAdminStudentAndFacultyFiles(): void {
    global $user;
    $studentCwid = 'STUDENT_FILE_ACCESS_' . random_int(100000, 999999);
    $originalUser = $user;
    $fileIds = array();
    try {
      foreach (array('student', 'faculty') as $accessType) {
        db_query(
          'INSERT INTO student_files (student_cwid, original_filename, filename, access_type, uploaded_by_cwid, posted) VALUES (?, ?, ?, ?, ?, ?)',
          array($studentCwid, $accessType . '.pdf', $accessType . '.pdf', $accessType, 'UPLOADER', time())
        );
        $fileIds[$accessType] = intval(db_insert_id());
      }

      $user = (object) array('uid' => 1, 'cwid' => 'ADMIN', 'is_student' => FALSE, 'permissions' => array());
      $this->assertTrue(student_files_user_may_download_student_file($studentCwid, $fileIds['faculty']));

      $user = (object) array('uid' => 62, 'cwid' => $studentCwid, 'is_student' => TRUE, 'permissions' => array());
      $this->assertTrue(student_files_user_may_download_student_file($studentCwid, $fileIds['student']));
      $this->assertFalse(student_files_user_may_download_student_file($studentCwid, $fileIds['faculty']));

      $user = (object) array('uid' => 63, 'cwid' => 'OTHER_STUDENT', 'is_student' => TRUE, 'permissions' => array());
      $this->assertFalse(student_files_user_may_download_student_file($studentCwid, $fileIds['student']));
    }
    finally {
      foreach ($fileIds as $fileId) {
        db_query('DELETE FROM student_files WHERE fid = ?', array($fileId));
      }
      $user = $originalUser;
    }
  }

  /**
   * Verifies deletion allows administrators, broad file managers, and the
   * original uploader with the own-file permission, while denying others.
   */
  public function testDeleteAccessHonorsAdministrativeAndUploaderPermissions(): void {
    global $user;
    $studentCwid = 'STUDENT_FILE_DELETE_' . random_int(100000, 999999);
    $originalUser = $user;
    db_query(
      'INSERT INTO student_files (student_cwid, original_filename, filename, access_type, uploaded_by_cwid, posted) VALUES (?, ?, ?, ?, ?, ?)',
      array($studentCwid, 'delete.pdf', 'delete.pdf', 'faculty', 'ORIGINAL_UPLOADER', time())
    );
    $fileId = intval(db_insert_id());
    try {
      $user = (object) array('uid' => 1, 'cwid' => 'ADMIN', 'permissions' => array());
      $this->assertTrue(student_files_user_may_delete_student_file($studentCwid, $fileId));

      $user = (object) array('uid' => 62, 'cwid' => 'MANAGER', 'permissions' => array('delete_any_student_files'));
      $this->assertTrue(student_files_user_may_delete_student_file($studentCwid, $fileId));

      $user = (object) array('uid' => 63, 'cwid' => 'ORIGINAL_UPLOADER', 'permissions' => array('delete_own_student_files'));
      $this->assertTrue(student_files_user_may_delete_student_file($studentCwid, $fileId));

      $user = (object) array('uid' => 64, 'cwid' => 'OTHER_UPLOADER', 'permissions' => array('delete_own_student_files'));
      $this->assertFalse(student_files_user_may_delete_student_file($studentCwid, $fileId));
    }
    finally {
      db_query('DELETE FROM student_files WHERE fid = ?', array($fileId));
      $user = $originalUser;
    }
  }

  /**
   * Confirms settings validation normalizes harmless path separators but rejects
   * a filename pattern that could escape its configured storage directory.
   */
  public function testSettingsValidationNormalizesPathsAndRejectsFilenameDirectories(): void {
    $errorsExisted = array_key_exists('fp_form_errors', $_SESSION);
    $originalErrors = $_SESSION['fp_form_errors'] ?? NULL;
    $messagesExisted = array_key_exists('fp_messages', $_SESSION);
    $originalMessages = $_SESSION['fp_messages'] ?? NULL;
    try {
      $_SESSION['fp_form_errors'] = array();
      $_SESSION['fp_messages'] = array();
      $validState = array('values' => array(
        'student_files_path' => rtrim(sys_get_temp_dir(), '/\\') . '/',
        'student_files_sub_dir_pattern' => '/%year/%student_cwid/',
        'student_files_filename_pattern' => '%student_cwid.%ext',
      ));
      student_files_settings_form_validate(array(), $validState);

      $this->assertFalse(form_has_errors());
      $this->assertSame(rtrim(sys_get_temp_dir(), '/\\'), $validState['values']['student_files_path']);
      $this->assertSame('%year/%student_cwid', $validState['values']['student_files_sub_dir_pattern']);

      $_SESSION['fp_form_errors'] = array();
      $invalidState = array('values' => array(
        'student_files_path' => sys_get_temp_dir(),
        'student_files_sub_dir_pattern' => '',
        'student_files_filename_pattern' => 'nested/%student_cwid.%ext',
      ));
      student_files_settings_form_validate(array(), $invalidState);

      $this->assertTrue(form_has_errors());
      $this->assertSame('student_files_filename_pattern', $_SESSION['fp_form_errors'][0]['name']);
    }
    finally {
      if ($errorsExisted) $_SESSION['fp_form_errors'] = $originalErrors; else unset($_SESSION['fp_form_errors']);
      if ($messagesExisted) $_SESSION['fp_messages'] = $originalMessages; else unset($_SESSION['fp_messages']);
    }
  }

  /**
   * A file is listed under the name it was uploaded with, so the name must be escaped.
   */
  public function testFileListEscapesOriginalFilename(): void {
    $studentCwid = 'STUDENT_FILE_NAME_' . random_int(100000, 999999);
    db_query(
      'INSERT INTO student_files (student_cwid, original_filename, filename, access_type, uploaded_by_cwid, posted) VALUES (?, ?, ?, ?, ?, ?)',
      array($studentCwid, "a<img src=x onerror=alert(1)>'.pdf", 'a.pdf', 'student', 'UPLOADER', time())
    );
    $fileId = intval(db_insert_id());

    try {
      global $user;
      $user->permissions = array();
      $render = array('#student_cwid' => $studentCwid);
      student_files_content_alter($render, 'advise_history_right_column');
      $html = $render['student_files']['value'];

      $this->assertStringContainsString('a&lt;img src=x onerror=alert(1)&gt;', $html);
      $this->assertStringNotContainsString('<img src=x', $html);
    }
    finally {
      db_query('DELETE FROM student_files WHERE fid = ?', array($fileId));
    }
  }

  /**
   * An uploaded file is always saved within the student files folder.  The CWID becomes part of a folder name, so it
   * must not be able to choose a different folder.
   */
  public function testUploadStaysWithinTheStudentFilesFolder(): void {
    $root = str_replace('\\', '/', sys_get_temp_dir()) . '/fp_student_files_' . bin2hex(random_bytes(5));
    mkdir($root . '/files', 0777, TRUE);
    $tmp = $root . '/upload.tmp';
    $names = array('student_files_path' => $root . '/files', 'student_files_encryption' => 'no', 'student_files_sub_dir_pattern' => '%student_cwid', 'student_files_filename_pattern' => '%original_filename');
    $saved = array();
    foreach ($names as $name => $value) {
      $saved[$name] = $GLOBALS['fp_system_settings'][$name] ?? NULL;
      $GLOBALS['fp_system_settings'][$name] = $value;
    }
    $upload = array('name' => '../../a.txt', 'type' => 'text/plain', 'tmp_name' => $tmp, 'access_type' => 'faculty');
    // Each CWID, and the folder which its file should be saved in.
    $folders = array('PHPUNIT991' => 'PHPUNIT991', 'PHPUNIT-12_b.3' => 'PHPUNIT-12_b.3', '../PHPUNIT_outside' => 'PHPUNIT_outside', '../../PHPUNIT_public' => 'PHPUNIT_public');

    try {
      foreach ($folders as $studentCwid => $folder) {
        file_put_contents($tmp, 'test');
        student_files_handle_upload($studentCwid, FALSE, $upload);
        $this->assertFileExists($root . '/files/' . $folder . '/.._.._a.txt');
      }
      $this->assertFileDoesNotExist($root . '/a.txt');
      $this->assertEqualsCanonicalizing(array('files', 'upload.tmp'), array_values(array_diff(scandir($root), array('.', '..'))));

      // When nothing safe is left of the CWID, the file is not saved at all.
      $before = scandir($root . '/files');
      foreach (array('..', '../..', '....//', '.', '', NULL, array('1')) as $studentCwid) {
        file_put_contents($tmp, 'test');
        $_SESSION['fp_messages'] = array();
        student_files_handle_upload($studentCwid, FALSE, $upload);
        $this->assertStringContainsString('student could not be found', json_encode($_SESSION['fp_messages']));
      }
      $this->assertSame($before, scandir($root . '/files'));
    }
    finally {
      foreach ($saved as $name => $value) {
        $GLOBALS['fp_system_settings'][$name] = $value;
      }
      $_SESSION['fp_messages'] = array();
      foreach ($folders as $studentCwid => $folder) {
        db_query('DELETE FROM student_files WHERE student_cwid = ?', array($studentCwid));
      }
      $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
      foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
      }
      rmdir($root);
    }
  }

  /**
   * Uploading needs the permission, as well as access to that particular student.
   */
  public function testUploadNeedsAccessToTheStudent(): void {
    global $user;
    $user->uid = 990077;
    $user->cwid = 'PHPUNIT_NOBODY';
    $user->is_student = FALSE;
    $user->is_faculty = TRUE;

    $saved_files = $_FILES;
    $saved_post = $_POST;
    // No file was selected.  So, someone who is allowed to upload gets a message about that instead.
    $_FILES['student_file_upload_file'] = array('name' => array(''), 'type' => array(''), 'tmp_name' => array(''), 'error' => array(4), 'size' => array(0));
    $form_state = array('values' => array('student_cwid' => '999999999', 'access_type' => 'public'));
    $before = intval(db_result(db_query('SELECT COUNT(*) FROM student_files')));

    try {
      foreach (array(array(), array('upload_student_files'), array('view_any_advising_session')) as $permissions) {
        $user->permissions = array_merge(array('access_logged_in_content'), $permissions);
        $_SESSION['fp_messages'] = array();
        student_files_little_upload_form_submit(array(), $form_state);
        $this->assertStringContainsString('do not have permission', json_encode($_SESSION['fp_messages']), join(',', $permissions));
      }

      $user->permissions = array('access_logged_in_content', 'upload_student_files', 'view_any_advising_session');
      $_SESSION['fp_messages'] = array();
      student_files_little_upload_form_submit(array(), $form_state);
      $this->assertStringContainsString('No file was selected', json_encode($_SESSION['fp_messages']));

      $this->assertSame($before, intval(db_result(db_query('SELECT COUNT(*) FROM student_files'))));
    }
    finally {
      $_FILES = $saved_files;
      $_POST = $saved_post;
      $_SESSION['fp_messages'] = array();
    }

    $form = student_files_little_upload_form('999999999');
    $this->assertSame('value', $form['student_cwid']['type']);
  }

  /**
   * The "Upload Student Files" page only accepts the CWID of a student who exists, whether it was typed in or comes from
   * the filename.  Otherwise, the file would be saved for nobody.
   */
  public function testBulkUploadRejectsCwidWhichIsNotAStudent(): void {
    $saved_files = $_FILES;
    // Each has the method, the typed CWID, the filename, and whether it should be accepted.
    $cases = array(
      array('manual', '999999999', 'transcript.pdf', TRUE),
      array('manual', ' 999999999 ', 'transcript.pdf', TRUE),
      array('manual', 'PHPUNIT_NOBODY', 'transcript.pdf', FALSE),
      array('manual', '', 'transcript.pdf', FALSE),
      // This is a faculty member, not a student.
      array('manual', '9999998', 'transcript.pdf', FALSE),
      array('filename', '', '999999999_transcript.pdf', TRUE),
      array('filename', '', 'PHPUNIT-NOBODY_transcript.pdf', FALSE),
      array('filename', '', 'transcript<b>.pdf', FALSE),
      array('filename', '', '9999998_transcript.pdf', FALSE),
    );

    try {
      foreach ($cases as $case) {
        list($method, $manual_cwid, $filename, $bool_accepted) = $case;
        $_FILES['student_files'] = array('name' => array($filename), 'type' => array('application/pdf'), 'tmp_name' => array('x'), 'error' => array(0), 'size' => array(1));
        $_SESSION['fp_form_errors'] = $_SESSION['fp_messages'] = array();
        $form_state = array('values' => array('student_method' => $method, 'manual_cwid' => $manual_cwid, 'access_type' => 'faculty'));

        student_files_upload_any_student_files_form_validate(array(), $form_state);

        $this->assertCount($bool_accepted ? 0 : 1, $_SESSION['fp_form_errors'], "$method: '$manual_cwid', $filename");
        // The filename comes from the user, so it must not be able to add HTML to the message.
        $this->assertStringNotContainsString('<b>.pdf', json_encode($_SESSION['fp_messages']));
        if ($bool_accepted && $method == 'filename') {
          $this->assertSame('999999999', $form_state['student_files'][0]['cwid']);
          $this->assertSame('transcript.pdf', $form_state['student_files'][0]['name']);
        }
      }
    }
    finally {
      $_FILES = $saved_files;
      $_SESSION['fp_form_errors'] = $_SESSION['fp_messages'] = array();
    }
  }
}
