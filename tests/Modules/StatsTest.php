<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests that stats report forms escape values that come from the request.
 */
class StatsTest extends FlightPathTestCase {

  protected function setUp(): void {
    parent::setUp();
    if (!function_exists('stats_draw_date_range_form')) {
      require_once __DIR__ . '/../../modules/stats/stats.module';
    }
  }

  public function testDateRangeFormEscapesDates(): void {
    $html = stats_draw_date_range_form('stats/reports/flightpath-use-summary', "2026-01-01'><script>alert(1)</script>", "2026-02-01");
    $this->assertStringNotContainsString("<script>alert(1)</script>", $html);
    $this->assertStringContainsString("&#039;&gt;&lt;script&gt;", $html);
    $this->assertStringContainsString("value='2026-02-01'", $html);
  }

  /**
   * Confirms analytics routes keep their report callbacks and shared access
   * permission, preventing reports or CSV downloads from becoming public.
   */
  public function testMenuDefinesProtectedAnalyticsAndDownloadRoutes(): void {
    $items = stats_menu();

    $this->assertSame('stats_display_main', $items['stats']['page_callback']);
    $this->assertSame(array('can_access_stats'), $items['stats']['access_arguments']);
    $this->assertSame('stats_report_major_counts', $items['stats/reports/major-counts']['page_callback']);
    $this->assertSame('stats_report_flightpath_use_summary', $items['stats/reports/flightpath-use-summary']['page_callback']);
    $this->assertSame('stats_download_csv_from_batch', $items['stats/download-csv-from-batch/%']['page_callback']);
    $this->assertSame(array(2), $items['stats/download-csv-from-batch/%']['page_arguments']);
    $this->assertSame(MENU_TYPE_CALLBACK, $items['stats/download-csv-from-batch-file/%']['type']);
  }

  /**
   * Verifies reusable date fields preserve caller values and layout preference,
   * while Stats advertises the permission used to protect all reports.
   */
  public function testDateRangeElementsAndPermissionDefinition(): void {
    $elements = stats_get_date_range_form_elements(FALSE, '2030-01-01', '2030-01-31');
    $permissions = stats_perm();

    $this->assertSame('date', $elements['start_date']['type']);
    $this->assertSame('2030-01-01', $elements['start_date']['value']);
    $this->assertFalse($elements['start_date']['inline']);
    $this->assertSame('2030-01-31', $elements['end_date']['value']);
    $this->assertFalse($elements['end_date']['inline']);
    $this->assertSame('Access/view stats & analytics', $permissions['can_access_stats']['title']);
  }

  /**
   * Ensures course-use search reflects a requested course as plain text rather
   * than executable markup, protecting reports rendered from query parameters.
   */
  public function testCourseUseSummaryEscapesRequestedCourseValues(): void {
    $getWasArray = is_array($_GET);
    $originalGet = $getWasArray ? $_GET : NULL;
    try {
      $_GET = array(
        'subject_id' => "MATH'><script>alert(1)</script>",
        'course_num' => "1010'><img src=x onerror=alert(1)>",
      );

      $html = stats_report_course_use_summary();

      $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
      $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
      $this->assertStringContainsString('&lt;script&gt;', $html);
      $this->assertStringContainsString('&lt;img', $html);
    }
    finally {
      if ($getWasArray) {
        $_GET = $originalGet;
      }
      else {
        unset($_GET);
      }
    }
  }
  /**
   * Ensures analytics counts honor action, user-type, mobile, and distinct-user
   * filters so the use-summary reports do not conflate different audiences.
   */
  public function testLogCountAppliesActionAudienceMobileAndDistinctFilters(): void {
    $typeOne = 'stats_test_one_' . substr(sha1(uniqid('', TRUE)), 0, 12);
    $typeTwo = 'stats_test_two_' . substr(sha1(uniqid('', TRUE)), 0, 12);
    $timestamp = strtotime('2030-06-15 12:00:00');
    $logIds = array();
    try {
      foreach (array(
        array(901, $typeOne, 1, 0, 0),
        array(901, $typeOne, 1, 0, 1),
        array(902, $typeTwo, 1, 0, 1),
        array(903, $typeOne, 0, 1, 0),
      ) as $record) {
        db_query(
          'INSERT INTO watchdog (user_id, type, is_student, is_faculty, is_mobile, timestamp) VALUES (?, ?, ?, ?, ?, ?)',
          array($record[0], $record[1], $record[2], $record[3], $record[4], $timestamp)
        );
        $logIds[] = intval(db_insert_id());
      }

      $this->assertSame(2, stats_get_log_count($typeOne, NULL, FALSE, '2030-06-01', '2030-07-01', TRUE));
      $this->assertSame(1, stats_get_log_count($typeOne, NULL, TRUE, '2030-06-01', '2030-07-01', TRUE));
      $this->assertSame(2, stats_get_log_count('', array($typeOne, $typeTwo), FALSE, '2030-06-01', '2030-07-01', TRUE, TRUE));
      $this->assertSame(1, stats_get_log_count($typeOne, NULL, FALSE, '2030-06-01', '2030-07-01', FALSE));
    }
    finally {
      foreach ($logIds as $logId) {
        db_query('DELETE FROM watchdog WHERE wid = ?', array($logId));
      }
    }
  }

