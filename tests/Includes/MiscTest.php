<?php

/**
 * Counts how many times it is created by unserialize().  See testIsSerializedStringNeverCreatesObjects().
 */
class MiscTestWakeupProbe
{
  public static $count = 0;

  /**
   * PHP calls this when an object is unserialized.
   */
  public function __wakeup()
  {
    self::$count++;
  }
}


class MiscTest extends FlightPathTestCase
{
  public function testFriendlyTimezone()
  {
    $this->assertSame("Central Time - US & Canada", friendly_timezone("America/Chicago"));
    $this->assertSame("Pacific Time - US & Canada", friendly_timezone("America/Los_Angeles"));
    $this->assertSame("Eastern Time - US & Canada", friendly_timezone("America/New_York"));
    $this->assertSame("America/Nowhere", friendly_timezone("America/Nowhere"));
  }

  public function testUtf8EncodeAndDecode()
  {
    // These functions intentionally replicate the old PHP utf8_encode()/decode()
    // behavior, which is ISO-8859-1 <-> UTF-8 rather than general UTF-8 conversion.
    $latin1 = "\xE9";
    $utf8 = "\xC3\xA9";

    $this->assertSame($utf8, fp_utf8_encode($latin1));
    $this->assertSame($latin1, fp_utf8_decode($utf8));
    $this->assertSame("Hello", fp_utf8_encode("Hello"));
    $this->assertSame("Hello", fp_utf8_decode("Hello"));
  }

  public function testStringCompatibilityFunctions()
  {
    $this->assertTrue(str_starts_with("FlightPath", "Flight"));
    $this->assertFalse(str_starts_with("FlightPath", "Path"));
    $this->assertTrue(str_ends_with("FlightPath", "Path"));
    $this->assertFalse(str_ends_with("FlightPath", "Flight"));
    $this->assertTrue(str_contains("FlightPath Academics", "Path"));
    $this->assertFalse(str_contains("FlightPath Academics", "CRM"));
  }


  public function testConvertTimeFromUtcToLocalTimezone()
  {
    $timestamp = time();

    $expected = (new DateTime("@{$timestamp}"))->setTimezone(new DateTimeZone("America/Chicago"))->format("Y-m-d H:i:s");

    $actual = convert_time($timestamp, "UTC", "America/Chicago", "Y-m-d H:i:s");

    $this->assertSame($expected, $actual);
  }


  public function testConvertTimeWithSameTimezoneDoesNotChangeTimestamp()
  {
    $date = new DateTime("2026-01-15 12:00:00", new DateTimeZone("UTC"));
    $timestamp = $date->getTimestamp();

    $actual = convert_time($timestamp, "UTC", "UTC", "Y-m-d H:i:s");

    $this->assertSame("2026-01-15 12:00:00", $actual);
  }


  public function testIsSerializedString()
  {
    $this->assertTrue(is_serialized_string("b:0;"));
    $this->assertTrue(is_serialized_string(serialize("hello")));
    $this->assertTrue(is_serialized_string(serialize(["one", "two"])));
    $this->assertFalse(is_serialized_string("hello"));
    $this->assertFalse(is_serialized_string(""));
  }

  public function testConvertTimeWithoutFormatting()
  {
    $timestamp = 1609459200;

    $this->assertSame($timestamp, convert_time($timestamp, "UTC", "UTC"));
  }

  public function testConvertTimeWithFormatting()
  {
    $timestamp = 1609459200;

    $this->assertSame("2021-01-01", convert_time($timestamp, "UTC", "UTC", "Y-m-d"));
  }

  public function testConvertTimeReturnsFalseForEmptyTime()
  {
    $this->assertFalse(convert_time(0, "UTC", "UTC"));
  }