  /**
   * A batch's CSV export may be downloaded only in the session which started the batch (FP-36);
   * missing batches and bad ids are refused.
   */
  public function testBatchExportDownloadsOnlyForTheSessionWhichRanIt(): void {
    $batchId = batch_set(array('operation' => array('stats_test_operation', array())));
    try {
      $batch = stats_get_downloadable_batch($batchId);
      $this->assertIsArray($batch);
      $this->assertSame(intval($batchId), intval($batch['batch_id']));
      $this->assertIsArray(stats_get_downloadable_batch((string) $batchId));

      $this->assertSame(
        fp_get_files_path() . '/private/batch_' . intval($batchId) . '__' . intval($batch['created']) . '.csv.tmp',
        stats_get_batch_csv_filepath($batch)
      );

      // Another session's (or user's) batch is refused.
      db_query('UPDATE batch_queue SET token = ? WHERE batch_id = ?', array(md5('someone else'), $batchId));
      $this->assertFalse(stats_get_downloadable_batch($batchId));

      foreach (array(0, -1, '', 'abc', $batchId . 'x', array($batchId), 999999999) as $badId) {
        $this->assertFalse(stats_get_downloadable_batch($badId));
      }
    }
    finally {
      db_query('DELETE FROM batch_queue WHERE batch_id = ?', array($batchId));
    }
  }

  /**
   * The download filename from the URL is reduced to safe characters, with a default.
   */
  public function testRequestedCsvFilenameIsMadeSafe(): void {
    $_REQUEST['filename'] = "Report \"x\"\r\nSet-Cookie: a=b";
    $this->assertMatchesRegularExpression('/^[a-z0-9_]+$/', stats_get_requested_csv_filename());
    $_REQUEST['filename'] = array('x');
    $this->assertSame('export', stats_get_requested_csv_filename());
    unset($_REQUEST['filename']);
    $this->assertSame('export', stats_get_requested_csv_filename());
  }

  /**
   * Breadcrumbs from the address are never unserialized, and are safe to display.
   */
  public function testSelectSchoolBreadcrumbsAreMadeSafe(): void {
    $crumbs = array(
      array('text' => 'Reports <b>x</b>', 'path' => 'stats/reports'),
      array('text' => 'Elsewhere', 'path' => 'https://example.com'),
      array('path' => 'stats'),
      'text',
    );
    $this->assertSame(
      array(
        array('text' => 'Reports &lt;b&gt;x&lt;/b&gt;', 'path' => 'stats/reports'),
        array('text' => 'Elsewhere', 'path' => '<front>'),
      ),
      stats_get_crumbs_from_string(base64_encode(json_encode($crumbs)))
    );

    $this->assertSame(array(), stats_get_crumbs_from_string(base64_encode(serialize($crumbs))));
    $this->assertSame(array(), stats_get_crumbs_from_string('not base64'));
    $this->assertSame(array(), stats_get_crumbs_from_string(array('x')));
  }

  /**
   * The student course list needs access to that student, as well as to the reports.
   */
  public function testStudentCourseListNeedsAccessToTheStudent(): void {
    global $user;
    $_REQUEST = array('student_cwid' => '999999999');
    $this->assertStringContainsString('local courses', stats_report_student_course_list());

    $user->id = 990077;
    $user->cwid = 'PHPUNIT_NOBODY';
    $user->is_student = FALSE;
    $user->is_faculty = TRUE;
    $user->permissions = array('can_access_stats');
    $html = stats_report_student_course_list();
    $this->assertStringContainsString('do not have permission', $html);
    $this->assertStringNotContainsString('<table', $html);
    $this->assertStringNotContainsString(fp_get_student_name('999999999'), $html);

    // Whoever gives out this permission should know what it includes.
    $this->assertStringContainsString('Activity Audit', stats_perm()['can_access_stats']['description']);
  }
}