  public function testGetRandomString()
  {
    $result = fp_get_random_string(20);

    $this->assertSame(20, strlen($result));
    $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]+$/', $result);
  }

  public function testGetRandomStringCanGenerateOnlyNumericCharacters()
  {
    $result = fp_get_random_string(20, false, true, false);

    $this->assertSame(20, strlen($result));
    $this->assertMatchesRegularExpression('/^[0-9]+$/', $result);
  }

  public function testGetRandomStringCanGenerateOnlyAlphabeticCharacters()
  {
    $result = fp_get_random_string(20, true, false, false);

    $this->assertSame(20, strlen($result));
    $this->assertMatchesRegularExpression('/^[a-zA-Z]+$/', $result);
  }

  public function testNoHtmlXss()
  {
    $this->assertSame("&lt;script&gt;alert(&#039;x&#039;);&lt;/script&gt;", fp_no_html_xss("<script>alert('x');</script>"));
  }

  public function testFilterPlainRemovesHtml()
  {
    $this->assertSame("Hello world", filter_plain("<strong>Hello</strong> world"));
    $this->assertSame("Hello world", filter_plain("  <strong>Hello</strong> world  "));
  }

  public function testFilterMarkupPlainRemovesHtml()
  {
    $this->assertSame("Hello world", filter_markup("<strong>Hello</strong> world", "plain"));
  }

  public function testFilterMarkupBasicAllowsSafeTags()
  {
    $result = filter_markup("<strong>Hello</strong> <em>world</em>", "basic");

    $this->assertStringContainsString("<strong>Hello</strong>", $result);
    $this->assertStringContainsString("<em>world</em>", $result);
  }

  public function testFilterMarkupBasicRemovesDisallowedTags()
  {
    $result = filter_markup("<script>alert('x')</script><strong>Hello</strong>", "basic");

    $this->assertStringNotContainsString("<script>", $result);
    $this->assertStringNotContainsString("</script>", $result);
    $this->assertStringContainsString("<strong>Hello</strong>", $result);
  }

  public function testFilterXssRemovesDangerousProtocol()
  {
    $result = filter_xss('<a href="javascript:alert(1)">Click</a>', ["a"]);

    $this->assertStringNotContainsString("javascript:", strtolower($result));
    $this->assertStringContainsString("<a", $result);
  }

  public function testFilterXssRemovesEventHandlerAndStyleAttributes()
  {
    $result = filter_xss('<div onclick="alert(1)" style="color:red" class="safe">Hello</div>', ["div"]);

    $this->assertStringNotContainsString("onclick", strtolower($result));
    $this->assertStringNotContainsString("style=", strtolower($result));
    $this->assertStringContainsString('class="safe"', $result);
  }

  public function testStripDangerousProtocols()
  {
    $this->assertSame("http://example.com", fp_strip_dangerous_protocols("http://example.com"));
    $this->assertSame("example.com", fp_strip_dangerous_protocols("javascript:example.com"));
    $this->assertSame("example.com", fp_strip_dangerous_protocols("JAVASCRIPT:example.com"));
    $this->assertSame("/some/path", fp_strip_dangerous_protocols("/some/path"));
  }

  public function testValidateUtf8()
  {
    $this->assertTrue(fp_validate_utf8(""));
    $this->assertTrue(fp_validate_utf8("Hello"));
    $this->assertTrue(fp_validate_utf8("Café"));
    $this->assertFalse(fp_validate_utf8("\xFF\xFE"));
  }

  public function testGetMachineReadable()
  {
    $this->assertSame("Computer_Science", fp_get_machine_readable("Computer Science"));
    $this->assertSame("Computer_Science", fp_get_machine_readable("Computer & Science"));
    $this->assertSame("COSC_1010", fp_get_machine_readable("COSC 1010"));
    $this->assertSame("", fp_get_machine_readable(""));
  }

  public function testSpaceCsv()
  {
    $this->assertSame("one, two, three", fp_space_csv("one,two,three"));
    $this->assertSame("one, two, three", fp_space_csv(" one,  two,   three "));
  }

  public function testCsvToArray()
  {
    $this->assertSame(["one", "two", "three"], csv_to_array("one, two ,three"));
  }

  public function testCsvToFormApiArray()
  {
    $result = csv_to_form_api_array("Computer Science, Mathematics, English");

    $this->assertSame("Computer Science", $result["computer_science"]);
    $this->assertSame("Mathematics", $result["mathematics"]);
    $this->assertSame("English", $result["english"]);
  }

  public function testCsvMultilineToFormApiArray()
  {
    $result = csv_multiline_to_form_api_array("foo ~ Foo Value\nbar ~ Bar Value");

    $this->assertSame(["foo" => "Foo Value", "bar" => "Bar Value"], $result);
  }

  public function testCsvMultilineToArrayKeepsFirstRowByDefault()
  {
    $csv = "subject,course,hours\nCOSC,1010,3\nMATH,1010,4";

    $result = csv_multiline_to_array($csv);

    $this->assertSame("subject", $result[0]["subject"]);
    $this->assertSame("course", $result[0]["course"]);
    $this->assertSame("hours", $result[0]["hours"]);
    $this->assertSame("COSC", $result[1]["subject"]);
    $this->assertSame("1010", $result[1]["course"]);
    $this->assertSame("3", $result[1]["hours"]);
  }

  public function testCsvMultilineToArrayCanRemoveFirstRow()
  {
    $csv = "subject,course,hours\nCOSC,1010,3\nMATH,1010,4";

    $result = csv_multiline_to_array($csv, FALSE);

    $this->assertCount(2, $result);
    $this->assertSame("COSC", $result[0]["subject"]);
    $this->assertSame("MATH", $result[1]["subject"]);
  }


  public function testJoinAndExplodeAssocRoundTrip()
  {
    $original = [
      "pet" => "dog",
      "name" => "Rex",
      "age" => 7,
    ];

    $encoded = fp_join_assoc($original);
    $result = fp_explode_assoc($encoded);

    $this->assertSame($original, $result);
  }

  public function testGetShorterCatalogYearRange()
  {
    $this->assertSame("08-09", get_shorter_catalog_year_range("2008-2009"));
    $this->assertSame("2008-09", get_shorter_catalog_year_range("2008-2009", false, true));
    $this->assertSame("08-2009", get_shorter_catalog_year_range("2008-2009", true, false));
    $this->assertSame("2008-2009", get_shorter_catalog_year_range("2008-2009", false, false));
  }

  public function testReduceWhitespace()
  {
    $this->assertSame("one two three", fp_reduce_whitespace("one  two   three"));
    $this->assertSame("one\ntwo", fp_reduce_whitespace("one\n two"));
  }

  public function testNumberPad()
  {
    $this->assertSame("001", fp_number_pad(1, 3));
    $this->assertSame("020", fp_number_pad(20, 3));
    $this->assertSame("1234", fp_number_pad(1234, 3));
  }

  public function testTruncateDecimals()
  {
    $this->assertSame("1.99", fp_truncate_decimals(1.99999, 2));
    $this->assertSame("1.20", fp_truncate_decimals(1.2, 2));
    $this->assertSame("10.000", fp_truncate_decimals(10, 3));
  }

  public function testQueryStringEncode()
  {
    $query = [
      "name" => "John Doe",
      "major" => "Computer Science",
    ];

    $this->assertSame("name=John%20Doe&major=Computer%20Science", fp_query_string_encode($query));
  }

  public function testQueryStringEncodeHandlesNestedArrays()
  {
    $query = [
      "student" => [
        "name" => "John Doe",
        "id" => 123,
      ],
    ];

    $result = fp_query_string_encode($query);

    $this->assertSame("student[name]=John%20Doe&student[id]=123", $result);
  }

  public function testFpTrim()
  {
    $this->assertSame("hello", fp_trim("  hello  "));
    $this->assertSame("123", fp_trim(123));
    $this->assertSame("12.5", fp_trim(12.5));
    $this->assertSame("", fp_trim(null));
    $this->assertSame("", fp_trim(false));
  }

  public function testUserIsStudent()
  {
    $student = new stdClass();
    $student->is_student = 1;

    $faculty = new stdClass();
    $faculty->is_student = 0;

    $this->assertTrue(fp_user_is_student($student));
    $this->assertFalse(fp_user_is_student($faculty));
  }

  public function testUserHasRole()
  {
    $account = new stdClass();
    $account->id = 661;
    $account->roles = ["advisor", "faculty"];

    $this->assertTrue(user_has_role("advisor", $account));
    $this->assertFalse(user_has_role("student", $account));

    $admin = new stdClass();
    $admin->id = 1;
    $admin->roles = [];

    $this->assertTrue(user_has_role("anything", $admin));
  }

  public function testUserHasPermission()
  {
    $account = new stdClass();
    $account->id = 661;
    $account->permissions = ["view_students", "edit_advising"];

    $this->assertTrue(user_has_permission("view_students", $account));
    $this->assertFalse(user_has_permission("delete_everything", $account));

    $admin = new stdClass();
    $admin->id = 1;

    $this->assertTrue(user_has_permission("anything", $admin));
  }

  public function testSetPageTabs()
  {
    $tabs = [
      ["title" => "Students", "path" => "student-search"],
      ["title" => "Reports", "path" => "reports"],
    ];

    fp_set_page_tabs($tabs);

    $this->assertSame($tabs, $GLOBALS["fp_set_page_tabs"]);
  }

  public function testSetPageSubTabs()
  {
    $tabs = [
      ["title" => "Overview", "path" => "overview"],
    ];

    fp_set_page_sub_tabs($tabs);

    $this->assertSame($tabs, $GLOBALS["fp_set_page_sub_tabs"]);
  }

  public function testSetBreadcrumbs()
  {
    $breadcrumbs = [
      ["text" => "Students", "path" => "student-search"],
      ["text" => "Profile", "path" => "student-profile"],
    ];

    fp_set_breadcrumbs($breadcrumbs);

    $this->assertSame($breadcrumbs, $GLOBALS["fp_breadcrumbs"]);
  }

  public function testAddBodyClassSanitizesDangerousCharacters()
  {
    unset($GLOBALS["fp_add_body_classes"]);

    fp_add_body_class("student-profile<script>bad</script>");

    $this->assertStringContainsString("student-profilescriptbadscript", $GLOBALS["fp_add_body_classes"]);
  }

  public function testAddCssDoesNotDuplicateFiles()
  {
    $GLOBALS["fp_extra_css"] = [];

    fp_add_css("/css/test.css");
    fp_add_css("/css/test.css");
    fp_add_css("/css/other.css");

    $this->assertSame(["/css/test.css", "/css/other.css"], $GLOBALS["fp_extra_css"]);
  }

  public function testAddJsDoesNotDuplicateFiles()
  {
    $GLOBALS["fp_extra_js"] = [];

    fp_add_js("/js/test.js");
    fp_add_js("/js/test.js");
    fp_add_js("/js/other.js");

    $this->assertSame(["/js/test.js", "/js/other.js"], $GLOBALS["fp_extra_js"]);
  }

  public function testAddJsSettings()
  {
    unset($GLOBALS["fp_extra_js_settings"]);

    fp_add_js(["my_color" => "red", "my_path" => "/test"], "setting");

    $this->assertSame(["my_color" => "red", "my_path" => "/test"], $GLOBALS["fp_extra_js_settings"]);
  }


  public function testBasePath()
  {
    $original = $GLOBALS["fp_system_settings"]["base_path"];

    try {
      $GLOBALS["fp_system_settings"]["base_path"] = "/test/path/";
      $this->assertSame("/test/path/", base_path());

      $GLOBALS["fp_system_settings"]["base_path"] = "";
      $this->assertSame(".", base_path());

      $GLOBALS["fp_system_settings"]["base_path"] = "/";
      $this->assertSame("", base_path());
    }
    finally {
      $GLOBALS["fp_system_settings"]["base_path"] = $original;
    }
  }


  public function testModuleEnabled()
  {
    $GLOBALS["fp_system_settings"]["modules"]["test_module"] = ["enabled" => "1"];

    $this->assertTrue(module_enabled("test_module"));
    $this->assertFalse(module_enabled("module_that_does_not_exist"));

    unset($GLOBALS["fp_system_settings"]["modules"]["test_module"]);
  }

  public function testAlertMessagesDoNotRepeatWhenRequested()
  {
    $_SESSION["fp_messages"] = [];

    fp_add_message("Test message", "status", true);
    fp_add_message("Test message", "status", true);

    $this->assertCount(1, $_SESSION["fp_messages"]);
    $this->assertSame("Test message", $_SESSION["fp_messages"][0]["msg"]);
    $this->assertSame("status", $_SESSION["fp_messages"][0]["type"]);
  }

  public function testAlertMessagesCanRepeatByDefault()
  {
    $_SESSION["fp_messages"] = [];

    fp_add_message("Test message", "status");
    fp_add_message("Test message", "status");

    $this->assertCount(2, $_SESSION["fp_messages"]);
  }


  public function testUserIsStudentUsesGlobalUserWhenAccountIsOmitted()
  {
    global $user;

    $original_user = $user;

    try {
      $user = new stdClass();
      $user->is_student = 1;

      $this->assertTrue(fp_user_is_student());

      $user->is_student = 0;

      $this->assertFalse(fp_user_is_student());
    }
    finally {
      $user = $original_user;
    }
  }


  public function testGetTermsByYearRange()
  {
    $result = fp_get_terms_by_year_range(2020, 2020);

    $this->assertIsArray($result);
    $this->assertArrayHasKey(2020, $result);
    $this->assertNotEmpty($result[2020]);

    foreach ($result[2020] as $term_id => $description) {
      $this->assertIsString((string) $term_id);
      $this->assertStringStartsWith("[2020", $description);
    }
  }


  public function testGetTermsByYearRangeCanOmitTermIdFromDescription()
  {
    $with_ids = fp_get_terms_by_year_range(2020, 2020, 0, TRUE);
    $without_ids = fp_get_terms_by_year_range(2020, 2020, 0, FALSE);

    $this->assertNotEmpty($with_ids[2020]);
    $this->assertNotEmpty($without_ids[2020]);

    foreach ($without_ids[2020] as $term_id => $description) {
      $this->assertStringStartsNotWith("[", $description);
    }
  }



  public function testGetDepartments()
  {
    unset($GLOBALS["fp_cache_departments"]);

    variable_set_for_school("departments", "COSC~Computer Science\nMATH~Mathematics", 0);

    try {
      $result = fp_get_departments(0);

      $this->assertSame("Computer Science", $result["COSC"]);
      $this->assertSame("Mathematics", $result["MATH"]);
    }
    finally {
      variable_delete_for_school("departments", 0);
      unset($GLOBALS["fp_cache_departments"]);
    }
  }

  public function testGetDepartmentsCachesResult()
  {
    unset($GLOBALS["fp_cache_departments"]);

    variable_set_for_school("departments", "COSC~Computer Science", 0);

    try {
      $first = fp_get_departments(0);

      variable_set_for_school("departments", "COSC~Changed Name", 0);

      $second = fp_get_departments(0);

      $this->assertSame("Computer Science", $first["COSC"]);
      $this->assertSame("Computer Science", $second["COSC"]);
    }
    finally {
      variable_delete_for_school("departments", 0);
      unset($GLOBALS["fp_cache_departments"]);
    }
  }

  public function testTranslateNumericGrade()
  {
    unset($GLOBALS["fp_translate_numeric_grade"]);

    variable_set_for_school("numeric_to_letter_grades", "0~59.99~F\n60~69.99~D\n70~79.99~C\n80~89.99~B\n90~100~A", 0);

    try {
      $this->assertSame("A", fp_translate_numeric_grade("95", 0));
      $this->assertSame("B", fp_translate_numeric_grade("85", 0));
      $this->assertSame("C", fp_translate_numeric_grade("75", 0));
      $this->assertSame("D", fp_translate_numeric_grade("65", 0));
      $this->assertSame("F", fp_translate_numeric_grade("50", 0));
    }
    finally {
      variable_delete_for_school("numeric_to_letter_grades", 0);
      unset($GLOBALS["fp_translate_numeric_grade"]);
    }
  }

  public function testTranslateNumericGradePreservesMidtermSuffix()
  {
    unset($GLOBALS["fp_translate_numeric_grade"]);

    variable_set_for_school("numeric_to_letter_grades", "80~89.99~B\n90~100~A", 0);

    try {
      $this->assertSame("B", fp_translate_numeric_grade("85", 0));
      $this->assertSame("BMID", fp_translate_numeric_grade("85MID", 0));
      $this->assertSame("AMID", fp_translate_numeric_grade("95MID", 0));
    }
    finally {
      variable_delete_for_school("numeric_to_letter_grades", 0);
      unset($GLOBALS["fp_translate_numeric_grade"]);
    }
  }

  public function testReArrayFiles()
  {
    $file_post = [
      "name" => ["one.txt", "two.txt"],
      "type" => ["text/plain", "text/plain"],
      "tmp_name" => ["/tmp/php1", "/tmp/php2"],
      "error" => [0, 0],
      "size" => [100, 200],
    ];

    $result = fp_re_array_files($file_post);

    $this->assertSame("one.txt", $result[0]["name"]);
    $this->assertSame("two.txt", $result[1]["name"]);
    $this->assertSame("/tmp/php1", $result[0]["tmp_name"]);
    $this->assertSame("/tmp/php2", $result[1]["tmp_name"]);
    $this->assertSame(100, $result[0]["size"]);
    $this->assertSame(200, $result[1]["size"]);
  }



  public function testHttpBuildQueryWithSimpleValues()
  {
    $result = fp_http_build_query([
      "name" => "John Doe",
      "age" => 42,
    ]);

    $this->assertSame("name=John%20Doe&age=42", $result);
  }

  public function testHttpBuildQueryWithNestedArray()
  {
    $result = fp_http_build_query([
      "student" => [
        "name" => "John Doe",
        "id" => 12345,
      ],
    ]);

    $this->assertSame("student%5Bname%5D=John%20Doe&student%5Bid%5D=12345", $result);
  }

  public function testHttpBuildQueryWithNullValue()
  {
    $result = fp_http_build_query([
      "foo" => null,
      "bar" => "value",
    ]);

    $this->assertSame("foo&bar=value", $result);
  }

  public function testHttpBuildQueryPreservesSlashes()
  {
    $result = fp_http_build_query([
      "path" => "/student/12345",
      "url" => "foo/bar",
    ]);

    $this->assertSame("path=/student/12345&url=foo/bar", $result);
  }

  public function testHttpBuildQueryWithMixedValues()
  {
    $result = fp_http_build_query([
      "student_id" => 12345,
      "path" => "/student/12345",
      "options" => [
        "active" => 1,
        "type" => "student",
      ],
      "empty" => null,
    ]);

    $this->assertSame("student_id=12345&path=/student/12345&options%5Bactive%5D=1&options%5Btype%5D=student&empty", $result);
  }


  public function testHttpBuildQueryWithParent()
  {
    $result = fp_http_build_query([
      "name" => "John Doe",
      "id" => 12345,
    ], "student");

    $this->assertSame("student%5Bname%5D=John%20Doe&student%5Bid%5D=12345", $result);
  }


  public function testArg()
  {
    $original_request = $_REQUEST;

    try {
      $_REQUEST["q"] = "student-search/12345/edit";

      $this->assertSame("student-search", arg(0));
      $this->assertSame("12345", arg(1));
      $this->assertSame("edit", arg(2));
      $this->assertSame("", arg(3));
    }
    finally {
      $_REQUEST = $original_request;
    }
  }

  public function testArgTrimsWhitespace()
  {
    $original_request = $_REQUEST;

    try {
      $_REQUEST["q"] = "  student-search / 12345 / edit  ";

      $this->assertSame("student-search", arg(0));
      $this->assertSame("12345", arg(1));
      $this->assertSame("edit", arg(2));
    }
    finally {
      $_REQUEST = $original_request;
    }
  }

  public function testArgHandlesMissingQueryString()
  {
    $original_request = $_REQUEST;

    try {
      unset($_REQUEST["q"]);

      $this->assertSame("", arg(0));
    }
    finally {
      $_REQUEST = $original_request;
    }
  }

  public function testGetTimezones()
  {
    $timezones = get_timezones();

    $this->assertIsArray($timezones);
    $this->assertArrayHasKey("America/Chicago", $timezones);
    $this->assertArrayHasKey("America/New_York", $timezones);
    $this->assertArrayHasKey("America/Los_Angeles", $timezones);

    $this->assertSame("America/Chicago - (Central)", $timezones["America/Chicago"]);
    $this->assertSame("America/New York - (Eastern)", $timezones["America/New_York"]);
    $this->assertSame("America/Los Angeles - (Pacific)", $timezones["America/Los_Angeles"]);
  }

  public function testGetTimezonesCanIncludeOffsets()
  {
    $timezones = get_timezones(TRUE);

    $this->assertIsArray($timezones);
    $this->assertArrayHasKey("America/Chicago", $timezones);

    $this->assertStringContainsString("America/Chicago", $timezones["America/Chicago"]);
    $this->assertStringContainsString("(Central)", $timezones["America/Chicago"]);
    $this->assertMatchesRegularExpression('/^\(UTC[+-]\d{2}:\d{2}\) /', $timezones["America/Chicago"]);
  }

  public function testHttpBuildQueryWithEmptyArray()
  {
    $this->assertSame("", fp_http_build_query([]));
  }

  public function testHttpBuildQueryWithEmptyString()
  {
    $result = fp_http_build_query([
      "foo" => "",
      "bar" => "value",
    ]);

    $this->assertSame("foo=&bar=value", $result);
  }


  public function testQueryStringEncodeWithEmptyArray()
  {
    $this->assertSame("", fp_query_string_encode([]));
  }

  public function testQueryStringEncodeWithSpecialCharacters()
  {
    $query = [
      "name" => "John & Jane",
      "path" => "/student/123",
    ];

    $result = fp_query_string_encode($query);

    $this->assertSame("name=John%20%26%20Jane&path=%2Fstudent%2F123", $result);
  }


  public function testGetTimezoneOffset()
  {
    $origin = new DateTime("now", new DateTimeZone("UTC"));
    $remote = new DateTime("now", new DateTimeZone("America/Chicago"));

    $expected = $origin->getOffset() - $remote->getOffset();

    $this->assertSame($expected, get_timezone_offset("America/Chicago", "UTC"));
  }

  public function testGetTimezoneOffsetUsesDefaultTimezoneWhenOriginIsOmitted()
  {
    $original_timezone = date_default_timezone_get();

    try {
      date_default_timezone_set("UTC");

      $origin = new DateTime("now", new DateTimeZone("UTC"));
      $remote = new DateTime("now", new DateTimeZone("America/Chicago"));

      $expected = $origin->getOffset() - $remote->getOffset();

      $this->assertSame($expected, get_timezone_offset("America/Chicago"));
    }
    finally {
      date_default_timezone_set($original_timezone);
    }
  }

  public function testTimerStartAndRead()
  {
    global $timers;

    $name = "test_timer_" . uniqid();
    unset($timers[$name]);

    timer_start($name);
    $elapsed = timer_read($name);

    $this->assertIsFloat($elapsed);
    $this->assertGreaterThanOrEqual(0, $elapsed);
    $this->assertSame(1, $timers[$name]["count"]);
  }

  public function testTimerStartIncrementsCount()
  {
    global $timers;

    $name = "test_timer_" . uniqid();
    unset($timers[$name]);

    timer_start($name);
    timer_start($name);

    $this->assertSame(2, $timers[$name]["count"]);
  }

  public function testTimerReadReturnsNullForUnknownTimer()
  {
    global $timers;

    $name = "does_not_exist_" . uniqid();
    unset($timers[$name]);

    $this->assertNull(timer_read($name));
  }


  public function testGetRandomStringCanReturnEmptyString()
  {
    $this->assertSame("", fp_get_random_string(0));
  }

  public function testGetRandomStringCanIncludeSymbols()
  {
    $result = fp_get_random_string(100, true, true, true);

    $this->assertSame(100, strlen($result));
    $this->assertMatchesRegularExpression('/^[a-zA-Z0-9!@#$%^&*()_+=\-]+$/', $result);
  }


  public function testGetDegreeClassifications()
  {
    $classifications = fp_get_degree_classifications();

    $this->assertIsArray($classifications);

    $this->assertSame("Major", $classifications["levels"][1]["MAJOR"]);
    $this->assertSame("Minor", $classifications["levels"][2]["MINOR"]);
    $this->assertSame("Concentration", $classifications["levels"][3]["CONC"]);

    $this->assertSame(1, $classifications["machine_name_to_level_num"]["MAJOR"]);
    $this->assertSame(2, $classifications["machine_name_to_level_num"]["MINOR"]);
    $this->assertSame(3, $classifications["machine_name_to_level_num"]["CONC"]);
  }

  public function testGetDegreeClassificationDetails()
  {
    $details = fp_get_degree_classification_details("MAJOR");

    $this->assertSame(1, $details["level_num"]);
    $this->assertSame("Major", $details["title"]);
    $this->assertSame("MAJOR", $details["degree_class"]);
  }

  public function testGetDegreeClassificationDetailsForUnknownClass()
  {
    $details = fp_get_degree_classification_details("UNKNOWN_CLASS");

    $this->assertSame(0, $details["level_num"]);
    $this->assertSame("UNKNOWN_CLASS", $details["title"]);
    $this->assertSame("UNKNOWN_CLASS", $details["degree_class"]);
  }

  public function testGetDegreeClassificationDetailsCanReturnEmptyForUnknownClass()
  {
    $details = fp_get_degree_classification_details("UNKNOWN_CLASS", FALSE);

    $this->assertSame([], $details);
  }

  public function testGetTermStructures()
  {
    $name = "term_id_structure";

    $original = variable_get($name, "");

    try {
      variable_set($name, "[Y4]40, Fall, Fall of [Y4-1], Fall '[Y2-1],");
      unset($GLOBALS["fp_cache_get_term_description"]);

      $structures = get_term_structures(0);

      $this->assertArrayHasKey("40", $structures);
      $this->assertSame("40", $structures["40"]["term_suffix"]);
      $this->assertSame("[Y4]40", $structures["40"]["term_def"]);
      $this->assertSame("Fall", $structures["40"]["short"]);
      $this->assertSame("Fall of [Y4-1]", $structures["40"]["full"]);
      $this->assertSame("Fall '[Y2-1]", $structures["40"]["abbr"]);
    }
    finally {
      variable_set($name, $original);
      unset($GLOBALS["fp_cache_get_term_description"]);
    }
  }

  public function testGetTermStructuresReturnsEmptyArrayWhenUnset()
  {
    $name = "term_id_structure";

    $original = variable_get($name, "");

    try {
      variable_delete($name);

      $this->assertSame([], get_term_structures(0));
    }
    finally {
      variable_set($name, $original);
    }
  }

  public function testGetRequirementTypes()
  {
    unset($GLOBALS["fp_temp_cache"]["fp_get_requirement_types"][0]);

    $name = "requirement_types";
    $original = variable_get($name, "");

    try {
      variable_set($name, "g ~ General\nc ~ Core\nm ~ Major\nx ~ Additional");

      $types = fp_get_requirement_types(0);

      $this->assertSame("General", $types["g"]);
      $this->assertSame("Core", $types["c"]);
      $this->assertSame("Major", $types["m"]);
      $this->assertSame("Additional", $types["x"]);
    }
    finally {
      variable_set($name, $original);
      unset($GLOBALS["fp_temp_cache"]["fp_get_requirement_types"][0]);
    }
  }

  public function testGetRequirementTypesAddsRequiredDefaults()
  {
    unset($GLOBALS["fp_temp_cache"]["fp_get_requirement_types"][0]);

    $name = "requirement_types";
    $original = variable_get($name, "");

    try {
      variable_set($name, "g ~ General");

      $types = fp_get_requirement_types(0);

      $this->assertSame("General", $types["g"]);
      $this->assertArrayHasKey("x", $types);
      $this->assertArrayHasKey("e", $types);
      $this->assertArrayHasKey("m", $types);
    }
    finally {
      variable_set($name, $original);
      unset($GLOBALS["fp_temp_cache"]["fp_get_requirement_types"][0]);
    }
  }

  public function testGetRequirementTypesCachesResult()
  {
    unset($GLOBALS["fp_temp_cache"]["fp_get_requirement_types"][0]);

    $name = "requirement_types";
    $original = variable_get($name, "");

    try {
      variable_set($name, "g ~ General");

      $first = fp_get_requirement_types(0);

      variable_set($name, "g ~ Changed");

      $second = fp_get_requirement_types(0);

      $this->assertSame("General", $first["g"]);
      $this->assertSame("General", $second["g"]);
    }
    finally {
      variable_set($name, $original);
      unset($GLOBALS["fp_temp_cache"]["fp_get_requirement_types"][0]);
    }
  }


  public function testFpTokenCreatesAndPersistsSiteToken()
  {
    $original = variable_get("site_token", "");

    try {
      variable_delete("site_token");

      $token = fp_token();

      $this->assertIsString($token);
      $this->assertSame(64, strlen($token));
      $this->assertSame($token, variable_get("site_token", ""));
      $this->assertSame($token, fp_token());
    }
    finally {
      if ($original === "") {
        variable_delete("site_token");
      }
      else {
        variable_set("site_token", $original);
      }
    }
  }

  /**
   * Verifies that fp_get_token() is an HMAC of the value keyed with this
   * session's id and the site token, so it is stable for one value and
   * differs between values.
   */
  public function testFpGetTokenIsSessionKeyedHmacOfValue()
  {
    $token = fp_get_token("some/path");

    $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
    $this->assertSame(hash_hmac("sha256", "some/path", session_id() . fp_token()), $token);
    $this->assertSame($token, fp_get_token("some/path"));
    $this->assertNotSame($token, fp_get_token("other/path"));
  }

  /**
   * Verifies that replacing the site token invalidates every token handed out
   * before it.
   */
  public function testFpGetTokenChangesWhenSiteTokenChanges()
  {
    $original = variable_get("site_token", "");

    try {
      $before = fp_get_token("some/path");

      variable_set("site_token", bin2hex(random_bytes(32)));

      $this->assertNotSame($before, fp_get_token("some/path"));
      $this->assertFalse(fp_token_is_valid($before, "some/path"));
    }
    finally {
      if ($original === "") {
        variable_delete("site_token");
      }
      else {
        variable_set("site_token", $original);
      }
    }
  }

  /**
   * Verifies that fp_token_is_valid() accepts a token made for the same value,
   * including the default empty value.
   */
  public function testFpTokenIsValidAcceptsMatchingToken()
  {
    $this->assertTrue(fp_token_is_valid(fp_get_token("comments/delete-comment"), "comments/delete-comment"));
    $this->assertTrue(fp_token_is_valid(fp_get_token()));
  }

  /**
   * Verifies that a token made for one value cannot be used for another.
   */
  public function testFpTokenIsValidRejectsTokenForAnotherValue()
  {
    $token = fp_get_token("masquerade");

    $this->assertFalse(fp_token_is_valid($token, "student-files/handle-delete/%/%"));
    $this->assertFalse(fp_token_is_valid($token, ""));
  }

  /**
   * Verifies that a token made in another session (another user) is rejected.
   */
  public function testFpTokenIsValidRejectsTokenFromAnotherSession()
  {
    $other_session_token = hash_hmac("sha256", "masquerade", "another-session-id" . fp_token());

    $this->assertFalse(fp_token_is_valid($other_session_token, "masquerade"));
  }

  /**
   * Verifies that the old site-wide token formats, which every user could
   * see, are no longer accepted.
   */
  public function testFpTokenIsValidRejectsSiteWideAndLegacyTokens()
  {
    $this->assertFalse(fp_token_is_valid(fp_token(), "advise_display_view"));
    $this->assertFalse(fp_token_is_valid(md5("advise_display_view" . fp_token()), "advise_display_view"));
    $this->assertFalse(fp_token_is_valid(md5("comments_comment_form" . fp_token()), "comments_comment_form"));
  }

  /**
   * Verifies that missing, non-string, truncated, padded or re-cased tokens
   * are rejected without warnings.
   */
  public function testFpTokenIsValidRejectsMissingOrMalformedTokens()
  {
    $token = fp_get_token("x");

    $this->assertFalse(fp_token_is_valid("", "x"));
    $this->assertFalse(fp_token_is_valid(NULL, "x"));
    $this->assertFalse(fp_token_is_valid([$token], "x"));
    $this->assertFalse(fp_token_is_valid(substr($token, 0, 32), "x"));
    $this->assertFalse(fp_token_is_valid($token . "0", "x"));
    $this->assertFalse(fp_token_is_valid(strtoupper($token), "x"));
  }

  public function testSessionStringRoundTripsWithoutExposingTheSessionId()
  {
    $original_ip = $_SERVER["REMOTE_ADDR"] ?? NULL;

    try {
      $_SERVER["REMOTE_ADDR"] = "127.0.0.1";
      $session_id = "abc123DEF456,ghi-789";

      $first = fp_session_str_encrypt($session_id, "127.0.0.1", time() + 3600);
      $second = fp_session_str_encrypt($session_id, "127.0.0.1", time() + 3600);

      $this->assertSame($session_id, fp_get_session_id_from_str($first));
      $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $first);
      $this->assertStringNotContainsString($session_id, $first);
      $this->assertStringNotContainsString("~", $first);
      // A fresh iv is used every time.
      $this->assertNotSame($first, $second);
      $this->assertSame($session_id, fp_get_session_id_from_str($second));
    }
    finally {
      $this->restoreRemoteAddr($original_ip);
    }
  }

  public function testSessionStringIsRejectedWhenAlteredExpiredOrFromAnotherIp()
  {
    $original_ip = $_SERVER["REMOTE_ADDR"] ?? NULL;

    try {
      $_SERVER["REMOTE_ADDR"] = "127.0.0.1";
      $session_id = "abc123DEF456";
      $valid = fp_session_str_encrypt($session_id, "127.0.0.1", time() + 3600);

      // Change one character in the middle of the string.
      $altered = $valid;
      $altered[20] = ($altered[20] === "A") ? "B" : "A";
      $this->assertFalse(fp_get_session_id_from_str($altered));
      $this->assertFalse(fp_get_session_id_from_str(substr($valid, 0, -2)));
      $this->assertFalse(fp_get_session_id_from_str($valid . "AA"));

      $this->assertFalse(fp_get_session_id_from_str(fp_session_str_encrypt($session_id, "127.0.0.1", time() - 1)));
      $this->assertFalse(fp_get_session_id_from_str(fp_session_str_encrypt($session_id, "10.9.9.9", time() + 3600)));

      // The same string is refused once the user is on a different IP address.
      $_SERVER["REMOTE_ADDR"] = "10.9.9.9";
      $this->assertFalse(fp_get_session_id_from_str($valid));
    }
    finally {
      $this->restoreRemoteAddr($original_ip);
    }
  }

  public function testSessionStringRejectsOldFormatAndMalformedValues()
  {
    $original_ip = $_SERVER["REMOTE_ADDR"] ?? NULL;

    try {
      $_SERVER["REMOTE_ADDR"] = "127.0.0.1";
      $session_id = "abc123DEF456";

      // The old, unencrypted format: session_id~_md5(session_id . ip . server name)
      $this->assertFalse(fp_get_session_id_from_str($session_id . "~_" . md5($session_id . "127.0.0.1" . php_uname("n"))));
      $this->assertFalse(fp_get_session_id_from_str($session_id . "~_invalid"));
      $this->assertFalse(fp_get_session_id_from_str("not-a-valid-session-string"));
      $this->assertFalse(fp_get_session_id_from_str(""));
      $this->assertFalse(fp_get_session_id_from_str(NULL));
      $this->assertFalse(fp_get_session_id_from_str(array("x")));
      $this->assertFalse(fp_get_session_id_from_str(str_repeat("A", 2000)));

      // A properly encrypted value which does not contain a valid session id.
      $this->assertFalse(fp_get_session_id_from_str(fp_session_str_encrypt("bad id!", "127.0.0.1", time() + 3600)));
      $this->assertFalse(fp_get_session_id_from_str(fp_session_str_encrypt("", "127.0.0.1", time() + 3600)));
    }
    finally {
      $this->restoreRemoteAddr($original_ip);
    }
  }

  public function testSessionStringFromAnotherSiteTokenIsRejected()
  {
    $original_ip = $_SERVER["REMOTE_ADDR"] ?? NULL;
    $had_token = isset($GLOBALS["fp_system_settings"]["site_token"]);
    $original_token = $had_token ? $GLOBALS["fp_system_settings"]["site_token"] : NULL;

    try {
      $_SERVER["REMOTE_ADDR"] = "127.0.0.1";
      $valid = fp_session_str_encrypt("abc123DEF456", "127.0.0.1", time() + 3600);

      // Simulate another FlightPath site, with a different site token.
      $GLOBALS["fp_system_settings"]["site_token"] = bin2hex(random_bytes(32));
      $this->assertFalse(fp_get_session_id_from_str($valid));
    }
    finally {
      if ($had_token) {
        $GLOBALS["fp_system_settings"]["site_token"] = $original_token;
      }
      else {
        unset($GLOBALS["fp_system_settings"]["site_token"]);
      }
      $this->restoreRemoteAddr($original_ip);
    }
  }

  public function testGetSessionStringReusesTheStringThisRequestResumedFrom()
  {
    $original_ip = $_SERVER["REMOTE_ADDR"] ?? NULL;
    $original_session_id = session_id();
    $had_received = array_key_exists("fp_session_str_received", $GLOBALS);
    $original_received = $had_received ? $GLOBALS["fp_session_str_received"] : NULL;

    try {
      $_SERVER["REMOTE_ADDR"] = "127.0.0.1";

      @session_id("fpSessionStrTest123");
      if (session_id() !== "fpSessionStrTest123") {
        $this->markTestSkipped("The session id cannot be set in this test environment.");
      }

      unset($GLOBALS["fp_session_str_received"]);
      $first = fp_get_session_str();
      $this->assertSame("fpSessionStrTest123", fp_get_session_id_from_str($first));

      // A new string is valid for 10 minutes.
      $data = fp_session_str_decrypt($first);
      $this->assertGreaterThanOrEqual(time() + 590, $data["expires"]);
      $this->assertLessThanOrEqual(time() + 600, $data["expires"]);
      $this->assertNotSame($first, fp_get_session_str());

      // index.php records the string the request was resumed from; Zoom needs the same value back.
      $GLOBALS["fp_session_str_received"] = $first;
      $this->assertSame($first, fp_get_session_str());

      // A received string for some other session is not reused.
      $other = fp_session_str_encrypt("someOtherSession456", "127.0.0.1", time() + 3600);
      $GLOBALS["fp_session_str_received"] = $other;
      $this->assertNotSame($other, fp_get_session_str());
    }
    finally {
      @session_id($original_session_id);
      if ($had_received) {
        $GLOBALS["fp_session_str_received"] = $original_received;
      }
      else {
        unset($GLOBALS["fp_session_str_received"]);
      }
      $this->restoreRemoteAddr($original_ip);
    }
  }

  public function testSessionStringEncryptionIsAvailable()
  {
    // FlightPath needs the OpenSSL extension with AES-256-GCM for fp_session_str (checked by the installer).
    $this->assertTrue(fp_session_str_encryption_available());
    $this->assertNotSame("", fp_session_str_encrypt("abc123", "127.0.0.1", time() + 600));
  }

  /**
   * Restores $_SERVER["REMOTE_ADDR"] after a test changed it.
   */
  private function restoreRemoteAddr($original_ip)
  {
    if ($original_ip === NULL) {
      unset($_SERVER["REMOTE_ADDR"]);
    }
    else {
      $_SERVER["REMOTE_ADDR"] = $original_ip;
    }
  }


  public function testTranslationFunctionReplacesVariables()
  {
    $this->assertSame("Hello Richard", t("Hello @name", ["@name" => "Richard"]));
  }

  public function testTranslationFunctionReplacesNullAndFalseWithEmptyString()
  {
    $this->assertSame("Hello ", t("Hello @name", ["@name" => NULL]));
    $this->assertSame("Hello ", t("Hello @name", ["@name" => FALSE]));
  }

  public function testTranslationFunctionItalicizesPercentVariables()
  {
    $this->assertSame("<em>Richard</em>", t("%name", ["%name" => "Richard"]));
  }

  public function testStaticTranslationFunctionMatchesTranslationBehavior()
  {
    $this->assertSame("Hello Richard", st("Hello @name", ["@name" => "Richard"]));
  }

  public function testStaticTranslationFunctionItalicizesPercentVariables()
  {
    $this->assertSame("<em>Richard</em>", st("%name", ["%name" => "Richard"]));
  }

  public function testBaseUrl()
  {
    $original = $GLOBALS["fp_system_settings"]["base_url"];

    try {
      $GLOBALS["fp_system_settings"]["base_url"] = "https://example.com/flightpath";

      $this->assertSame("https://example.com/flightpath", base_url());
    }
    finally {
      $GLOBALS["fp_system_settings"]["base_url"] = $original;
    }
  }

  public function testGetFilesPath()
  {
    $original = $GLOBALS["fp_system_settings"]["file_system_path"];

    try {
      $GLOBALS["fp_system_settings"]["file_system_path"] = "/var/www/flightpath";

      $this->assertSame("/var/www/flightpath/custom/files", fp_get_files_path());
    }
    finally {
      $GLOBALS["fp_system_settings"]["file_system_path"] = $original;
    }
  }

  public function testGetTmpPathUsesConfiguredPath()
  {
    $name = "tmp_path";
    $original = variable_get($name, "/tmp");

    try {
      variable_set($name, "/var/tmp/flightpath-tests");

      $this->assertSame("/var/tmp/flightpath-tests", fp_get_tmp_path());
    }
    finally {
      variable_set($name, $original);
    }
  }


  public function testFpUrlWithCleanUrlsDisabled()
  {
    $original_base_path = $GLOBALS["fp_system_settings"]["base_path"];
    $original_clean_urls = variable_get("clean_urls", FALSE);

    try {
      $GLOBALS["fp_system_settings"]["base_path"] = "/flightpath";
      variable_set("clean_urls", FALSE);

      $this->assertSame("/flightpath/index.php?q=student-search", fp_url("student-search"));
      $this->assertSame("/flightpath/index.php?q=student-search&foo=bar", fp_url("student-search", "foo=bar"));
    }
    finally {
      $GLOBALS["fp_system_settings"]["base_path"] = $original_base_path;
      variable_set("clean_urls", $original_clean_urls);
    }
  }

  public function testFpUrlWithCleanUrlsEnabled()
  {
    $original_base_path = $GLOBALS["fp_system_settings"]["base_path"];
    $original_clean_urls = variable_get("clean_urls", FALSE);

    try {
      $GLOBALS["fp_system_settings"]["base_path"] = "/flightpath";
      variable_set("clean_urls", TRUE);

      $this->assertSame("/flightpath/student-search", fp_url("student-search"));
      $this->assertSame("/flightpath/student-search?foo=bar", fp_url("student-search", "foo=bar"));
    }
    finally {
      $GLOBALS["fp_system_settings"]["base_path"] = $original_base_path;
      variable_set("clean_urls", $original_clean_urls);
    }
  }

  public function testFpUrlCanExcludeBasePath()
  {
    $original_clean_urls = variable_get("clean_urls", FALSE);

    try {
      variable_set("clean_urls", TRUE);

      $this->assertSame("student-search", fp_url("student-search", "", FALSE));
    }
    finally {
      variable_set("clean_urls", $original_clean_urls);
    }
  }

  public function testFpUrlAbsolute()
  {
    $original_base_url = $GLOBALS["fp_system_settings"]["base_url"];
    $original_base_path = $GLOBALS["fp_system_settings"]["base_path"];
    $original_clean_urls = variable_get("clean_urls", FALSE);

    try {
      $GLOBALS["fp_system_settings"]["base_url"] = "https://example.com/flightpath";
      $GLOBALS["fp_system_settings"]["base_path"] = "/flightpath";
      variable_set("clean_urls", TRUE);

      $this->assertSame("https://example.com/flightpath/student-search?foo=bar", fp_url_absolute("student-search", "foo=bar"));
    }
    finally {
      $GLOBALS["fp_system_settings"]["base_url"] = $original_base_url;
      $GLOBALS["fp_system_settings"]["base_path"] = $original_base_path;
      variable_set("clean_urls", $original_clean_urls);
    }
  }

  public function testLinkHelperCreatesLink()
  {
    $original_base_path = $GLOBALS["fp_system_settings"]["base_path"];
    $original_clean_urls = variable_get("clean_urls", FALSE);

    try {
      $GLOBALS["fp_system_settings"]["base_path"] = "/flightpath";
      variable_set("clean_urls", TRUE);

      $result = l("View Student", "student/12345", "foo=bar", ["class" => "student-link"]);

      $this->assertSame('<a href="/flightpath/student/12345?foo=bar" class="student-link" >View Student</a>', $result);
    }
    finally {
      $GLOBALS["fp_system_settings"]["base_path"] = $original_base_path;
      variable_set("clean_urls", $original_clean_urls);
    }
  }

  public function testScreenIsMobileDetectsAndroid()
  {
    $original_agent = $_SERVER["HTTP_USER_AGENT"] ?? NULL;
    $original_mobile = $GLOBALS["fp_page_is_mobile"] ?? NULL;

    try {
      unset($GLOBALS["fp_page_is_mobile"]);
      $_SERVER["HTTP_USER_AGENT"] = "Mozilla/5.0 Android 14";

      $this->assertTrue(fp_screen_is_mobile());
    }
    finally {
      if ($original_agent === NULL) {
        unset($_SERVER["HTTP_USER_AGENT"]);
      }
      else {
        $_SERVER["HTTP_USER_AGENT"] = $original_agent;
      }

      if ($original_mobile === NULL) {
        unset($GLOBALS["fp_page_is_mobile"]);
      }
      else {
        $GLOBALS["fp_page_is_mobile"] = $original_mobile;
      }
    }
  }

  public function testScreenIsMobileReturnsFalseForDesktopBrowser()
  {
    $original_agent = $_SERVER["HTTP_USER_AGENT"] ?? NULL;
    $original_mobile = $GLOBALS["fp_page_is_mobile"] ?? NULL;

    try {
      unset($GLOBALS["fp_page_is_mobile"]);
      $_SERVER["HTTP_USER_AGENT"] = "Mozilla/5.0 Windows NT 10.0 Win64 x64";

      $this->assertFalse(fp_screen_is_mobile());
    }
    finally {
      if ($original_agent === NULL) {
        unset($_SERVER["HTTP_USER_AGENT"]);
      }
      else {
        $_SERVER["HTTP_USER_AGENT"] = $original_agent;
      }

      if ($original_mobile === NULL) {
        unset($GLOBALS["fp_page_is_mobile"]);
      }
      else {
        $GLOBALS["fp_page_is_mobile"] = $original_mobile;
      }
    }
  }

  public function testScreenIsMobileUsesCachedResult()
  {
    $original_mobile = $GLOBALS["fp_page_is_mobile"] ?? NULL;

    try {
      $GLOBALS["fp_page_is_mobile"] = TRUE;

      $this->assertTrue(fp_screen_is_mobile());

      $GLOBALS["fp_page_is_mobile"] = FALSE;

      $this->assertFalse(fp_screen_is_mobile());
    }
    finally {
      if ($original_mobile === NULL) {
        unset($GLOBALS["fp_page_is_mobile"]);
      }
      else {
        $GLOBALS["fp_page_is_mobile"] = $original_mobile;
      }
    }
  }


  public function testFpStrEndsWith()
  {
    $this->assertTrue(fp_str_ends_with("FlightPath", "Path"));
    $this->assertFalse(fp_str_ends_with("FlightPath", "Flight"));
    $this->assertFalse(fp_str_ends_with("FlightPath", ""));
  }

  public function testJoinAssocWithCustomSeparators()
  {
    $result = fp_join_assoc(["first" => "one", "second" => "two"], ";", ":");

    $this->assertSame("first:one;second:two", $result);
  }

  public function testExplodeAssocConvertsNumericValuesBackToNumbers()
  {
    $result = fp_explode_assoc("hours_S-3,gpa_S-3.5,name_S-Richard");

    $this->assertSame(3, $result["hours"]);
    $this->assertSame(3.5, $result["gpa"]);
    $this->assertSame("Richard", $result["name"]);
  }

  public function testJoinAssocWithEmptyArray()
  {
    $this->assertSame("", fp_join_assoc([]));
  }

  public function testExplodeAssocIgnoresEmptyEntries()
  {
    $result = fp_explode_assoc("one_S-1,,two_S-2,");

    $this->assertSame(["one" => 1, "two" => 2], $result);
  }

  public function testGetModuleDetailsForFlightPathCore()
  {
    $result = fp_get_module_details("flightpath");

    $this->assertIsArray($result);
    $this->assertSame("FlightPath (Core)", $result["info"]["name"]);
    $this->assertSame(FLIGHTPATH_VERSION, $result["version"]);
  }

  public function testLoadDegreeCachesTheDegreePlan()
  {
    unset($GLOBALS["fp_temp_cache"]["fp_load_degree"]);

    $first = fp_load_degree(5450264);
    $second = fp_load_degree(5450264);

    $this->assertInstanceOf(DegreePlan::class, $first);
    $this->assertSame($first, $second);
  }

  public function testHtmlPrintRDisplaysSimpleValues()
  {
    $result = fp_html_print_r("Hello", "message");

    $this->assertStringContainsString("message", $result);
    $this->assertStringContainsString("Hello", $result);
    $this->assertStringContainsString("(string", $result);
  }

  public function testHtmlPrintRDisplaysArrays()
  {
    $result = fp_html_print_r(["name" => "Rex"], "pet");

    $this->assertStringContainsString("pet", $result);
    $this->assertStringContainsString("(array", $result);
    $this->assertStringContainsString("name", $result);
    $this->assertStringContainsString("Rex", $result);
  }

  public function testHtmlPrintRDisplaysBooleanValues()
  {
    $true_result = fp_html_print_r(TRUE, "enabled");
    $false_result = fp_html_print_r(FALSE, "enabled");

    $this->assertStringContainsString("TRUE", $true_result);
    $this->assertStringContainsString("FALSE", $false_result);
  }

  public function testHtmlPrintRStopsAtMaximumDepth()
  {
    $value = ["level" => ["nested" => "value"]];

    $result = fp_html_print_r($value, "test", 0, 0);

    $this->assertStringContainsString("Depth too great", $result);
  }

  public function testQueryStringEncodeCanExcludeKeys()
  {
    $query = [
      "name" => "John Doe",
      "major" => "Computer Science",
      "student_id" => 12345,
    ];

    $result = fp_query_string_encode($query, ["major"]);

    $this->assertSame("name=John%20Doe&student_id=12345", $result);
  }


  public function testQueryStringEncodeCanExcludeNestedKeys()
  {
    $query = [
      "student" => [
        "name" => "John Doe",
        "id" => 12345,
      ],
    ];

    $result = fp_query_string_encode($query, ["student[id]"]);

    $this->assertSame("student[name]=John%20Doe", $result);
  }


  public function testMapPhpErrorCode()
  {
    $this->assertSame("Fatal Error", _fp_map_php_error_code(E_ERROR));
    $this->assertSame("Fatal Error", _fp_map_php_error_code(E_PARSE));
    $this->assertSame("Fatal Error", _fp_map_php_error_code(E_CORE_ERROR));
    $this->assertSame("Fatal Error", _fp_map_php_error_code(E_COMPILE_ERROR));
    $this->assertSame("Fatal Error", _fp_map_php_error_code(E_USER_ERROR));

    $this->assertSame("Warning", _fp_map_php_error_code(E_WARNING));
    $this->assertSame("Warning", _fp_map_php_error_code(E_USER_WARNING));
    $this->assertSame("Warning", _fp_map_php_error_code(E_COMPILE_WARNING));
    $this->assertSame("Warning", _fp_map_php_error_code(E_RECOVERABLE_ERROR));

    $this->assertSame("Notice", _fp_map_php_error_code(E_NOTICE));
    $this->assertSame("Notice", _fp_map_php_error_code(E_USER_NOTICE));

    $this->assertSame("Deprecated", _fp_map_php_error_code(E_DEPRECATED));
    $this->assertSame("Deprecated", _fp_map_php_error_code(E_USER_DEPRECATED));

    $this->assertSame("", _fp_map_php_error_code(123456789));
  }

  public function testFilterUntrustedInputForMajorCode()
  {
    $input = ' COSC (BS); #1010="test" ';

    $result = filter_untrusted_input($input, "major_code");

    $this->assertSame("COSCBS1010test", $result);
  }

  public function testFilterUntrustedInputRemovesHtml()
  {
    $result = filter_untrusted_input('<script>alert("x")</script>COSC', "major_code");

    $this->assertStringNotContainsString("<script>", $result);
    $this->assertStringNotContainsString("</script>", $result);
    $this->assertStringContainsString("alert", $result);
    $this->assertStringContainsString("COSC", $result);
  }

  public function testFilterUntrustedInputReturnsOtherTypesUnchanged()
  {
    $this->assertSame("Hello World", filter_untrusted_input("Hello World", "other"));
  }

  public function testFilterUntrustedInputHandlesEmptyInput()
  {
    $this->assertSame("", filter_untrusted_input("", "major_code"));
    $this->assertSame("", filter_untrusted_input(NULL, "major_code"));
  }

  public function testFilterMarkupReturnsEmptyInputUnchanged()
  {
    $this->assertSame("", filter_markup(""));
    $this->assertSame(NULL, filter_markup(NULL));
  }

  public function testFilterMarkupReturnsNonStringInputUnchanged()
  {
    $this->assertSame(123, filter_markup(123));
    $this->assertSame(["test"], filter_markup(["test"]));
  }

  public function testFilterMarkupFullAllowsHtml()
  {
    $html = "<strong>Hello</strong><script>alert('x')</script>";

    $this->assertSame($html, filter_markup($html, "full"));
  }

  public function testFilterMarkupBasicConvertsNewlinesToSafeMarkup()
  {
    $result = filter_markup("Hello\nWorld", "basic");

    $this->assertStringContainsString("Hello", $result);
    $this->assertStringContainsString("World", $result);
  }

  public function testRepairHtmlRepairsMismatchedTags()
  {
    $result = repair_html("<strong>Hello");

    $this->assertStringContainsString("<strong>Hello</strong>", $result);
  }

  public function testRepairHtmlPreservesValidMarkup()
  {
    $result = repair_html("<p>Hello <strong>world</strong></p>");

    $this->assertStringContainsString("<p>Hello <strong>world</strong></p>", $result);
  }

  public function testRepairHtmlHandlesPlainText()
  {
    $this->assertSame("Hello world", repair_html("Hello world"));
  }

  public function testFilterXssBadProtocolAllowsSafeHttpUrl()
  {
    $this->assertSame("http://example.com", filter_xss_bad_protocol("http://example.com"));
  }

  public function testFilterXssBadProtocolRemovesJavascriptUrl()
  {
    $result = filter_xss_bad_protocol("javascript:alert(1)");

    $this->assertStringNotContainsString("javascript:", strtolower($result));
    $this->assertStringContainsString("alert(1)", $result);
  }

  public function testFilterXssBadProtocolDecodesHtmlEntitiesBeforeFiltering()
  {
    $result = filter_xss_bad_protocol("javascript&#58;alert(1)");

    $this->assertStringNotContainsString("javascript:", strtolower($result));
  }

  public function testFilterXssAttributesKeepsSafeAttributes()
  {
    $result = filter_xss_attributes('class="student" id="student-123"');

    $this->assertContains('class="student"', $result);
    $this->assertContains('id="student-123"', $result);
  }

  public function testFilterXssAttributesRemovesStyleAttribute()
  {
    $result = filter_xss_attributes('style="display:none" class="student"');

    $this->assertNotContains('style="display:none"', $result);
    $this->assertContains('class="student"', $result);
  }

  public function testFilterXssAttributesRemovesEventHandlers()
  {
    $result = filter_xss_attributes('onclick="alert(1)" class="student"');

    $this->assertNotContains('onclick="alert(1)"', $result);
    $this->assertContains('class="student"', $result);
  }

  public function testFilterXssAttributesHandlesValuelessAttributes()
  {
    $result = filter_xss_attributes("disabled class=\"student\"");

    $this->assertContains("disabled", $result);
    $this->assertContains('class="student"', $result);
  }

  public function testStripDangerousProtocolsAllowsCommonSafeProtocols()
  {
    $this->assertSame("ftp://example.com", fp_strip_dangerous_protocols("ftp://example.com"));
    $this->assertSame("mailto:test@example.com", fp_strip_dangerous_protocols("mailto:test@example.com"));
    $this->assertSame("tel:5551234", fp_strip_dangerous_protocols("tel:5551234"));
    $this->assertSame("https://example.com", fp_strip_dangerous_protocols("https://example.com"));
  }

  public function testStripDangerousProtocolsHandlesRepeatedDangerousProtocols()
  {
    $result = fp_strip_dangerous_protocols("javascript:javascript:alert(1)");

    $this->assertSame("alert(1)", $result);
  }

  public function testStripDangerousProtocolsDoesNotTreatColonInRelativePathAsProtocol()
  {
    $result = fp_strip_dangerous_protocols("/path/to:file");

    $this->assertSame("/path/to:file", $result);
  }

  public function testGetMachineReadableReplacesRunsOfInvalidCharacters()
  {
    $this->assertSame("Hello_World", fp_get_machine_readable("Hello---World"));
    $this->assertSame("Hello_World", fp_get_machine_readable("Hello & World"));
  }

  public function testGetMachineReadablePreservesUnderscores()
  {
    $this->assertSame("TEST_ONE", fp_get_machine_readable("TEST_ONE"));
  }

  public function testGetMachineReadablePreservesNumbers()
  {
    $this->assertSame("Course_1010", fp_get_machine_readable("Course 1010"));
  }

  public function testGetTermDescriptionUsesConfiguredTermStructure()
  {
    $original = variable_get_for_school("term_id_structure", "", 0);

    try {
      variable_set_for_school("term_id_structure", "[Y4]40, Fall, Fall of [Y4], Fall '[Y2]", 0);
      unset($GLOBALS["fp_cache_get_term_description"]);

      $this->assertSame("Fall of 2020", get_term_description("202040", FALSE, 0));
    }
    finally {
      variable_set_for_school("term_id_structure", $original, 0);
      unset($GLOBALS["fp_cache_get_term_description"]);
    }
  }

  public function testGetTermDescriptionCanReturnAbbreviatedDescription()
  {
    $original = variable_get_for_school("term_id_structure", "", 0);

    try {
      variable_set_for_school("term_id_structure", "[Y4]40, Fall, Fall of [Y4], Fall '[Y2]", 0);
      unset($GLOBALS["fp_cache_get_term_description"]);

      $this->assertSame("Fall '20", get_term_description("202040", TRUE, 0));
    }
    finally {
      variable_set_for_school("term_id_structure", $original, 0);
      unset($GLOBALS["fp_cache_get_term_description"]);
    }
  }

  public function testGetTermDescriptionReturnsTermIdWhenNoStructureMatches()
  {
    $original = variable_get_for_school("term_id_structure", "", 0);

    try {
      variable_set_for_school("term_id_structure", "[Y4]40, Fall, Fall of [Y4], Fall '[Y2]", 0);
      unset($GLOBALS["fp_cache_get_term_description"]);

      $this->assertSame("202099", get_term_description("202099", FALSE, 0));
    }
    finally {
      variable_set_for_school("term_id_structure", $original, 0);
      unset($GLOBALS["fp_cache_get_term_description"]);
    }
  }

  public function testGetTermDescriptionReturnsUnavailableFor1111Terms()
  {
    $this->assertSame("(data unavailable at this time)", get_term_description("201111", FALSE, 0));
  }


  public function testGetTermStructuresIncludesDisplayAdjustment()
  {
    $original = variable_get_for_school("term_id_structure", "", 0);

    try {
      variable_set_for_school("term_id_structure", "[Y4]40, Fall, Fall of [Y4], Fall '[Y2], -1", 0);

      $structures = get_term_structures(0);

      $this->assertSame("-1", $structures["40"]["disp_adjust"]);
    }
    finally {
      variable_set_for_school("term_id_structure", $original, 0);
    }
  }

  public function testDebugCurrentTimeMillisStartsNewTimer()
  {
    $original = $GLOBALS["current_time_millis_test"] ?? NULL;

    try {
      unset($GLOBALS["current_time_millis_test"]);

      $result = fp_debug_current_time_millis("Starting test", TRUE, "_test");

      $this->assertStringContainsString("DEBUG:", $result);
      $this->assertStringContainsString("Starting test", $result);
      $this->assertStringContainsString("---", $result);
      $this->assertArrayHasKey("current_time_millis_test", $GLOBALS);
    }
    finally {
      if ($original === NULL) {
        unset($GLOBALS["current_time_millis_test"]);
      }
      else {
        $GLOBALS["current_time_millis_test"] = $original;
      }
    }
  }

  public function testDebugCurrentTimeMillisReportsElapsedTime()
  {
    $original = $GLOBALS["current_time_millis_test"] ?? NULL;

    try {
      $GLOBALS["current_time_millis_test"] = microtime(TRUE) * 1000 - 100;

      $result = fp_debug_current_time_millis("Finished test", TRUE, "_test");

      $this->assertStringContainsString("DEBUG:", $result);
      $this->assertStringContainsString("Finished test", $result);
      $this->assertStringContainsString("ms since last call", $result);
    }
    finally {
      if ($original === NULL) {
        unset($GLOBALS["current_time_millis_test"]);
      }
      else {
        $GLOBALS["current_time_millis_test"] = $original;
      }
    }
  }

  public function testDebugCurrentTimeMillisCanDisplayArrays()
  {
    $result = fp_debug_current_time_millis(["name" => "Rex"], TRUE, "_array_test");

    $this->assertStringContainsString("<pre>", $result);
    $this->assertStringContainsString("name", $result);
    $this->assertStringContainsString("Rex", $result);

    unset($GLOBALS["current_time_millis_array_test"]);
  }

  public function testGetJsConfirmLink()
  {
    $result = fp_get_js_confirm_link("Are you sure?", "deleteStudent(123)", "Delete", "danger", "Delete this student");

    $this->assertStringStartsWith("<a href='javascript: fp_confirm(", $result);
    $this->assertStringContainsString("class='danger'", $result);
    $this->assertStringContainsString("title='Delete this student'", $result);
    $this->assertStringContainsString(">Delete</a>", $result);
    $this->assertStringContainsString(base64_encode("Are you sure?"), $result);
    $this->assertStringContainsString(base64_encode("deleteStudent(123)"), $result);
  }

  public function testGetJsConfirmLinkConvertsNewlines()
  {
    $result = fp_get_js_confirm_link("Line one\nLine two", "doSomething()", "Go");

    $this->assertStringContainsString(base64_encode("Line one<br>Line two"), $result);
  }

  public function testGetJsPromptLink()
  {
    $result = fp_get_js_prompt_link("Enter name", "Richard", "saveName(response)", "Save", "prompt-link");

    $this->assertStringContainsString("prompt-link", $result);
    $this->assertStringContainsString("Enter name", $result);
    $this->assertStringContainsString("Richard", $result);
    $this->assertStringContainsString("saveName(response)", $result);
    $this->assertStringContainsString(">Save</a>", $result);
  }

  public function testGetJsAlertLink()
  {
    $result = fp_get_js_alert_link("This is a helpful message", "Help", "help-link", "Helpful information");

    $this->assertStringContainsString("fp-alert-link help-link", $result);
    $this->assertStringContainsString("title='Helpful information'", $result);
    $this->assertStringContainsString(">Help</a>", $result);
    $this->assertStringContainsString(base64_encode("This is a helpful message"), $result);
  }

  public function testGetJsAlertLinkUsesQuestionMarkWhenLinkTextIsOmitted()
  {
    $result = fp_get_js_alert_link("Help text");

    $this->assertStringContainsString("pop-q-mark", $result);
    $this->assertStringContainsString("fa-question-circle", $result);
  }

  public function testModulesImplementHookFindsImplementedHooks()
  {
    $GLOBALS["hook_cache"] = [];

    $original_modules = $GLOBALS["fp_system_settings"]["modules"];

    try {
      $GLOBALS["fp_system_settings"]["modules"] = [
        "testhookmodule" => ["enabled" => "1"],
      ];

      if (!function_exists("testhookmodule_test_characterization_hook")) {
        eval('function testhookmodule_test_characterization_hook() { return TRUE; }');
      }

      $result = modules_implement_hook("test_characterization_hook");

      $this->assertSame(["testhookmodule"], $result);
    }
    finally {
      $GLOBALS["fp_system_settings"]["modules"] = $original_modules;
      unset($GLOBALS["hook_cache"]["test_characterization_hook"]);
    }
  }

  /**
   * Verifies which website addresses may be used in the frame-ancestors header.
   */
  public function testFpGetIframeSiteAddress()
  {
    $valid = [
      'https://portal.example.edu' => 'https://portal.example.edu',
      "  HTTPS://Portal.Example.edu/ \r" => 'https://portal.example.edu',
      'http://localhost' => 'http://localhost',
      'https://portal.example.edu:8443' => 'https://portal.example.edu:8443',
      'https://*.example.edu' => 'https://*.example.edu',
    ];
    foreach ($valid as $address => $expected) {
      $this->assertSame($expected, fp_get_iframe_site_address($address));
    }

    $invalid = [
      '', '*', 'https://', 'https://*', 'https://*.edu', 'https:', 'portal.example.edu', "'self'",
      'https://portal.example.edu/home', 'https://portal.example.edu?a=b', 'https://portal.example.edu:0',
      'https://portal.example.edu:70000', 'https://user@example.edu', 'https://a.example.edu https://b.example.edu',
      'https://a.example.edu,https://b.example.edu', 'https://example.edu; script-src *', "https://example.edu\nX-Test: 1",
      'https://-example.edu', 'https://example..edu', 'javascript:alert(1)',
    ];
    foreach ($invalid as $address) {
      $this->assertFalse(fp_get_iframe_site_address($address), "Should not be valid: $address");
    }
  }

  /**
   * Verifies that the frame-ancestors header always allows FlightPath, and skips anything not valid.
   */
  public function testFpGetFrameAncestorsHeader()
  {
    $default = "Content-Security-Policy: frame-ancestors 'self'";

    $this->assertSame($default, fp_get_frame_ancestors_header());
    $this->assertSame($default, fp_get_frame_ancestors_header(NULL));
    $this->assertSame($default, fp_get_frame_ancestors_header(['*', 'example.edu; script-src *', NULL, ['https://a.example.edu']]));
    $this->assertSame(
      $default . ' https://portal.example.edu https://*.example.org',
      fp_get_frame_ancestors_header(['https://portal.example.edu', '', 'bad address', 'https://portal.example.edu/', 'https://*.example.org'])
    );

    // A single address, not in an array, also works.
    $this->assertSame($default . ' https://portal.example.edu', fp_get_frame_ancestors_header('https://portal.example.edu'));
  }

  /**
   * Verifies that checking for serialized data never creates an object, and accepts any type of value.
   */
  public function testIsSerializedStringNeverCreatesObjects()
  {
    MiscTestWakeupProbe::$count = 0;
    $serialized = serialize(new MiscTestWakeupProbe());

    $this->assertTrue(is_serialized_string($serialized));
    $this->assertSame(0, MiscTestWakeupProbe::$count);

    $this->assertFalse(is_serialized_string(NULL));
    $this->assertFalse(is_serialized_string(array('a:0:{}')));
    $this->assertFalse(is_serialized_string(5));
  }

  /**
   * Verifies that text with a badly encoded character is still escaped and shown, not returned blank.
   */
  public function testNoHtmlXssKeepsTextWithInvalidUtf8()
  {
    $actual = fp_no_html_xss("r\xE9sum\xE9 <b>.pdf");

    $this->assertStringContainsString('sum', $actual);
    $this->assertStringContainsString('&lt;b&gt;.pdf', $actual);
    $this->assertSame('', fp_no_html_xss(NULL));
  }

  /**
   * Verifies that ordinary ids are unchanged, and that nothing which could affect a page's HTML or
   * Javascript is kept.
   */
  public function testCleanId()
  {
    foreach (array('123', '123_456', '-88', '202440', 'COSC', 'A.B-1', '0') as $id) {
      $this->assertSame($id, fp_clean_id($id));
    }

    $this->assertSame('123', fp_clean_id(123));
    $this->assertSame('5script', fp_clean_id('5"\'<script>();&\\ '));
    $this->assertSame('', fp_clean_id(NULL));
    $this->assertSame('', fp_clean_id(array('123')));
  }

  /**
   * Verifies that only complete https addresses are accepted for links and images.
   */
  public function testIsHttpsUrl()
  {
    $this->assertTrue(fp_is_https_url('https://example.com/image.jpg'));
    $this->assertTrue(fp_is_https_url('HTTPS://example.com/j/123?pwd=abc&x=1#top'));

    $bad = array(
      '',
      NULL,
      array('https://example.com'),
      'example.com/image.jpg',
      '//example.com/image.jpg',
      'http://example.com/image.jpg',
      'javascript:alert(1)',
      'data:text/html,hello',
      'https://',
      "https://example.com/' onerror='alert(1)",
      'https://example.com/"onerror="alert(1)',
      'https://example.com/<b>',
      "https://example.com/image.jpg\n",
      ' https://example.com/image.jpg',
    );
    foreach ($bad as $url) {
      $this->assertFalse(fp_is_https_url($url), var_export($url, TRUE));
    }
  }

  /**
   * Verifies that only pages within FlightPath are accepted, and that anything else becomes the default path.
   */
  public function testGetInternalPath()
  {
    $this->assertSame('stats/reports/some-report', fp_get_internal_path('stats/reports/some-report'));
    $this->assertSame('stats', fp_get_internal_path(' stats '));
    $this->assertSame('audit', fp_get_internal_path('audit', 'comments'));
    $this->assertSame('<front>', fp_get_internal_path('<front>', 'comments'));

    $bad = array(
      '',
      NULL,
      array('stats'),
      'https://example.com',
      '//example.com',
      '/example.com',
      '/\\example.com',
      '\\\\example.com',
      'javascript:x',
      'stats/../admin',
      "stats'><b>",
      "stats\nx",
      'stats?x=1',
    );
    foreach ($bad as $path) {
      $this->assertSame('<front>', fp_get_internal_path($path), var_export($path, TRUE));
      $this->assertSame('comments', fp_get_internal_path($path, 'comments'), var_export($path, TRUE));
    }
  }

  /**
   * Values which a spreadsheet would run as a formula are turned into text.
   */
  public function testCsvSafeValue()
  {
    foreach (['=1+1', '+A1', '-A1+2', '@SUM(A1)', "\t=1", "\r=1", '  =1+1', '=HYPERLINK("https://example.com")'] as $value) {
      $this->assertSame("'" . $value, fp_csv_safe_value($value));
    }

    foreach (['', '-', '--', 'ACCT 101', 'a=b', '-5', '-5.25', '+15551234567', "O'Brien", '0012345', -5, 0, 2.5, NULL, FALSE] as $value) {
      $this->assertSame($value, fp_csv_safe_value($value));
    }
  }

  /**
   * CSV rows use the safe values, and keep quotes and commas within one field.
   */
  public function testArrayToCsvRowUsesSafeValues()
  {
    $row = fp_array_to_csv_row(['1234', '=1+1', 'He said "hi", twice', NULL, '-3']);

    $this->assertSame(['1234', "'=1+1", 'He said "hi", twice', '', '-3'], str_getcsv(rtrim($row, "\n"), ',', '"', ''));
    $this->assertStringEndsWith("\n", $row);
  }

  /**
   * Visitors do not see the details of an error, but someone who may see fpm() messages does.
   */
  public function testExceptionPageOnlyShowsDetailsWhenAllowed()
  {
    ob_start();
    _fp_display_exception_page('Secret <b>details</b> in /some/file.php', FALSE);
    $html = ob_get_clean();
    $this->assertStringContainsString('something went wrong', $html);
    $this->assertStringNotContainsString('Secret', $html);

    ob_start();
    _fp_display_exception_page('Secret <b>details</b> in /some/file.php', TRUE);
    $html = ob_get_clean();
    $this->assertStringContainsString('Secret &lt;b&gt;details&lt;/b&gt;', $html);
  }

  /**
   * An exception which nothing catches is logged with where it happened, but without the function arguments.
   */
  public function testUncaughtExceptionIsLoggedWithoutArguments()
  {
    $marker = 'phpunit_uncaught_' . bin2hex(random_bytes(6));
    $script = tempnam(sys_get_temp_dir(), 'fpt');
    file_put_contents($script, '<?php
      session_start();
      ini_set("error_log", $argv[1] . ".log");
      $override_settings_filepath = "tests/test-settings.php";
      require_once "bootstrap.inc";
      function phpunit_thrower($password) { throw new Exception($GLOBALS["argv"][2]); }
      phpunit_thrower("hunter2");
    ');

    $pipes = [];
    $root = str_replace('\\', '/', dirname(__DIR__, 2));
    $process = proc_open([PHP_BINARY, $script, $script, $marker], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit_code = proc_close($process);

    $file_log = (string) @file_get_contents($script . '.log');
    $db_log = (string) db_result(db_query("SELECT message FROM watchdog WHERE type = 'php_error' AND message LIKE ? ORDER BY wid DESC LIMIT 1", ['%' . db_like($marker) . '%']));
    db_query("DELETE FROM watchdog WHERE type = 'php_error' AND message LIKE ?", ['%' . db_like($marker) . '%']);
    @unlink($script);
    @unlink($script . '.log');

    // Scripts which run on a schedule rely on the exit code.
    $this->assertSame(255, $exit_code, $stdout . $stderr);
    foreach ([$stderr, $file_log, $db_log] as $text) {
      $this->assertStringContainsString($marker, $text);
      $this->assertStringContainsString('phpunit_thrower()', $text);
      $this->assertStringNotContainsString('hunter2', $text);
    }
  }

  /**
   * Passwords are hidden in a backtrace no matter how deep they are, or if they are simply an
   * argument of a password function.  Whatever the backtrace refers to is not changed.
   */
  public function testPasswordsAreHiddenInBacktraces(): void {
    $form_state = [
      'values' => ['user' => 'jsmith', 'password' => 'hunter2', 'new_password1' => 'hunter2'],
      'more' => ['settings' => ['smtp_pwd' => 'hunter2', 'mfa_code' => 'hunter2', 'client_secret' => ['hunter2'], 'keep' => 'visible']],
    ];
    $account = new stdClass();
    $account->name = 'jsmith';
    $account->password = 'hunter2';

    $backtrace = [
      ['function' => 'system_login_form_validate', 'args' => [[], &$form_state]],
      ['function' => 'user_check_password', 'args' => ['hunter2', 'hunter2-hash']],
      ['function' => 'some_function', 'args' => ['ordinary text', 5, $account]],
      ['function' => 'no_arguments'],
    ];

    $safe = _fp_hide_passwords_in_backtrace($backtrace);
    $this->assertSame('--PASSWORD HIDDEN IN LOG--', $safe[0]['args'][1]['values']['password']);
    $this->assertSame(['no_arguments', 'ordinary text', 5], [$safe[3]['function'], $safe[2]['args'][0], $safe[2]['args'][1]]);

    $text = _fp_hide_passwords_in_text(print_r($safe, TRUE));
    $this->assertStringNotContainsString('hunter2', $text);
    $this->assertStringContainsString('jsmith', $text);
    $this->assertStringContainsString('visible', $text);
    $this->assertStringContainsString('ordinary text', $text);

    // The form still has what the user typed.
    $this->assertSame('hunter2', $form_state['values']['password']);
    $this->assertSame('hunter2', $form_state['more']['settings']['smtp_pwd']);
    $this->assertSame('hunter2', $account->password);

    // An array which contains itself does not go on forever.
    $loop = ['password' => 'hunter2'];
    $loop['self'] = &$loop;
    $this->assertStringNotContainsString('hunter2', print_r(_fp_hide_passwords_in_array($loop), TRUE));
  }

  /**
   * The log entry for a PHP warning does not have the passwords the code was working with.
   */
  public function testErrorHandlerLogsNoPasswords(): void {
    $marker = 'phpunit_warning_' . bin2hex(random_bytes(6));
    $check = function ($form_state) use ($marker) {
      _fp_error_handler(E_USER_WARNING, $marker, __FILE__, __LINE__);
    };
    $check(['values' => ['user' => 'jsmith', 'nested' => ['password' => 'hunter2']]]);

    $log = (string) db_result(db_query("SELECT message FROM watchdog WHERE message LIKE ? ORDER BY wid DESC LIMIT 1", ['%' . db_like($marker) . '%']));
    db_query("DELETE FROM watchdog WHERE message LIKE ?", ['%' . db_like($marker) . '%']);
    $messages = print_r($_SESSION['fp_messages'] ?? [], TRUE);
    unset($_SESSION['fp_messages']);

    $this->assertStringContainsString($marker, $log);
    $this->assertStringContainsString('jsmith', $log);
    $this->assertStringContainsString('PASSWORD HIDDEN', $log);
    $this->assertStringNotContainsString('hunter2', $log);
    $this->assertStringNotContainsString('hunter2', $messages);
  }

  /**
   * Only addresses on the public internet count as public.
   */
  public function testPublicIpAddresses(): void {
    foreach (['8.8.8.8', '93.184.215.14', '100.63.255.255', '100.128.0.1', '172.32.0.1', '2606:2800:21f:cb07:6820:80da:af6b:8b2c'] as $ip) {
      $this->assertTrue(fp_is_public_ip_address($ip), $ip);
    }

    $private = [
      '127.0.0.1', '10.1.2.3', '172.16.0.1', '192.168.1.1', '169.254.169.254', '0.0.0.0', '100.64.0.1', '192.0.0.8', '198.19.0.1', '224.0.0.1', '255.255.255.255',
      '::1', '::', 'fe80::1', 'fd00::1', 'ff02::1', '::ffff:127.0.0.1', '::ffff:10.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::', '2001:0:7f00:1::',
      '', 'localhost', '127.1', '2130706433', 'example.com',
    ];
    foreach ($private as $ip) {
      $this->assertFalse(fp_is_public_ip_address($ip), $ip);
    }
  }

  /**
   * A host is only allowed if it is on the public internet, or was trusted by name.
   */
  public function testHostsMustBePublicUnlessTrusted(): void {
    $this->assertSame('8.8.8.8', fp_get_public_ip_address_for_host('8.8.8.8'));
    $this->assertSame('2606:2800:21f:cb07:6820:80da:af6b:8b2c', fp_get_public_ip_address_for_host('[2606:2800:21f:cb07:6820:80da:af6b:8b2c]'));

    // The last three are other ways to write 127.0.0.1.
    foreach (['', 'localhost', 'LOCALHOST.', '127.0.0.1', '[::1]', '169.254.169.254', '127.1', '2130706433', '0x7f000001'] as $host) {
      $this->assertFalse(fp_get_public_ip_address_for_host($host), $host);
    }

    $this->assertSame('192.168.1.5', fp_get_public_ip_address_for_host('192.168.1.5', ['192.168.1.5']));
    $this->assertFalse(fp_get_public_ip_address_for_host('192.168.1.6', ['192.168.1.5']));
    $this->assertNotFalse(fp_get_public_ip_address_for_host('localhost', ['localhost']));
  }

  /**
   * With "public_only", fp_http_request() never connects to a private address, even if the
   * website it was sent to redirects there.
   */
  public function testPublicOnlyRequestsStayOffThePrivateNetwork(): void {
    // A small web server.  /redirect sends us to the same server, by its IP address.
    $folder = sys_get_temp_dir() . '/fp_http_' . bin2hex(random_bytes(6));
    mkdir($folder);
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = intval(substr(strrchr(stream_socket_get_name($socket, FALSE), ':'), 1));
    fclose($socket);
    file_put_contents($folder . '/index.php', '<?php
      if ($_SERVER["REQUEST_URI"] === "/redirect") {
        header("Location: http://127.0.0.1:' . $port . '/private");
      }
      else {
        file_put_contents(__DIR__ . "/requests.txt", $_SERVER["REQUEST_URI"] . "\n", FILE_APPEND);
        print "Hello from " . $_SERVER["REQUEST_URI"];
      }');
    $process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $folder . '/index.php'], [1 => ['file', $folder . '/out.txt', 'w'], 2 => ['file', $folder . '/err.txt', 'w']], $pipes);

    try {
      $url = "http://localhost:$port";
      $trusted = ['public_only' => TRUE, 'allowed_hosts' => ['localhost']];

      // Wait for the server to start.
      $body = FALSE;
      for ($t = 0; $t < 50 && !$body; $t++) {
        usleep(100000);
        $body = fp_url_get_contents("$url/start", $trusted);
      }
      if (!$body) {
        $this->markTestSkipped('The test web server did not start.');
      }
      $this->assertSame('Hello from /start', $body);
      $this->assertSame('Hello from /private', fp_url_get_contents("$url/redirect"));
      file_put_contents($folder . '/requests.txt', '');

      $this->assertEmpty(fp_url_get_contents("$url/refused", ['public_only' => TRUE]));
      $this->assertEmpty(fp_url_get_contents("http://127.0.0.1:$port/refused", ['public_only' => TRUE]));
      $this->assertEmpty(fp_url_get_contents("$url/redirect", $trusted));
      $this->assertSame('', file_get_contents($folder . '/requests.txt'));

      $result = fp_http_request("$url/refused", [], 'GET', NULL, 3, 5.0, ['public_only' => TRUE]);
      $this->assertStringContainsString('not on the public internet', $result->error);

      // A failed request is logged, but a user may have entered the address.
      $marker = 'phpunit_' . bin2hex(random_bytes(6));
      fp_http_request("http://127.0.0.1:1/<b>$marker</b>", [], 'GET', NULL, 0, 2.0);
      $log = db_fetch_array(db_query("SELECT * FROM watchdog WHERE type = 'http_request' ORDER BY wid DESC LIMIT 1"));
      db_query("DELETE FROM watchdog WHERE type = 'http_request'");
      $this->assertStringContainsString($marker, join(' ', $log));
      $this->assertStringNotContainsString("<b>$marker", join(' ', $log));
    }
    finally {
      proc_terminate($process);
      proc_close($process);
      foreach (['index.php', 'requests.txt', 'out.txt', 'err.txt'] as $file) {
        @unlink("$folder/$file");
      }
      @rmdir($folder);
    }
  }
} // class











//