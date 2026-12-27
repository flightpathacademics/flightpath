<?php
/**
 * @file
 * This file contains misc functions for FlightPath
 */



 /**
  * Returns back the "friendly" timezone string if we have one.
  */
function friendly_timezone($str) {

  $arr = array(
                'America/Chicago' => 'Central Time - US & Canada',
                'America/Los_Angeles' => 'Pacific Time - US & Canada',
                'America/New_York' => 'Eastern Time - US & Canada',
                'America/Denver' => 'Mountain Time - US & Canada',
                'America/Phoenix' => 'Arizona Time',
                'America/Anchorage' => 'Alaska Time',
                'America/Adak' => 'Hawaii Time',
                'Pacific/Honolulu' => 'Hawaii Time no DST',
              );


  if (isset($arr[$str])) return $arr[$str];

  return $str;


}









// From https://php.watch/versions/8.2/utf8_encode-utf8_decode-deprecated
// In PHP 8.2, utf8_encode and _decode are deprecated.  This code replicates
// the same functionality as a drop-in replacement.
function fp_utf8_encode(string $s) {
    $s .= $s;
    $len = \strlen($s);

    for ($i = $len >> 1, $j = 0; $i < $len; ++$i, ++$j) {
        switch (true) {
            case $s[$i] < "\x80": $s[$j] = $s[$i]; break;
            case $s[$i] < "\xC0": $s[$j] = "\xC2"; $s[++$j] = $s[$i]; break;
            default: $s[$j] = "\xC3"; $s[++$j] = \chr(\ord($s[$i]) - 64); break;
        }
    }

    return substr($s, 0, $j);
}

/**
 * @see fp_utf8_encode for an explanation of why this function exists.
 */
function fp_utf8_decode(string $string) {
    $s = (string) $string;
    $len = \strlen($s);

    for ($i = 0, $j = 0; $i < $len; ++$i, ++$j) {
        switch ($s[$i] & "\xF0") {
            case "\xC0":
            case "\xD0":
                $c = (\ord($s[$i] & "\x1F") << 6) | \ord($s[++$i] & "\x3F");
                $s[$j] = $c < 256 ? \chr($c) : '?';
                break;

            case "\xF0":
                ++$i;
                // no break

            case "\xE0":
                $s[$j] = '?';
                $i += 2;
                break;

            default:
                $s[$j] = $s[$i];
        }
    }

    return substr($s, 0, $j);
}





// source: Laravel Framework
// (helper functions if we are not running PHP 8.)
// https://github.com/laravel/framework/blob/8.x/src/Illuminate/Support/Str.php
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) {
        return (string)$needle !== '' && strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with($haystack, $needle) {
        return $needle !== '' && substr($haystack, -strlen($needle)) === (string)$needle;
    }
}
if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle) {
        return $needle !== '' && mb_strpos($haystack, $needle) !== false;
    }
}




/**
 * Returns back a FAPI-compatible array of all term codes for the specified years, inclusive
 */
function fp_get_terms_by_year_range($start_year, $end_year, $school_id = 0, $bool_include_term_code_in_description = TRUE) {

  // Let the user select a term for this school (starting at now - $min years, and going out to now + max years)
  $options = array();
  $temp = get_term_structures($school_id);

  for ($year = $start_year; $year <= $end_year; $year++) {
    foreach ($temp as $k => $details) {
      $term_code = $year . $k;

      // Adding year as the first element causes it to separate out the terms by year in the pulldown.  Makes it cleaner.
      $options[$year][$term_code] = "[$term_code] &nbsp;" . get_term_description($term_code, FALSE, $school_id);

      if (!$bool_include_term_code_in_description) {
        $options[$year][$term_code] = get_term_description($term_code, FALSE, $school_id);
      }

    }

  } //for t

  ksort($options);

  return $options;





}



/**
 * Returns an array (suitable for form api) of departments on campus which
 * faculty/staff can be members of.
 */
function fp_get_departments($school_id = 0, $bool_get_all_by_schools = FALSE) {

  $rtn = array();


  $cache_key = md5(serialize(func_get_args()));

  // Get from cache if already loaded once this page load
  if (isset($GLOBALS['fp_cache_departments'][$cache_key])) {
    return $GLOBALS['fp_cache_departments'][$cache_key];
  }


  if (!$bool_get_all_by_schools) {
    $val = variable_get_for_school('departments', '', $school_id);
    $lines = explode("\n", $val);
    foreach ($lines as $line) {
      $line = trim($line);
      if (!$line) continue;

      $temp = explode("~", $line);
      $rtn[trim($temp[0])] = trim($temp[1]);
    }
  }
  else if (module_enabled('schools') && $bool_get_all_by_schools == TRUE) {
    // We should return a multi-dimensional array where the school name is first, followed by dept_code.
    // Ex: $rtn['SCHOOL_ABC']['ENGL'] = "English";
    // We would need to go through all of our schools in a for loop first.
    $schools = schools_get_school_definitions();
    foreach ($schools as $school_id => $throw_away) {
      $school_code = schools_get_school_code_for_id($school_id);

      if ($school_id == 0) $school_code = "- Default -";

      $val = variable_get_for_school('departments', '', $school_id);
      $lines = explode("\n", $val);
      foreach ($lines as $line) {
        $line = trim($line);
        if (!$line) continue;

        $temp = explode("~", $line);
        $rtn[$school_code][trim($temp[0])] = trim($temp[1]);
      }


    }

  }





  $GLOBALS['fp_cache_departments'][$cache_key] = $rtn;  // store in cache

  return $rtn;

}










/**
 * This function will use the "Numeric to Letter Grade" setting in the School settings to
 * translate the given grade (if it is numeric) to a letter grade.  Otherwise, it will return
 * the grade as-is.
 */
function fp_translate_numeric_grade($grade, $school_id = 0) {


  $only_grade = $grade;

  // We may have included MID at the end of our numeric grade, and if so, it's a midterm grade.

  $bool_midterm = FALSE;
  if (strstr($grade, "MID")) {
    $bool_midterm = TRUE;
    $only_grade = trim(str_replace("MID", "", $grade));
  }


  if (!is_numeric($only_grade)) return $grade; // already a letter, return the original grade.


  $translate = array();


  // Get our translation array from globals cache, if there.
  if (isset($GLOBALS['fp_translate_numeric_grade'][$school_id])) {
    $translate = $GLOBALS['fp_translate_numeric_grade'][$school_id];
  }
  else {
    $temp = trim(variable_get_for_school("numeric_to_letter_grades", "", $school_id));
    if ($temp === '') return $grade;

    $temp = explode("\n", $temp);
    foreach ($temp as $line) {
      $line = trim($line);
      if ($line == "") continue;

      $tokens = explode("~", $line);
      $low = trim($tokens[0]);
      $high = trim($tokens[1]);
      $letter = trim($tokens[2]);

      $translate[$low][$high] = $letter;

    } // foreach

    $GLOBALS['fp_translate_numeric_grade'][$school_id] = $translate;
  }


  // Okay, now that we have our "translate" array, we can do that with the grade.
  $grade = floatval($grade);
  foreach ($translate as $low => $details) {
    foreach ($translate[$low] as $high => $letter) {
      if ($grade >= floatval($low) && $grade <= floatval($high)) {
        if ($bool_midterm) $letter .= "MID";
        return $letter;
      }
    }
  }

  // Else, return back the original grade.
  return $grade;
}






/**
 * Re-order the _FILES array for multiple files, to make it easier to work with.  From:
 * http://php.net/manual/en/features.file-upload.multiple.php
 *
 * To use:
 *   $myfiles = fp_re_array_files($_FILES['fieldname'])
 *
 *
 */
function fp_re_array_files($file_post) {

  $file_ary = array();
  $file_count = count($file_post['name']);
  $file_keys = array_keys($file_post);

  for ($i=0; $i<$file_count; $i++) {
      foreach ($file_keys as $key) {
          $file_ary[$i][$key] = $file_post[$key][$i];
      }
  }

  return $file_ary;
}


// From: https://www.php.net/manual/en/function.timezone-offset-get.php
/**
* Returns the offset from the origin timezone to the remote timezone, in seconds, or false if there is an error
*    @param $remote_tz
*    @param $origin_tz
*             If null the servers current timezone is used as the origin.
*    @return int|false
*/
function get_timezone_offset($remote_tz, $origin_tz = null) {
  if($origin_tz === null) {
    if(!is_string($origin_tz = date_default_timezone_get())) {
      return false; // A UTC timestamp was returned -- bail out!
    }
  }
  $origin_dtz = new DateTimeZone($origin_tz);
  $remote_dtz = new DateTimeZone($remote_tz);
  $origin_dt = new DateTime("now", $origin_dtz);
  $remote_dt = new DateTime("now", $remote_dtz);
  $offset = $origin_dtz->getOffset($origin_dt) - $remote_dtz->getOffset($remote_dt);
  return $offset;
}



/**
 *
 * From:  https://stackoverflow.com/questions/1369936/check-to-see-if-a-string-is-serialized
 *
 *
 * Check if a string is serialized
 *
 * This never creates objects, but be careful with what you do next: a string which came from a user should
 * not be given to unserialize() just because this returned TRUE.
 *
 * @param string $string
 *
 * @return bool
 */
function is_serialized_string($string)
{
    if (!is_string($string)) return false;

    return ($string === 'b:0;' || @unserialize($string, array('allowed_classes' => FALSE)) !== false);
}




// From: https://gist.github.com/ryanboswell/cd02add580ddce012469
/**
 * The point of this function is to convert between UTC (what we expect all times to start with.).  If we're coming
 * from the the database or a time() function, it's UTC.  The "end_timezone_string" should be the user's preferred timezone.
 *
 * if end_timezone_string == null, then we will use the user's selected timezone.  If that isn't set, we use they system's.
 *
 * As a convenenience, if the data_format we will get back a formatted date.  Otherwise we'll get back a timestamp.
 */
function convert_time($time_to_convert = 0, $start_timezone_string = "UTC", $end_timezone_string = NULL, $date_format = null ) {

  // We require a start time
  if( empty( $time_to_convert ) ){
    return false;
  }

  if ($end_timezone_string == NULL) {
    $end_timezone_string = fp_get_user_timezone();
  }

  // If the two timezones are different, find the offset
  if( $start_timezone_string != $end_timezone_string ) {
    // Create two timezone objects, one for the start and one for
    // the end
    $dateTimeZoneStart = new DateTimeZone( $start_timezone_string );
    $dateTimeZoneEnd = new DateTimeZone( $end_timezone_string );

    // Create two DateTime objects that will contain the same Unix timestamp, but
    // have different timezones attached to them.
    $dateTimeStart = new DateTime("now", $dateTimeZoneStart );
    $dateTimeEnd = new DateTime("now", $dateTimeZoneEnd );

    // Calculate the UTC offset for the date/time contained in the $dateTimeStart
    // object, but using the timezone rules as defined for the end timezone ($dateTimeEnd)
    $timeOffset = $dateTimeZoneEnd->getOffset($dateTimeStart);

    // If we are converting FROM non-utc TO UTC, then this logic doesn't work!
    // We need to basically grab the reverse logic...
    if ($start_timezone_string != 'UTC' && $end_timezone_string == 'UTC') {
      $x = $dateTimeZoneStart->getOffset($dateTimeEnd);
      $timeOffset = -$x;
    }

  } else {
    // If the timezones are the same, there is no offset
    $timeOffset = 0;
  }

  // Convert the time by the offset
  $converted_time = $time_to_convert + $timeOffset;

  // If we have no given format, just return the time
  if( empty( $date_format ) ) {
    return $converted_time;
  }

  // Convert to the given date format
  return date( $date_format, $converted_time );
}




/**
 * Returns an array of all timezones PHP recognizes.
 * Inspired by code from: https://stackoverflow.com/questions/1727077/generating-a-drop-down-list-of-timezones-with-php
 *
 * This code will return the common US timezones first, followed by the rest of the timezones that PHP is aware of.
 *
 */
function get_timezones($bool_include_offset = FALSE) {

  $timezones = array();

  // These are the common names for the US timezones.
  $us_desc_timezones = array(
    'America/New_York' => 'Eastern',
    'America/Chicago' => 'Central',
    'America/Denver' => 'Mountain',
    'America/Phoenix' => 'Mountain no DST',
    'America/Los_Angeles' => 'Pacific',
    'America/Anchorage' => 'Alaska',
    'America/Adak' => 'Hawaii',
    'Pacific/Honolulu' =>  'Hawaii no DST',
  );


  $us_timezones = array_keys($us_desc_timezones);


  $timezones = DateTimeZone::listIdentifiers(DateTimeZone::ALL);

  // Place the US timezones at the top of the list.
  $timezones = array_merge($us_timezones, $timezones);


  $timezone_offsets = array();
  foreach( $timezones as $timezone )
  {
      $tz = new DateTimeZone($timezone);
      $timezone_offsets[$timezone] = $tz->getOffset(new DateTime);
  }


  $timezone_list = array();
  foreach( $timezone_offsets as $timezone => $offset )
  {
    $offset_prefix = $offset < 0 ? '-' : '+';
    $offset_formatted = gmdate( 'H:i', abs($offset) );

    $pretty_offset = $extra = "";
    if ($bool_include_offset) $pretty_offset = "(UTC$offset_prefix$offset_formatted) ";

    if (isset($us_desc_timezones[$timezone])) {
      $extra = " - (" . $us_desc_timezones[$timezone] . ")";
    }

    $disp_timezone = str_replace("_", " ", $timezone);
    $timezone_list[$timezone] = "$pretty_offset$disp_timezone$extra";
  }

  return $timezone_list;
}




/**
 * This is our custom error handler, which will intercept PHP warnings, notices, etc, and let us
 * display them, log them, etc.
 *
 * See https://www.php.net/manual/en/function.set-error-handler.php
 */
function _fp_error_handler($error_level, $message, $filename, $line, $context = array()) {
  global $user;

  // In case we have not loaded bootstrap.inc yet.
  @define ('WATCHDOG_NOTICE', 5);
  @define ('WATCHDOG_ALERT', 1);
  @define ('WATCHDOG_ERROR', 3);
  @define ('WATCHDOG_DEBUG', 7);

  $PHP_8_0_SUPPRESSED_ERROR = E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR | E_PARSE;
  $er = error_reporting();
  if ($er === 0 || $er === $PHP_8_0_SUPPRESSED_ERROR) { return false;} // suppressed with @-operator  (0 for pre-php8, the variable for 8.0)



  $err_name = _fp_map_php_error_code($error_level);
  if (is_string($err_name) && stristr($err_name, 'notice')) return FALSE; // don't care about Notices.

  $watchdog_type = "php_error";
  $watchdog_severity = WATCHDOG_ERROR;


  if (is_string($err_name) && stristr($err_name, 'warning')) {
    $watchdog_type = "php_warning";
    $watchdog_severity = WATCHDOG_ALERT;
  }

  if (is_string($err_name) && stristr($err_name, 'recoverable error')) {
    $watchdog_type = "php_warning";
    $watchdog_severity = WATCHDOG_ALERT;
  }

  $arr = debug_backtrace(0, 10);  // limit of 10 levels deep so as not to eat up all the memory.

  // The arguments can lead to nearly everything in memory (a student and their entire degree plan, for example), so
  // only keep the beginning of them.
  foreach ($arr as $c => $trace) {
    if (isset($trace['args'])) {
      $items_left = 50;
      $arr[$c]['args'] = _fp_shorten_for_log($trace['args'], $items_left);
    }
  }

  // Before we display or log this backtrace, make sure no passwords are in plain text.
  $arr = _fp_hide_passwords_in_backtrace($arr);

  // fpm() only displays for privileged users

  // We don't want to bother repeating the same message more than once for errors.  The following code
  // will prevent that.

  $errmsg = "$message<br>... ($line) $filename";
  $derr_name = "";
  if (is_string($err_name)) {
    $errmsg = $err_name . ": $message<br>... ($line) $filename";
    $derr_name = $err_name;
  }
  $errmsg_hash = hash('sha256', $errmsg);

  if (!isset($GLOBALS['fp_error_handler__already_shown_error'][$errmsg_hash])) {
    fpm($errmsg);
    fpm($arr);
    $GLOBALS['fp_error_handler__already_shown_error'][$errmsg_hash] = TRUE;
  }
  else {
    return;  // we've already displayed this error message; we can harmlessly return.
  }



  $hostname = php_uname('n') . ' - ' . $GLOBALS['fp_system_settings']['base_url'];

  $user_name = '';
  $uid = 0;
  if (!$user) {
    $user_name = 'Anonymous';
  }
  else {
    $user_name = $user->name;
    $uid = $user->uid;
  }

  $msg = "";
  $msg .= "USER:   $user_name ($uid) \n";
  $msg .= "SERVER:   $hostname \n";
  $msg .= "DATE:     " . format_date(convert_time(time())) . "\n";
  $msg .= "SEVERITY: $derr_name \n";
  $msg .= "--------------------------\n\n";
  $msg .= "$derr_name: $message \n\n";
  $msg .= "... ($line) $filename\n\n";

  $emsg = $msg;   // We don't need the full backtrace for our "email" message.

  $msg .= "Backtrace: <pre>\n";
  $msg .= print_r($arr, TRUE);
  $msg .= "\n\n</pre>";


  // Because we can have EXTREMELY long $msg due to the backtrace, limit it to a reasonable number.
  if (strlen($msg) > 10000) {
    $msg = substr($msg, 0, 10000) . "\n\n\n... truncated to 10,000 characters to save space.  Full length was: " . strlen($msg);
  }

  // _fp_hide_passwords_in_backtrace() does not look inside of objects, so check what they printed, too.
  $msg = _fp_hide_passwords_in_text($msg);

  watchdog($watchdog_type, $msg, array(), $watchdog_severity);

  if (@intval($uid) !== 1) {
    // We are NOT the admin user (user id 1).  (No need to email, since it would appear on screen with the fpm() calls earlier.

    // Should we email someone of php errors?
    $tomail = trim(variable_get("notify_php_error_email_address", ""));

    if ($tomail != "") {
      //fp_mail($tomail, "PHP Error in FlightPath", $msg);

      // We should add this to our "to email" file, which will get emailed to this mail address later on.
      $error_files_dir = fp_get_files_path() . "/private";

      $x = file_put_contents($error_files_dir . '/fp_php_errors_to_email_log.txt', $emsg . "\n------------------------------------------------\n\n", FILE_APPEND);
      if (!$x) {
        watchdog('system', "Unable to write PHP error to email log file", array(), WATCHDOG_ERROR);
      }


    }

  }

} // _fp_error_handler


/**
 * Returns a short copy of a value, which is safe to print even if the original is enormous.
 *
 * Objects are replaced by the name of their class, and long strings are cut off.
 *
 * @param mixed $value
 * @param int $items_left
 *   How many more array items may be copied.  This is shared by all of the arrays inside of $value, so even an array
 *   which contains itself comes to an end.
 *
 * @return mixed
 */
function _fp_shorten_for_log($value, &$items_left) {
  if (is_object($value)) {
    return "--OBJECT: " . get_class($value) . "--";
  }

  if (is_string($value) && strlen($value) > 200) {
    // Do not leave half of an accented character at the end, since the database might refuse it.
    return preg_replace('/[\xC0-\xFF][\x80-\xBF]*$/', '', substr($value, 0, 200)) . "... (" . strlen($value) . " characters)";
  }

  if (!is_array($value)) {
    return $value;
  }

  $rtn = array();
  foreach ($value as $k => $v) {
    if ($items_left < 1) {
      $rtn["..."] = "--" . count($value) . " ITEMS, NOT ALL SHOWN--";
      break;
    }
    $items_left--;
    $rtn[$k] = _fp_shorten_for_log($v, $items_left);
  }

  return $rtn;
}


/**
 * Returns TRUE if a field, setting or property with this name probably holds a password or another secret.
 *
 * @param mixed $name
 *
 * @return bool
 */
function _fp_is_secret_name($name) {
  return (is_string($name) && preg_match(_fp_get_secret_name_pattern(), $name) === 1);
}


/**
 * Returns the regular expression for _fp_is_secret_name().
 *
 * @return string
 */
function _fp_get_secret_name_pattern() {
  return '/passw|passphrase|pwd|secret|private_?key|api_?key|signing_?key|auth_?token|mfa_code/i';
}


/**
 * Returns a copy of a backtrace (from debug_backtrace()) in which passwords have been replaced.
 *
 * @param array $backtrace
 *
 * @return array
 */
function _fp_hide_passwords_in_backtrace($backtrace) {
  foreach ($backtrace as $c => $trace) {
    if (!is_array($trace) || !isset($trace['args']) || !is_array($trace['args'])) {
      continue;
    }

    // For functions such as user_check_password() or ldap_bind(), the password is simply one of the arguments.
    $bool_password_function = (preg_match('/passw|crypt|ldap_auth|ldap_bind/i', (string) ($trace['function'] ?? '')) === 1);

    $args = array();
    foreach ($trace['args'] as $k => $arg) {
      if ($bool_password_function && is_string($arg)) {
        $args[$k] = "--PASSWORD HIDDEN IN LOG--";
      }
      else {
        $args[$k] = _fp_hide_passwords_in_array($arg);
      }
    }
    $backtrace[$c]['args'] = $args;
  }

  return $backtrace;
}


/**
 * Returns a copy of an array in which passwords have been replaced, no matter how many arrays deep they are.
 *
 * The original is never changed, even if parts of it are references (such as a $form_state which is still in use).
 *
 * @param mixed $value
 *   Anything which is not an array is returned as it is.
 * @param int $depth
 *   Only used when this function calls itself.
 *
 * @return mixed
 */
function _fp_hide_passwords_in_array($value, $depth = 0) {
  if (!is_array($value)) {
    return $value;
  }

  // This could be an array which contains itself.
  if ($depth > 15) {
    return "--NOT SHOWN--";
  }

  $rtn = array();
  $bool_changed = FALSE;
  foreach ($value as $k => $v) {
    if (_fp_is_secret_name($k)) {
      $rtn[$k] = "--PASSWORD HIDDEN IN LOG--";
    }
    else {
      $rtn[$k] = _fp_hide_passwords_in_array($v, $depth + 1);
    }

    if ($rtn[$k] !== $v) {
      $bool_changed = TRUE;
    }
  }

  // Some arrays are very large, so do not keep a copy unless we need it.
  if (!$bool_changed) {
    return $value;
  }

  return $rtn;
}


/**
 * Replaces passwords in text which came from print_r().
 *
 * @param string $text
 *
 * @return string
 */
function _fp_hide_passwords_in_text($text) {
  $rtn = preg_replace_callback('/^(\s*\[([^\]\r\n]*)\] => )(?!Array\r?$)(.+)$/m', function ($matches) {
    if (_fp_is_secret_name($matches[2])) {
      return $matches[1] . "--PASSWORD HIDDEN IN LOG--";
    }
    return $matches[0];
  }, $text);

  // If this could not be checked, do not take the chance.
  return is_string($rtn) ? $rtn : "--NOT SHOWN--";
}


/**
 * Handles exceptions and PHP errors which nothing else caught.
 *
 * The details go to the logs.  Visitors only see a general message, unless they may see fpm() messages.
 *
 * See https://www.php.net/manual/en/function.set-exception-handler.php
 *
 * @param Throwable $e
 */
function _fp_exception_handler($e) {
  $details = get_class($e) . ": " . $e->getMessage() . "\n... (" . $e->getLine() . ") " . $e->getFile();

  // List where we were, but leave out the arguments, since they might contain passwords.
  foreach ($e->getTrace() as $c => $trace) {
    $details .= "\n#$c " . ($trace['file'] ?? '[internal]') . " (" . ($trace['line'] ?? '') . "): " . ($trace['class'] ?? '') . ($trace['type'] ?? '') . $trace['function'] . "()";
  }

  // PHP would have written this to the web server's error log, so keep doing that.
  error_log("FlightPath uncaught " . $details);

  if (PHP_SAPI === 'cli') {
    fwrite(STDERR, "Uncaught " . $details . "\n");
  }

  $bool_show_details = FALSE;
  try {
    watchdog('php_error', "Uncaught <pre>" . fp_no_html_xss($details) . "</pre>", array(), WATCHDOG_ERROR);
    $bool_show_details = user_has_permission('view_fpm_debug');
  }
  catch (Throwable $e2) {
    // The database might be what failed.  It is in the server's error log, so there is nothing else to do.
  }

  if (PHP_SAPI === 'cli') {
    // Otherwise the exit code might be 0, and scripts which run on a schedule would look like they had worked.
    exit(255);
  }

  _fp_display_exception_page($details, $bool_show_details);
}


/**
 * Displays the page for _fp_exception_handler().
 *
 * This does not use the theme or the database, since they might be what failed.
 *
 * @param string $details
 * @param bool $bool_show_details
 */
function _fp_display_exception_page($details, $bool_show_details) {
  if (!headers_sent()) {
    http_response_code(500);
    header("Content-Type: text/html; charset=utf-8");
  }

  print "<div class='fp-uncaught-exception'><h2>Sorry, something went wrong.</h2>
          <p>FlightPath could not finish this request.  Please go back and try again.  If this keeps happening, contact your FlightPath administrator.</p>";
  if ($bool_show_details) {
    print "<pre>" . fp_no_html_xss($details) . "</pre>";
  }
  print "</div>";
}




/**
* Map an error code into an Error word
*
* @param int $code
*             - Error code to map
* @return string
*             - String describing the error type
*/
function _fp_map_php_error_code($code) {
    $error = '';
    switch ($code) {
        case E_PARSE:
        case E_ERROR:
        case E_CORE_ERROR:
        case E_COMPILE_ERROR:
        case E_USER_ERROR:
            $error = 'Fatal Error';
            break;
        case E_WARNING:
        case E_USER_WARNING:
        case E_COMPILE_WARNING:
        case E_RECOVERABLE_ERROR:
            $error = 'Warning';
            break;
        case E_NOTICE:
        case E_USER_NOTICE:
            $error = 'Notice';
            break;
        case E_DEPRECATED:
        case E_USER_DEPRECATED:
            $error = 'Deprecated';

            break;
        default :
            break;
    }

    return $error;
}




/**
 * Send an email.  Drop-in replacement for PHP's mail() command,
 * but can use SMTP protocol if enabled.
 *
 * For attachments (only for use in SMTP), the array can be one of two methods:
 *
 * (1)
 *   $arr["full_filename"] => "filename"
 * or
 * (2)
 *   $arr['filename'] = "string that makes up attachment"
 *
 * For method #2, $bool_string_attachment must be set to TRUE.
 *
 * @return bool
 *   TRUE if the mail was handed off for delivery, FALSE if it was not sent (a repeat of the
 *   message just sent, a disabled recipient, or a sending error).
 */
function fp_mail($to, $subject, $msg, $bool_html = FALSE, $attachments = array(), $bool_string_attachment = FALSE) {


  // TODO: In the future, check to see if there are any other modules which invoke a hook to intercept mail.

  // The recipient and subject become mail headers, so they must never contain a line break (which could be
  // used to add headers of its own, such as Bcc).  Values such as the contact form's category reach the subject.
  $to = trim(str_replace(array("\r\n", "\r", "\n"), " ", (string) $to));
  $subject = trim(str_replace(array("\r\n", "\r", "\n"), " ", (string) $subject));

  // The reason we do this md5 check is so that we don't try to send identical emails over and over.  This can happen if we are trying
  // to email regarding the mysql server being down, and when we try to do a "watchdog", which has to use the mysql server,
  // we try to send ANOTHER error, then we are right back here and try to send ANOTHER email, etc, etc.
  $md5_check = md5($to . $subject . $msg . time());
  if (isset($_SESSION['fp_mail_last_sent_md5'])) {
    if ($_SESSION['fp_mail_last_sent_md5'] == $md5_check) {
      return FALSE;
    }
  }
  $_SESSION['fp_mail_last_sent_md5'] = $md5_check;


  watchdog('fp_mail', t("Sending mail to @to, subject: @subject.  Last sent md5: @md5", array("@to" => $to, "@subject" => $subject, "@md5" => $md5_check)), array(), WATCHDOG_DEBUG);

  // Before actually sending an email, make sure IF the recipient belongs a user, then that user is not "disabled".
  $res = db_query("SELECT * FROM users
                    WHERE email = ?
                    ORDER BY is_disabled
                    LIMIT 1", array(strtolower(trim($to))));
  $cur = db_fetch_array($res);
  if ($cur) {
    if (intval($cur['is_disabled']) === 1) {
      watchdog('fp_mail_not_send', "NOT sending to @to, user is marked as is_disabled in users table.", array('@to' => $to), WATCHDOG_DEBUG);
      return FALSE;
    }
  }



  if (module_enabled('smtp')) {
    return (smtp_mail($to, $subject, $msg, $bool_html, $attachments, $bool_string_attachment) === TRUE);
  }
  else {

    $headers = array();
    if ($bool_html) {
      // To send HTML mail, the Content-type header must be set
      $headers[] = 'MIME-Version: 1.0';
      $headers[] = 'Content-type: text/html; charset=iso-8859-1';
    }

    return (mail($to, $subject, $msg, implode("\r\n", $headers)) === TRUE);
  }



} // fp_mail




/**
 * Returns the component of the page's path.
 *
 * When viewing a page at the path "admin/structure/types", for example, arg(0) returns "admin", arg(1) returns "structure", and arg(2) returns "types".
 *
 */
function arg($index) {

  $q = $_REQUEST["q"] ?? '';
  $temp = explode("/", $q);

  $rtn = trim($temp[$index] ?? '');

  return $rtn;

}



/**
 * This function gets the simple contents of a URL, whether http or https.
 *
 * @param string $url
 * @param array $options
 *   See fp_http_request().  If the URL was entered by a user, use "public_only".
 *
 * @return string|false
 */
function fp_url_get_contents($url, $options = array()) {

  /*
  $ch = curl_init();

  curl_setopt( $ch, CURLOPT_AUTOREFERER, TRUE );
  curl_setopt( $ch, CURLOPT_HEADER, 0 );
  curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1 );
  curl_setopt( $ch, CURLOPT_URL, $url );
  curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, TRUE );

  $data = curl_exec( $ch );
  curl_close( $ch );

  return $data;
  */

  // Make use of the superior fp_http_request instead.

  $res = fp_http_request($url, array(), 'GET', NULL, 3, 30.0, $options);
  if (is_object($res) && isset($res->data)) {
    return $res->data;
  }

  return FALSE;

}



/**
 * This function is borrowed from Backdrop version 1.x.  We use it to convert the $data (which is in the form of an assoc
 * array of keys and values) into an HTTP query string.
 *
 *
 * @param array $data
 * @param string $parent
 * @return string
 */
function fp_http_build_query(array $data, $parent = '') {
  $params = array();

  foreach ($data as $key => $value) {
    $key = $parent ? $parent . rawurlencode('[' . $key . ']') : rawurlencode($key);

    // For better readability of paths in query strings, we decode slashes.
    $key = str_replace('%2F', '/', $key);

    // Recurse into children.
    if (is_array($value)) {
      $params[] = fp_http_build_query($value, $key);
    }
    // If a query parameter value is NULL, only append its key.
    elseif (!isset($value)) {
      $params[] = $key;
    }
    else {
      // For better readability of paths in query strings, we decode slashes.
      $params[] = $key . '=' . str_replace('%2F', '/', rawurlencode($value));
    }
  }

  return implode('&', $params);
}




/**
 * Returns TRUE if this is the IP address of something on the public internet.
 *
 * Returns FALSE for this server itself, private networks, and addresses with a special purpose.
 *
 * @param string $ip
 *   IPv4 or IPv6.
 *
 * @return bool
 */
function fp_is_public_ip_address($ip) {
  if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
    return FALSE;
  }

  if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
    // PHP does not consider these to be private or reserved: networks within internet providers and cloud
    // hosts, protocol assignments, network testing, and multicast.
    foreach (array('100.64.0.0' => 10, '192.0.0.0' => 24, '198.18.0.0' => 15, '224.0.0.0' => 4) as $network => $bits) {
      if ((ip2long($ip) >> (32 - $bits)) === (ip2long($network) >> (32 - $bits))) {
        return FALSE;
      }
    }
    return TRUE;
  }

  // For IPv6, only addresses which begin with 2000 to 3fff are used on the internet.  Of those, the ones which
  // begin with 2002: or 2001:0: can have any IPv4 address within them.
  $parts = array_values(unpack('n8', inet_pton($ip)));
  if ($parts[0] < 0x2000 || $parts[0] > 0x3fff || $parts[0] === 0x2002) {
    return FALSE;
  }

  return !($parts[0] === 0x2001 && $parts[1] === 0);
}


/**
 * Looks up the IP address of a host, but only returns it if it is on the public internet.
 *
 * To be sure, connect to the address this returns.  If the host were looked up a second time, the answer
 * might be different.
 *
 * @param string $host
 *   Ex: "calendar.example.com".  An IP address is fine, too.
 * @param array $allowed_hosts
 *   Hosts which are trusted, even if they are on a private network.
 *
 * @return string|false
 *   FALSE if the host was not found, or is not on the public internet.
 */
function fp_get_public_ip_address_for_host($host, $allowed_hosts = array()) {
  $host = strtolower(trim((string) $host, " []."));
  if ($host === "") {
    return FALSE;
  }

  $addresses = array();
  if (filter_var($host, FILTER_VALIDATE_IP)) {
    $addresses[] = $host;
  }
  else {
    $found = @gethostbynamel($host);
    if (is_array($found)) {
      $addresses = $found;
    }
    else if (function_exists('dns_get_record')) {
      // Perhaps it only has an IPv6 address.
      $records = @dns_get_record($host, DNS_AAAA);
      if (is_array($records)) {
        foreach ($records as $record) {
          $addresses[] = $record['ipv6'] ?? "";
        }
      }
    }
  }

  $bool_trusted = in_array($host, $allowed_hosts, TRUE);
  foreach ($addresses as $ip) {
    if (fp_is_public_ip_address($ip) || ($bool_trusted && filter_var($ip, FILTER_VALIDATE_IP))) {
      return $ip;
    }
  }

  return FALSE;
}


/**
 * Opens a connection to an IP address we already looked up.  Used by fp_http_request().
 *
 * @param string $ip
 * @param string $host
 *   The name of the host, which its https certificate must be for.
 * @param int $port
 * @param bool $bool_https
 * @param float $timeout
 * @param int|null $errno
 *   This and $errstr are set to what went wrong, if we could not connect.
 * @param string|null $errstr
 *
 * @return resource|false
 */
function _fp_http_connect_to_ip_address($ip, $host, $port, $bool_https, $timeout, &$errno, &$errstr) {
  if (strpos($ip, ":") !== FALSE) {
    $ip = "[$ip]";  // IPv6
  }

  $protocol = "tcp";
  if ($bool_https) {
    $protocol = "ssl";
  }

  $context = stream_context_create(array('ssl' => array('peer_name' => $host)));

  return @stream_socket_client("$protocol://$ip:$port", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
}


/**
 * Send a request through the Internet and return the result as an object.
 *
 * This is a modified copy of the Drupal 6 function drupal_http_request(),
 * taken from here: http://api.drupal.org/api/drupal/includes!common.inc/function/drupal_http_request/6
 *
 * @param string $url
 * @param array $headers
 * @param string $method
 * @param mixed $data
 * @param int $retry
 *   How many redirects to follow.
 * @param float $timeout
 * @param array $options
 *   - "public_only": Set to TRUE if a user entered the URL.  Then we only connect to addresses on the public
 *     internet (this includes redirects), so the user cannot reach this server or others on its network.
 *   - "allowed_hosts": With "public_only", an array of hosts to allow even if they are on a private network.
 *
 * @return object
 */
function fp_http_request($url, $headers = array(), $method = 'GET', $data = NULL, $retry = 3, $timeout = 30.0, $options = array()) {
  global $db_prefix;

  $result = new stdClass();
  $errno = $errstr = '';

  // If we are trying to POST something, make sure content-type header is set.
  if ($method == 'POST' && !isset($headers['Content-Type']) && !isset($headers['Content-type']) && !isset($headers['content-type'])) {
    $headers['Content-type'] = "application/x-www-form-urlencoded";
  }


  // Parse the URL and make sure we can handle the schema.
  $uri = parse_url($url);

  if ($uri == FALSE) {
    $result->error = 'unable to parse URL';
    $result->code = -1001;
    return $result;
  }

  if (!isset($uri['scheme'])) {
    $result->error = 'missing schema';
    $result->code = -1002;
    return $result;
  }

  // Are we only allowed to connect to the public internet?
  $public_ip = "";
  if (!empty($options['public_only'])) {
    $public_ip = fp_get_public_ip_address_for_host($uri['host'] ?? "", $options['allowed_hosts'] ?? array());
    if ($public_ip === FALSE) {
      $result->error = 'address not found, or not on the public internet';
      $result->code = -1004;
      watchdog("http_request", "fp_http_request refused.  The address was not found, or is not on the public internet.  Host: @host",
                array('@host' => fp_no_html_xss($uri['host'] ?? "")), WATCHDOG_ERROR);
      return $result;
    }
  }

  timer_start(__FUNCTION__);

  switch ($uri['scheme']) {
    case 'http':
    case 'feed':
      $port = isset($uri['port']) ? $uri['port'] : 80;
      $host = $uri['host'] . ($port != 80 ? ':' . $port : '');
      if ($public_ip) {
        $fp = _fp_http_connect_to_ip_address($public_ip, $uri['host'], $port, FALSE, $timeout, $errno, $errstr);
      }
      else {
        $fp = @fsockopen($uri['host'], $port, $errno, $errstr, $timeout);
      }
      break;
    case 'https':
      // Note: Only works for PHP 4.3 compiled with OpenSSL.
      $port = isset($uri['port']) ? $uri['port'] : 443;
      $host = $uri['host'] . ($port != 443 ? ':' . $port : '');
      if ($public_ip) {
        $fp = _fp_http_connect_to_ip_address($public_ip, $uri['host'], $port, TRUE, $timeout, $errno, $errstr);
      }
      else {
        $fp = @fsockopen('ssl://' . $uri['host'], $port, $errno, $errstr, $timeout);
      }
      break;
    default:
      $result->error = 'invalid schema ' . $uri['scheme'];
      $result->code = -1003;
      return $result;
  }

  // Make sure the socket opened properly.
  if (!$fp) {
    // When a network error occurs, we use a negative number so it does not
    // clash with the HTTP status codes.
    $result->code = -$errno;
    $result->error = trim($errstr);

    // Log that this failed.  A user may have entered the URL, so escape it for the log viewer.
    watchdog("http_request", "fp_http_request failed!  Request URL: @url, Method: @method,
                              Error code: @ec, Error msg: @em", array('@ec' => $errno, '@em' => $errstr, '@url' => fp_no_html_xss($url), '@method' => $method), WATCHDOG_ERROR);

    return $result;
  }

  // Construct the path to act on.
  $path = isset($uri['path']) ? $uri['path'] : '/';
  if (isset($uri['query'])) {
    $path .= '?' . $uri['query'];
  }

  // Create HTTP request.
  $defaults = array(
    // RFC 2616: "non-standard ports MUST, default ports MAY be included".
    // We don't add the port to prevent from breaking rewrite rules checking the
    // host that do not take into account the port number.
    'Host' => "Host: $host",
    'User-Agent' => 'User-Agent: FlightPath (+https://flightpathacademics.com/)',
  );

  // Only add Content-Length if we actually have any content or if it is a POST
  // or PUT request. Some non-standard servers get confused by Content-Length in
  // at least HEAD/GET requests, and Squid always requires Content-Length in
  // POST/PUT requests.

  // Convert $data to a query string, if it's an array.
  if (is_array($data)) {
    $data = fp_http_build_query($data);
  }


  $content_length = 0;
  if ($data) {
    $content_length = strlen($data);
  }
  if ($content_length > 0 || $method == 'POST' || $method == 'PUT' || $method == 'DELETE') {
    $defaults['Content-Length'] = 'Content-Length: ' . $content_length;
  }

  // If the server url has a user then attempt to use basic authentication
  if (isset($uri['user'])) {
    $defaults['Authorization'] = 'Authorization: Basic ' . base64_encode($uri['user'] . (!empty($uri['pass']) ? ":" . $uri['pass'] : ''));
  }

  foreach ($headers as $header => $value) {
    $defaults[$header] = $header . ': ' . $value;
  }

  $request = $method . ' ' . $path . " HTTP/1.0\r\n";
  $request .= implode("\r\n", $defaults);
  $request .= "\r\n\r\n";
  $request .= $data;

  // Leave out the headers and the body, since they can contain passwords or tokens, and results are often logged.
  $result->request = $method . ' ' . strtok($path, '?');

  // Calculate how much time is left of the original timeout value.
  $time_left = $timeout - timer_read(__FUNCTION__) / 1000;
  if ($time_left > 0) {
    stream_set_timeout($fp, floor($time_left), floor(1000000 * fmod($time_left, 1)));
    fwrite($fp, $request);
  }

  // Fetch response.
  $response = '';
  while (!feof($fp)) {
    // Calculate how much time is left of the original timeout value.
    $time_left = $timeout - timer_read(__FUNCTION__) / 1000;
    if ($time_left <= 0) {
      $result->code = HTTP_REQUEST_TIMEOUT;
      $result->error = 'request timed out';
      return $result;
    }
    stream_set_timeout($fp, floor($time_left), floor(1000000 * fmod($time_left, 1)));
    $chunk = fread($fp, 1024);
    $response .= $chunk;
  }
  fclose($fp);

  // Parse response headers from the response body.
  // Be tolerant of malformed HTTP responses that separate header and body with
  // \n\n or \r\r instead of \r\n\r\n.  See http://drupal.org/node/183435
  list($split, $result->data) = preg_split("/\r\n\r\n|\n\n|\r\r/", $response, 2);
  $split = preg_split("/\r\n|\n|\r/", $split);

  list($protocol, $code, $status_message) = explode(' ', trim(array_shift($split)), 3);
  $result->protocol = $protocol;
  $result->status_message = $status_message;

  $result->headers = array();

  // Parse headers.
  while ($line = trim((string) array_shift($split))) {
    list($header, $value) = explode(':', $line, 2);
    if (isset($result->headers[$header]) && $header == 'Set-Cookie') {
      // RFC 2109: the Set-Cookie response header comprises the token Set-
      // Cookie:, followed by a comma-separated list of one or more cookies.
      $result->headers[$header] .= ',' . trim($value);
    }
    else {
      $result->headers[$header] = trim($value);
    }
  }

  $responses = array(
    100 => 'Continue',
    101 => 'Switching Protocols',
    200 => 'OK',
    201 => 'Created',
    202 => 'Accepted',
    203 => 'Non-Authoritative Information',
    204 => 'No Content',
    205 => 'Reset Content',
    206 => 'Partial Content',
    300 => 'Multiple Choices',
    301 => 'Moved Permanently',
    302 => 'Found',
    303 => 'See Other',
    304 => 'Not Modified',
    305 => 'Use Proxy',
    307 => 'Temporary Redirect',
    400 => 'Bad Request',
    401 => 'Unauthorized',
    402 => 'Payment Required',
    403 => 'Forbidden',
    404 => 'Not Found',
    405 => 'Method Not Allowed',
    406 => 'Not Acceptable',
    407 => 'Proxy Authentication Required',
    408 => 'Request Time-out',
    409 => 'Conflict',
    410 => 'Gone',
    411 => 'Length Required',
    412 => 'Precondition Failed',
    413 => 'Request Entity Too Large',
    414 => 'Request-URI Too Large',
    415 => 'Unsupported Media Type',
    416 => 'Requested range not satisfiable',
    417 => 'Expectation Failed',
    500 => 'Internal Server Error',
    501 => 'Not Implemented',
    502 => 'Bad Gateway',
    503 => 'Service Unavailable',
    504 => 'Gateway Time-out',
    505 => 'HTTP Version not supported',
  );
  // RFC 2616 states that all unknown HTTP codes must be treated the same as the
  // base code in their class.
  if (!isset($responses[$code])) {
    $code = floor(intval($code) / 100) * 100;
  }

  switch ($code) {
    case 200: // OK
    case 304: // Not modified
      break;
    case 301: // Moved permanently
    case 302: // Moved temporarily
    case 307: // Moved temporarily
      // Could be Location or location.  Which is annoying!
      $location = $result->headers['location'] ?? NULL;
      if (!$location) {
        $location = $result->headers['Location'] ?? NULL;
      }
      $timeout -= timer_read(__FUNCTION__) / 1000;
      if ($timeout <= 0) {
        $result->code = HTTP_REQUEST_TIMEOUT;
        $result->error = 'request timed out';
      }
      elseif ($retry) {
        $result = fp_http_request($location, $headers, $method, $data, --$retry, $timeout, $options);
        $result->redirect_code = $result->code;
      }
      $result->redirect_url = $location;

      break;
    default:
      $result->error = $status_message;
  }

  $result->code = $code;

  return $result;
}


/**
 * Begin a microtime timer for later use.
 */
function timer_start($name) {
  global $timers;

  list($usec, $sec) = explode(' ', microtime());
  $timers[$name]['start'] = (float) $usec + (float) $sec;
  $timers[$name]['count'] = isset($timers[$name]['count']) ? ++$timers[$name]['count'] : 1;
}

/**
 * Works with the timer_start() function to return how long
 * it has been since the start.
 */
function timer_read($name) {
  global $timers;

  if (isset($timers[$name]['start'])) {
    list($usec, $sec) = explode(' ', microtime());
    $stop = (float) $usec + (float) $sec;
    $diff = round(($stop - $timers[$name]['start']) * 1000, 2);

    if (isset($timers[$name]['time'])) {
      $diff += $timers[$name]['time'];
    }
    return $diff;
  }
}


/**
 * Returns a random string of length len.
 */
function fp_get_random_string($len = 7, $alpha = TRUE, $numeric = TRUE, $symbols = FALSE) {

  $base = "";
  if ($alpha) {
    $base .= "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ";
  }
  if ($numeric) {
    $base .= "12345678901234567890";
  }
  if ($symbols) {
    $base .= "!@#$%^&*()_+!@#$%^&*()-=";
  }

  $str = "";
  for ($t = 0; $t < $len; $t++) {
    $base = str_shuffle($base);
    $str .= $base[0];
  }

  return $str;

}



/**
 * Call all modules which implement hook_clear_cache
 */
function fp_clear_cache() {
  // Find modules which implement hook_clear_cache
  $modules = modules_implement_hook("clear_cache");
  foreach ($modules as $module) {
    call_user_func($module . '_clear_cache');
  }
}







/**
Remove any possiblilty of a malicious attacker trying to inject
nonsense.
From:  https://paragonie.com/blog/2015/06/preventing-xss-vulnerabilities-in-php-everything-you-need-know
*/
function fp_no_html_xss($string) {
  // ENT_SUBSTITUTE means one badly encoded character (ex: in the name of an emailed file) is replaced, instead
  // of the entire string coming back blank.
  return htmlentities((string) $string, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}


/**
 * Returns an id with everything removed which does not belong in one, so that it is safe to use in a page's
 * HTML or Javascript.
 *
 * Use this for ids which come from the URL.  It allows for ids which are not simply numbers.  For example, a
 * group_id may look like 123_456, and a semester_num may be negative.
 *
 * @param mixed $id
 *
 * @return string
 */
function fp_clean_id($id) {
  if (!is_scalar($id)) return '';

  return preg_replace('/[^a-zA-Z0-9_.\-]/', '', (string) $id);
}


/**
 * Returns TRUE if this is a complete https:// address, which is safe to use as a link or an image.
 *
 * @param string $url
 *
 * @return bool
 */
function fp_is_https_url($url) {
  if (!is_string($url)) return FALSE;

  // No spaces, quotes, or other characters which are not allowed in an address.
  if (!preg_match('@^https://[^\s<>"\'\\\\`]+$@iD', $url)) return FALSE;

  return ((string) parse_url($url, PHP_URL_HOST) !== '');
}


/**
 * Returns the path only if it is a page within FlightPath, otherwise the default path.
 *
 * Use this for a path which may have come from the browser, before sending the user to it (or linking to it).
 * It only accepts simple paths, like "stats/reports/some-report".  A query, if there is one, must be kept
 * separately.
 *
 * @param string $path
 * @param string $default_path
 *   What to return if $path is not a page within FlightPath.
 *
 * @return string
 *
 * @see fp_goto()
 */
function fp_get_internal_path($path, $default_path = "<front>") {
  $path = is_string($path) ? trim($path) : '';

  if ($path == "<front>") return $path;

  // This leaves out other websites (http://, or //), as well as anything which could break out of a link.
  if (!preg_match('@^[a-zA-Z0-9_\-]+(/[a-zA-Z0-9_\-]+)*$@D', $path)) {
    return $default_path;
  }

  return $path;
}


/**
 * Checks the address of a website which may display FlightPath in an iframe, and returns it in the format
 * needed by fp_get_frame_ancestors_header().
 *
 * An address is http:// or https://, a domain name, and optionally a port number.  The domain may begin with "*."
 * to mean all of its subdomains.  Ex:  https://portal.example.edu, https://portal.example.edu:8443, https://*.example.edu
 *
 * @param string $address
 *
 * @return string|bool
 *   The address, in lowercase and without a trailing slash.  Returns FALSE if it is not valid.
 */
function fp_get_iframe_site_address($address) {
  if (!is_string($address)) {
    return FALSE;
  }

  $address = strtolower(trim($address));

  // Only letters, numbers, dashes, and periods are allowed in the domain.  This goes into an HTTP header, where characters
  // like spaces, semicolons, and line breaks have special meaning.
  $label = '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?';
  if (!preg_match("~^(https?://)(\\*\\.)?($label(?:\\.$label)*)(?::([0-9]{1,5}))?/?$~D", $address, $matches)) {
    return FALSE;
  }

  $protocol = $matches[1];
  $wildcard = $matches[2];
  $domain = $matches[3];
  $port = $matches[4] ?? '';

  // Do not allow a wildcard for an entire top-level domain.  Ex: https://*.edu
  if ($wildcard != '' && strpos($domain, '.') === FALSE) {
    return FALSE;
  }

  if ($port != '') {
    if (intval($port) < 1 || intval($port) > 65535) {
      return FALSE;
    }
    $port = ':' . intval($port);
  }

  return $protocol . $wildcard . $domain . $port;
}


/**
 * Returns the HTTP header which tells the browser which websites may display FlightPath in an iframe.
 *
 * FlightPath itself is always allowed, since our popup dialogs are iframes.
 *
 * @param array $allowed_sites
 *   Addresses of other websites to allow.  Any which are not valid are skipped.  This normally comes from
 *   $system_settings["iframe_allowed_sites"], in settings.php.
 *
 * @return string
 */
function fp_get_frame_ancestors_header($allowed_sites = array()) {
  $sources = array("'self'");

  foreach ((array) $allowed_sites as $site) {
    $address = fp_get_iframe_site_address($site);
    if ($address && !in_array($address, $sources)) {
      $sources[] = $address;
    }
  }

  return "Content-Security-Policy: frame-ancestors " . join(" ", $sources);
}




// From: https://gist.github.com/hubgit/1322324
function repair_html($html){
  // hide DOM parsing errors
  libxml_use_internal_errors(true);
  libxml_clear_errors();

  // load the possibly malformed HTML into a DOMDocument
  $dom = new DOMDocument();
  $dom->recover = true;
  $rnd = mt_rand(9, 9999) . time();  // just in case we have something else with ID "repair"
  $dom->loadHTML('<?xml encoding="UTF-8"><body id="repair' . $rnd . '">' . $html . '</body>'); // input UTF-8

  // copy the document content into a new document
  $doc = new DOMDocument();
  foreach ($dom->getElementById('repair' . $rnd)->childNodes as $child) {
    $doc->appendChild($doc->importNode($child, true));
  }

  // output the new document as HTML
  $doc->encoding = 'UTF-8'; // output UTF-8
  $doc->formatOutput = false;
  return trim($doc->saveHTML());
}



/**
 * Convenience function for @see filter_markup($str, "plain")
 */
function filter_plain($str, $bool_trim = TRUE) {
  $x = filter_markup($str, "plain");
  if ($bool_trim) {
    $x = trim($x ?? '');
  }
  return $x;
}



/**
 * Filter string with possible HTML, allowing only certain tags, and removing dangerous attributes.
 *
 * $type can be:
 *    - "plain" - No HTML tags are allowed. Safest.
 *    - "basic" - Only certain tags allowed, no attributes. Safest. New lines are converted to HTML break tags.
 *    - "full" - All HTML is allowed through.
 *
 */
function filter_markup($str, $type = "basic") {

  if (!$str) return $str;

  if (!is_string($str)) {
    return $str;
  }

  if ($type == 'plain') {
    $str = strip_tags($str);
    return $str;
  }

  // If we are here, we're doing something with HTML...


  // Fix mismatched HTML (without adding new tags).
  $str = repair_html($str);

  if ($type == "basic") {

    // To reduce extra newlines, remove any newline which is at the END of an existing <br> tag.
    $str = str_ireplace("<br>\n", "<br>", $str);
    $str = str_ireplace("<br />\n", "<br>", $str);

    $allowed_tags = array('a', 'em', 'strong', 'cite',
                          'blockquote', 'code', 'ul', 'ol', 'li',
                          'dl', 'dt', 'dd', 'span', 'div',
                          'b', 'i', 'u', 'br', 'p', 'table', 'tr',
                          'td', 'th', 'tbody', );

    $str = filter_xss($str, $allowed_tags);


    $str = trim($str);

  }

  if ($type == "full") {

    // Essentially, do nothing. All HTML is allowed through.

  }



  return $str;

}


/**
 * When receiving certain input from the user, filter out potential trouble characters
 * @param $type   This is the type of input we are expecting. For example, the default is "major_code", which means
 *                the input should exclude any characters not normally found in a major_code.
 */
function filter_untrusted_input($string, $type = 'major_code') {

  if (!$string) $string = '';

  if ($type == 'major_code') {
    $string = filter_xss($string, array());

    $string = str_replace('"', '', $string);
    $string = str_replace("'", '', $string);
    $string = str_replace("(", '', $string);
    $string = str_replace(")", '', $string);
    $string = str_replace("#", '', $string);
    $string = str_replace("=", '', $string);
    $string = str_replace(" ", '', $string);
    $string = str_replace(";", '', $string);

  }

  return $string;
} // filter_untrusted_input


/**
 * This function is taken almost directly from Drupal 7's core code.  It is used to help us filter out
 * dangerous HTML which the user might type.
 * From the D7 documentation:
 *
 * Filters HTML to prevent cross-site-scripting (XSS) vulnerabilities.
 * Based on kses by Ulf Harnhammar, see http://sourceforge.net/projects/kses. For examples of various XSS attacks, see: http://ha.ckers.org/xss.html.
 * This code does four things:
 *     Removes characters and constructs that can trick browsers.
 *     Makes sure all HTML entities are well-formed.
 *     Makes sure all HTML tags and attributes are well-formed.
 *     Makes sure no HTML tags contain URLs with a disallowed protocol (e.g. javascript:).
 *
 */
function filter_xss($string, $allowed_tags = array('a', 'em', 'strong', 'cite', 'blockquote', 'code', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'span', 'div')) {
  // Only operate on valid UTF-8 strings. This is necessary to prevent cross
  // site scripting issues on Internet Explorer 6.
  if (!fp_validate_utf8($string)) {
    return '';
  }
  // Store the text format.
  filter_xss_split($allowed_tags, TRUE);
  // Remove NULL characters (ignored by some browsers).
  $string = str_replace(chr(0), '', $string);
  // Remove Netscape 4 JS entities.
  $string = preg_replace('%&\s*\{[^}]*(\}\s*;?|$)%', '', $string);



  // Defuse all HTML entities.
  $string = str_replace('&', '&amp;', $string);
  // Change back only well-formed entities in our whitelist:
  // Decimal numeric entities.
  $string = preg_replace('/&amp;#([0-9]+;)/', '&#\1', $string);
  // Hexadecimal numeric entities.
  $string = preg_replace('/&amp;#[Xx]0*((?:[0-9A-Fa-f]{2})+;)/', '&#x\1', $string);
  // Named entities.
  $string = preg_replace('/&amp;([A-Za-z][A-Za-z0-9]*;)/', '&\1', $string);


  return preg_replace_callback('%
    (
    <(?=[^a-zA-Z!/])  # a lone <
    |                 # or
    <!--.*?-->        # a comment
    |                 # or
    <[^>]*(>|$)       # a string that starts with a <, up until the > or the end of the string
    |                 # or
    >                 # just a >
    )%x', 'filter_xss_split', $string);

}

/**
 * Like the filter_xss function, this is taken from D7's
 * _filter_xss_split function
 */
function filter_xss_split($m, $store = FALSE) {
  static $allowed_html;

  if ($store) {
    $allowed_html = array_flip($m);
    return;
  }

  $string = $m[1];

  if (substr($string, 0, 1) != '<') {
    // We matched a lone ">" character.
    return '&gt;';
  }
  elseif (strlen($string) == 1) {
    // We matched a lone "<" character.
    return '&lt;';
  }

  if (!preg_match('%^<\s*(/\s*)?([a-zA-Z0-9]+)([^>]*)>?|(<!--.*?-->)$%', $string, $matches)) {
    // Seriously malformed.
    return '';
  }

  $slash = trim($matches[1]);
  $elem = &$matches[2];
  $attrlist = &$matches[3];
  $comment = &$matches[4];

  if ($comment) {
    $elem = '!--';
  }

  if (!isset($allowed_html[strtolower($elem)])) {
    // Disallowed HTML element.
    return '';
  }

  if ($comment) {
    return $comment;
  }

  if ($slash != '') {
    return "</$elem>";
  }

  // Is there a closing XHTML slash at the end of the attributes?
  $attrlist = preg_replace('%(\s?)/\s*$%', '\1', $attrlist, -1, $count);
  $xhtml_slash = $count ? ' /' : '';

  // Clean up attributes.
  $attr2 = implode(' ', filter_xss_attributes($attrlist));
  $attr2 = preg_replace('/[<>]/', '', $attr2);
  $attr2 = strlen($attr2) ? ' ' . $attr2 : '';

  return "<$elem$attr2$xhtml_slash>";
}

function filter_xss_attributes($attr) {
  $attrarr = array();
  $mode = 0;
  $attrname = '';
  $skip = FALSE;
  while (strlen($attr) != 0) {
    // Was the last operation successful?
    $working = 0;

    switch ($mode) {
      case 0:
        // Attribute name, href for instance.
        if (preg_match('/^([-a-zA-Z]+)/', $attr, $match)) {
          $attrname = strtolower($match[1]);
          $skip = ($attrname == 'style' || substr($attrname, 0, 2) == 'on');
          $working = $mode = 1;
          $attr = preg_replace('/^[-a-zA-Z]+/', '', $attr);
        }
        break;

      case 1:
        // Equals sign or valueless ("selected").
        if (preg_match('/^\s*=\s*/', $attr)) {
          $working = 1;
          $mode = 2;
          $attr = preg_replace('/^\s*=\s*/', '', $attr);
          break;
        }

        if (preg_match('/^\s+/', $attr)) {
          $working = 1;
          $mode = 0;
          if (!$skip) {
            $attrarr[] = $attrname;
          }
          $attr = preg_replace('/^\s+/', '', $attr);
        }
        break;

      case 2:
        // Attribute value, a URL after href= for instance.
        if (preg_match('/^"([^"]*)"(\s+|$)/', $attr, $match)) {
          $thisval = filter_xss_bad_protocol($match[1]);

          if (!$skip) {
            $attrarr[] = "$attrname=\"$thisval\"";
          }
          $working = 1;
          $mode = 0;
          $attr = preg_replace('/^"[^"]*"(\s+|$)/', '', $attr);
          break;
        }

        if (preg_match("/^'([^']*)'(\s+|$)/", $attr, $match)) {
          $thisval = filter_xss_bad_protocol($match[1]);

          if (!$skip) {
            $attrarr[] = "$attrname='$thisval'";
          }
          $working = 1;
          $mode = 0;
          $attr = preg_replace("/^'[^']*'(\s+|$)/", '', $attr);
          break;
        }

        if (preg_match("%^([^\s\"']+)(\s+|$)%", $attr, $match)) {
          $thisval = filter_xss_bad_protocol($match[1]);

          if (!$skip) {
            $attrarr[] = "$attrname=\"$thisval\"";
          }
          $working = 1;
          $mode = 0;
          $attr = preg_replace("%^[^\s\"']+(\s+|$)%", '', $attr);
        }
        break;
    }

    if ($working == 0) {
      // Not well formed; remove and try again.
      $attr = preg_replace('/
        ^
        (
        "[^"]*("|$)     # - a string that starts with a double quote, up until the next double quote or the end of the string
        |               # or
        \'[^\']*(\'|$)| # - a string that starts with a quote, up until the next quote or the end of the string
        |               # or
        \S              # - a non-whitespace character
        )*              # any number of the above three
        \s*             # any number of whitespaces
        /x', '', $attr);
      $mode = 0;
    }
  }

  // The attribute list ends with a valueless attribute like "selected".
  if ($mode == 1 && !$skip) {
    $attrarr[] = $attrname;
  }
  return $attrarr;
}

function filter_xss_bad_protocol($string) {
  // Get the plain text representation of the attribute value (i.e. its meaning).
  $string = html_entity_decode($string, ENT_QUOTES, 'UTF-8');
  return htmlspecialchars(fp_strip_dangerous_protocols($string), ENT_QUOTES, 'UTF-8');
}

function fp_strip_dangerous_protocols($uri) {
  static $allowed_protocols;

  if (!isset($allowed_protocols)) {
    $allowed_protocols = array_flip(array('ftp', 'http', 'https', 'irc', 'mailto', 'news', 'nntp', 'rtsp', 'sftp', 'ssh', 'tel', 'telnet', 'webcal'));
  }

  // Iteratively remove any invalid protocol found.
  do {
    $before = $uri;
    $colonpos = strpos($uri, ':');
    if ($colonpos > 0) {
      // We found a colon, possibly a protocol. Verify.
      $protocol = substr($uri, 0, $colonpos);
      // If a colon is preceded by a slash, question mark or hash, it cannot
      // possibly be part of the URL scheme. This must be a relative URL, which
      // inherits the (safe) protocol of the base document.
      if (preg_match('![/?#]!', $protocol)) {
        break;
      }
      // Check if this is a disallowed protocol. Per RFC2616, section 3.2.3
      // (URI Comparison) scheme comparison must be case-insensitive.
      if (!isset($allowed_protocols[strtolower($protocol)])) {
        $uri = substr($uri, $colonpos + 1);
      }
    }
  } while ($before != $uri);

  return $uri;
}


function fp_validate_utf8($text) {
  if (strlen($text) == 0) {
    return TRUE;
  }
  // With the PCRE_UTF8 modifier 'u', preg_match() fails silently on strings
  // containing invalid UTF-8 byte sequences. It does not reject character
  // codes above U+10FFFF (represented by 4 or more octets), though.
  return (preg_match('/^./us', $text) == 1);
}

/**
 * Simple function to convert a string into a machine-readable string.
 *
 * Useful for making possibly unsafe text work as an array index, a CSS class, etc.  Replaces
 * "bad" characters, or characters which might not be allowed for variables, for example,
 * into underscores (_).
 *
 * @param string $str
 * @return string
 */
function fp_get_machine_readable($str) {
 if (!$str) return (string) $str;
 return preg_replace('@[^a-zA-Z0-9_]+@', '_', $str);
}


/////////////////////////////////////////////////////////////////////

/**
 * Return back an assoc array of our set degree classifications, separated by "level"
 */
function fp_get_degree_classifications() {
  $rtn = array();

  // Level 1
  $temp = explode("\n", variable_get("degree_classifications_level_1", "MAJOR ~ Major"));
  foreach ($temp as $line) {
    $temp2 = explode("~", $line);
    $machine_name = trim($temp2[0] ?? '');
    $title = trim($temp2[1] ?? '');
    if ($machine_name != "") {
      $rtn["levels"][1][$machine_name] = $title;
      $rtn["machine_names"][$machine_name] = $title;
      $rtn["machine_name_to_level_num"][$machine_name] = 1;
    }
  }

  // Level 2
  $temp = explode("\n", variable_get("degree_classifications_level_2", "MINOR ~ Minor"));
  foreach ($temp as $line) {
    $temp2 = explode("~", $line);
    $machine_name = fp_trim(@$temp2[0]);
    $title = fp_trim(@$temp2[1]);
    if ($machine_name != "") {
      $rtn["levels"][2][$machine_name] = $title;
      $rtn["machine_names"][$machine_name] = $title;
      $rtn["machine_name_to_level_num"][$machine_name] = 2;
    }
  }


  // Level 3
  $temp = explode("\n", variable_get("degree_classifications_level_3", "CONC ~ Concentration"));
  foreach ($temp as $line) {
    $temp2 = explode("~", $line);
    $machine_name = fp_trim(@$temp2[0]);
    $title = fp_trim(@$temp2[1]);
    if ($machine_name != "") {
      $rtn["levels"][3][$machine_name] = $title;
      $rtn["machine_names"][$machine_name] = $title;
      $rtn["machine_name_to_level_num"][$machine_name] = 3;
    }
  }



  return $rtn;
}


/**
 * Returns back an assoc array for the supplied code.  Looks like:
 * $arr["level_num"] = number
 * $arr["title"] = the title
 *
 *
 */
function fp_get_degree_classification_details($degree_class = "MAJOR", $bool_return_class_code_as_title_if_not_found = TRUE) {
  $rtn = array();

  if ($bool_return_class_code_as_title_if_not_found) {
    // Use the degree_class as title for default, if we can't find it otherwise.
    $rtn["level_num"] = 0;
    $rtn["title"] = $degree_class;
    $rtn["degree_class"] = $degree_class;
  }

  $degree_classifications = fp_get_degree_classifications();
  foreach ($degree_classifications["levels"] as $num => $details) {
    if (isset($details[$degree_class])) {
      $rtn["level_num"] = intval($num);
      $rtn["title"] = $details[$degree_class];
      $rtn["degree_class"] = $degree_class;
      break;
    }
  }


  return $rtn;
}



/**
 * Return an array version of the term_code_structure field from the admin settings
 *
 */
function get_term_structures($school_id = 0) {
  $rtn = array();

  $temp = trim(variable_get_for_school("term_code_structure", "", $school_id));
  if ($temp == '') return array();  // return an empty array, as this isn't filled out yet.

  $structures = explode("\n", $temp);

  foreach ($structures as $structure) {
    $tokens = explode(",", $structure);
    $term_def = trim($tokens[0] ?? '');

    // Get rid of the replacement pattern.
    // Looks like:  [Y4]40.  We want the 40.
    // Simply explode on "]"
    $temp = explode("]", $term_def);

    $term_suffix = trim($temp[1] ?? '');

    $rtn[$term_suffix] = array(
      "term_suffix" => $term_suffix,
      "term_def" => $term_def,
      "short" => trim($tokens[1] ?? ''),
      "full" => trim($tokens[2] ?? ''),
      "abbr" => trim($tokens[3] ?? ''),
      "disp_adjust" => trim($tokens[4] ?? ''),
    );

  }


  return $rtn;
}


/**
 * Returns back an array of all the available requirement types (by code) that
 * have been defined.
 *
 */
function fp_get_requirement_types($school_id) {
  $rtn = array();

  if (isset($GLOBALS['fp_temp_cache']['fp_get_requirement_types'][$school_id])) {
    return $GLOBALS['fp_temp_cache']['fp_get_requirement_types'][$school_id];
  }


  $temp = explode("\n", variable_get_for_school("requirement_types", "g ~ General Requirements\nc ~ Core Requirements\ne ~ Electives\nm ~ Major Requirements\ns ~ Supporting Requirements\nx ~ Additional Requirements", $school_id));
  foreach ($temp as $line) {
    $line = trim($line);
    if ($line == "") continue;

    $temp = explode("~", $line);
    $code = trim(strtolower($temp[0]));
    $desc = trim($temp[1]);

    $rtn[$code] = $desc;

  }

  // Make sure that code 'x' is set.
  if (!isset($rtn["x"])) {
    $rtn["x"] = t("Additional Requirements");
  }

  // Make sure code 'e' for Electives is set.
  if (!isset($rtn["e"])) {
    $rtn["e"] = t("Electives");
  }

  // Make sure code 'm' is set, for Major Requirements, our default type.
  if (!isset($rtn["m"])) {
    $rtn["m"] = t("Major Requirements");
  }

  $GLOBALS['fp_temp_cache']['fp_get_requirement_types'][$school_id] = $rtn;

  return $rtn;

}


/**
 * This function provides a pass-thru to $d = new DegreePlan(args).
 * However, it allows for quick caching look-up, so it should be used when possible instead of $x = new DegreePlan.
 */
function fp_load_degree($degree_id = "", ?DatabaseHandler $db = NULL, $bool_load_minimal = false, $array_significant_courses = false, $bool_use_draft = false) {

  // Create a "cache key" based on the arguments, so we can look this degree up faster later.
  $cache_key = md5(serialize(func_get_args()));
  //fpm("degree_id: $degree_id . cache key:" . $cache_key . "+++++++++++++");
  if (isset($GLOBALS['fp_temp_cache']['fp_load_degree'][$cache_key])) {
    $degree = $GLOBALS['fp_temp_cache']['fp_load_degree'][$cache_key];
    //fpm(" ...  returning cache");
    return $degree;
  }

  $degree = new DegreePlan($degree_id, $db, $bool_load_minimal, $array_significant_courses, $bool_use_draft);

  // Save to our cache
  $GLOBALS['fp_temp_cache']['fp_load_degree'][$cache_key] = $degree;

  return $degree;

}




/**
 * If this function is called, it will override any other page tabs
 * which might be getting constructed.  This lets the programmer,
 * at run-time, completely control what tabs are at the top of the page.
 */
function fp_set_page_tabs($tab_array) {
  $GLOBALS["fp_set_page_tabs"] = $tab_array;
}

/**
 * Allows the programmer to define subtabs at the top of the page.
 *
 * @param array $tab_array
 */
function fp_set_page_sub_tabs($tab_array) {
  $GLOBALS["fp_set_page_sub_tabs"] = $tab_array;
}





/**
 * Convenience function to set the basic advising breadcrumbs
 */
function fp_set_standard_advising_breadcrumbs() {
  global $screen, $current_student_cwid;

  // Let's set our breadcrumbs
  $db = get_global_database_handler();
  $crumbs = array();
  $crumbs[] = array(
    'text' => 'Students',
    'path' => 'student-search',
  );
  $crumbs[] = array(
    'text' => $db->get_student_name($current_student_cwid) . " ($current_student_cwid)",
    'path' => 'student-profile',
    'query' => "current_student_cwid=$current_student_cwid",
  );
  fp_set_breadcrumbs($crumbs);
}




/**
 * Set our breadcrumbs array.
 *
 * We expect the array to look like this:
 * [0]['text'] = "Alerts";
 * [0]['path'] = "my/alerts";
 * [0]['query'] (optional)
 * [0]['attributes']  (optional.  Used exactly as in the l() function.  @see l() )
 *
 * [1] .... etc.
 * @see fp_render_breadcrumbs();
 *
 *
 * Here is a practical example of how to call this function:
 *
 *    $crumbs = array();
 *    $crumbs[] = array(
 *      'text' => 'Alerts',
 *      'path' => 'alerts',
 *    );
 *
 *    fp_set_breadcrumbs($crumbs);
 *
 */
function fp_set_breadcrumbs($arr = array()) {
  $GLOBALS['fp_breadcrumbs'] = $arr;
}

/**
 * Allows the programmer to set the title of the page, overwriting any default title.
 *
 * @param string $title
 */
function fp_set_title($title) {
  $GLOBALS["fp_set_title"] = $title;
  if ($title == "") {
    fp_show_title(FALSE);  // No title to show!
  }
  else {
    fp_show_title(TRUE);  // If we are calling this function, we clearly want to display the title.
  }
}

/**
 * Add a CSS class to the body tag of the page.  Useful for themeing later on.
 *
 * @param String $class
 */
function fp_add_body_class($class) {

  // Let's sanitize the "class" to make sure it doesn't contain any trouble characters.
  $class = str_replace("'", '', $class);
  $class = str_replace('"', '', $class);
  $class = str_replace('(', '', $class);
  $class = str_replace(')', '', $class);
  $class = str_replace(';', '', $class);
  $class = str_replace('.', '', $class);
  $class = str_replace('<', '', $class);
  $class = str_replace('>', '', $class);
  $class = str_replace('/', '', $class);
  $class = str_replace('\\', '', $class);
  $class = str_replace('#', '', $class);
  $class = str_replace('&', '', $class);

  @$GLOBALS["fp_add_body_classes"] .= " " . $class;
}


/**
 * Returns back the site's "token", a secret random value.
 * It is used primarily with forms, to ensure against cross-site forgeries.
 * The site's token gets saved to the variables table, for later use.  The idea
 * is that every installation of FlightPath has a unique, unguessable token.
 * It must never be sent off-site.
 */
function fp_token() {
  $site_token = variable_get("site_token", "");
  if ($site_token == "") {
    // Use a cryptographically secure source, so the token cannot be guessed.
    $site_token = bin2hex(random_bytes(32));
    variable_set("site_token", $site_token);
  }

  return $site_token;

}


/**
 * Returns a CSRF token for an action, tied to the current user's session.
 *
 * Works like Backdrop's backdrop_get_token().  Each user (session) gets a different
 * token for the same $value, so a token one user can see is useless to anyone else.
 * The token stops working when the session ends.
 *
 * @param string $value
 *   A name for the action being protected, ex: "comments/delete-comment".
 *
 * @return string
 *   A 64-character hexadecimal token.
 */
function fp_get_token($value = "") {
  return hash_hmac("sha256", (string) $value, session_id() . fp_token());
}


/**
 * Adds the message which tells the user that the link they clicked, or the form they submitted, could not
 * be verified (its token belonged to a session which has ended), and that they should try again.
 *
 * Use it wherever a token turns out to be missing or invalid, instead of stopping the page.
 * The action must not be performed.  The message is only shown once per page.
 *
 * @see fp_token_is_valid()
 * @see fp_reload_page_after_invalid_token()
 */
function fp_add_expired_token_message() {
  fp_add_message(t("You were idle on this page for too long, so for your security the page had to be reloaded.
                    Please try your action again."), "warning", TRUE);
}


/**
 * Call this when a link's or a form's token is missing or invalid, instead of performing its action.
 *
 * The usual cause is harmless: the user left a page open until their session ended, logged in again, and
 * then clicked a link or submitted a form on the old page, whose token belongs to the old session.  So we
 * tell the user what happened, and send them back to the page they were on (see
 * menu_get_invalid_token_redirect()), where the same link or form now has a current token.
 *
 * Like fp_goto(), this does not return.  The caller should log the problem first, if it wants to.
 *
 * @param string $fallback_path
 *   Where to go if we cannot tell which page they came from.  Never use a page which performs an action.
 * @param string $fallback_query
 *   The query for $fallback_path, if any.
 */
function fp_reload_page_after_invalid_token($fallback_path = "<front>", $fallback_query = "") {
  fp_add_expired_token_message();

  $redirect = menu_get_invalid_token_redirect($fallback_path, $fallback_query);
  fp_goto($redirect["path"], $redirect["query"]);
}


/**
 * Returns the page on this site which the browser says it came from (its Referer header), as an
 * internal path and query variables.
 *
 * Because it is never an outside address, it is safe to redirect to with fp_goto().
 *
 * @return array|bool
 *   An array with "path" (ex: "admin-tools/admin") and "vars" (the query string as an array, without "q"),
 *   or FALSE if there is no Referer, or it is not a page on this site.
 */
function fp_get_internal_referer() {

  $referer = (string) ($_SERVER["HTTP_REFERER"] ?? "");
  $base_url = rtrim((string) ($GLOBALS["fp_system_settings"]["base_url"] ?? ""), "/");

  if ($referer == "" || $base_url == "" || strpos($referer, $base_url . "/") !== 0) {
    return FALSE;
  }

  $rest = substr($referer, strlen($base_url) + 1);

  // Remove any #fragment.
  $hash_pos = strpos($rest, "#");
  if ($hash_pos !== FALSE) {
    $rest = substr($rest, 0, $hash_pos);
  }

  $path = $rest;
  $query = "";
  $question_pos = strpos($rest, "?");
  if ($question_pos !== FALSE) {
    $path = substr($rest, 0, $question_pos);
    $query = substr($rest, $question_pos + 1);
  }

  $vars = array();
  parse_str($query, $vars);

  // Without clean URLs, the path is in the "q" query value.
  if ($path == "" || $path == "index.php") {
    $path = "";
    if (isset($vars["q"]) && is_string($vars["q"])) {
      $path = $vars["q"];
    }
  }
  unset($vars["q"]);

  // We only ever return an internal path.
  if ($path == "" || strpos($path, "://") !== FALSE || substr($path, 0, 1) == "/") {
    return FALSE;
  }

  return array(
    "path" => $path,
    "vars" => $vars,
  );
}


/**
 * Returns TRUE if $token is the valid token for $value in the current session.
 *
 * @param mixed $token
 *   The token submitted by the browser.
 * @param string $value
 *   The same action name that was given to fp_get_token().
 *
 * @return bool
 */
function fp_token_is_valid($token, $value = "") {
  if (!is_string($token) || $token === "") {
    return FALSE;
  }

  return hash_equals(fp_get_token($value), $token);
}



/**
 * Returns an encrypted string which carries the current session_id in a URL (as fp_session_str).
 *
 * This is used when a user leaves FlightPath and returns from another site (SAML, Zoom, Teams), where
 * the browser might not send the session cookie.  index.php uses fp_get_session_id_from_str() to
 * resume the session.
 *
 * The string contains the session_id, the user's IP address, and an expiration time, encrypted and
 * authenticated with AES-256-GCM, using a key derived from the site token.  This means the session_id
 * is never visible in the URL, the string cannot be forged or altered, and it stops working after
 * 10 minutes or from a different IP address.  Create it just before sending the user away (not when
 * a page with a link is displayed), so the 10 minutes cover only the trip to the other site.  The result only contains the characters A-Z, a-z, 0-9,
 * "-" and "_", so it is safe in a URL without further encoding.
 *
 * If this page load was itself resumed from an fp_session_str, the same string is returned, since
 * some services (such as Zoom) require the redirect URL to be identical in every step.
 *
 * @return string
 *   The encrypted string, or an empty string if there is no session.
 */
function fp_get_session_str() {
  $session_id = session_id();
  if ($session_id == "") {
    return "";
  }

  // Return the string this page load was resumed from (set in index.php), as long as it still belongs to this session.
  if (isset($GLOBALS["fp_session_str_received"]) && fp_get_session_id_from_str($GLOBALS["fp_session_str_received"]) === $session_id) {
    return $GLOBALS["fp_session_str_received"];
  }

  // The string will be valid for 10 minutes, enough time to sign in at the other site.
  $expires = time() + 600;

  return fp_session_str_encrypt($session_id, fp_session_str_get_ip(), $expires);
}


/**
 * This will validate the session str (@see fp_get_session_str()) and return back either FALSE
 * or the session_id.
 *
 * The string is refused if it cannot be decrypted (including any string altered or not created
 * by this site, and strings in the old unencrypted format), if it has expired, or if the user's IP
 * address is not the one it was created for.
 *
 * NOTE: This is called from index.php before bootstrap.inc.  includes/db.inc and settings.php must
 * already be loaded, since the key is derived from the site token in the variables table.
 *
 * @param string $str
 *   The string from fp_get_session_str().
 *
 * @return string|false
 *   The session_id, or FALSE.
 */
function fp_get_session_id_from_str($str) {
  $data = fp_session_str_decrypt($str);
  if ($data === FALSE) {
    return FALSE;
  }

  if ($data["expires"] < time()) {
    return FALSE;
  }

  if ($data["ip"] !== fp_session_str_get_ip()) {
    return FALSE;
  }

  // PHP session ids only contain these characters.
  if (!preg_match('/^[A-Za-z0-9,-]{1,256}$/', $data["session_id"])) {
    return FALSE;
  }

  return $data["session_id"];
}


/**
 * Returns the user's IP address, as recorded in fp_session_str values.
 *
 * @return string
 */
function fp_session_str_get_ip() {
  $ip = $_SERVER["REMOTE_ADDR"] ?? "";
  if (!is_string($ip) || $ip == "") {
    $ip = "000";
  }

  return $ip;
}


/**
 * Returns the binary key used to encrypt fp_session_str values.
 *
 * It is derived from the site token, so it is unique to this site and is never the site token itself.
 *
 * @return string
 *   A 32-byte binary key.
 */
function fp_session_str_get_key() {
  return hash_hmac("sha256", "fp_session_str", fp_token(), TRUE);
}


/**
 * Returns TRUE if this server can encrypt fp_session_str values.
 *
 * This needs PHP's OpenSSL extension with the AES-256-GCM cipher.  Without it, fp_get_session_str()
 * returns an empty string and incoming strings are refused, so users cannot return from SAML, Zoom
 * or Teams.  Checked by the installer and reported on the system status page.
 *
 * @return bool
 */
function fp_session_str_encryption_available() {
  if (!function_exists("openssl_encrypt") || !function_exists("openssl_get_cipher_methods")) {
    return FALSE;
  }

  return in_array("aes-256-gcm", array_map("strtolower", openssl_get_cipher_methods()));
}


/**
 * Encrypts a session_id, IP address and expiration time into a URL-safe string.
 *
 * Used by fp_get_session_str().  The format is base64url(iv . tag . ciphertext) using AES-256-GCM,
 * which also authenticates the iv and contents, so any change to the string is detected.
 *
 * @param string $session_id
 * @param string $ip
 * @param int $expires
 *   Unix timestamp after which the string is no longer accepted.
 *
 * @return string
 *   The encrypted string, or an empty string if encryption is unavailable.
 */
function fp_session_str_encrypt($session_id, $ip, $expires) {
  if (!function_exists("openssl_encrypt")) {
    return "";
  }

  $iv = random_bytes(12);
  $tag = "";
  $plaintext = intval($expires) . "|" . $ip . "|" . $session_id;

  $ciphertext = openssl_encrypt($plaintext, "aes-256-gcm", fp_session_str_get_key(), OPENSSL_RAW_DATA, $iv, $tag, "fp_session_str", 16);
  if ($ciphertext === FALSE) {
    return "";
  }

  return rtrim(strtr(base64_encode($iv . $tag . $ciphertext), "+/", "-_"), "=");
}


/**
 * Decrypts a string made by fp_session_str_encrypt().
 *
 * This only decrypts.  fp_get_session_id_from_str() checks the expiration and IP address.
 *
 * @param mixed $str
 *
 * @return array|false
 *   An array with keys "expires", "ip" and "session_id", or FALSE if the string is malformed, was
 *   altered, or was not made with this site's key.
 */
function fp_session_str_decrypt($str) {
  if (!is_string($str) || $str === "" || strlen($str) > 1000 || !preg_match('/^[A-Za-z0-9_-]+$/', $str)) {
    return FALSE;
  }

  if (!function_exists("openssl_decrypt")) {
    return FALSE;
  }

  // Convert from base64url back to standard base64, restoring the padding.
  $base64 = strtr($str, "-_", "+/");
  $base64 .= str_repeat("=", (4 - strlen($base64) % 4) % 4);
  $raw = base64_decode($base64, TRUE);

  // 12 bytes of iv, 16 bytes of tag, and at least one byte of ciphertext.
  if ($raw === FALSE || strlen($raw) < 29) {
    return FALSE;
  }

  $iv = substr($raw, 0, 12);
  $tag = substr($raw, 12, 16);
  $ciphertext = substr($raw, 28);

  $plaintext = openssl_decrypt($ciphertext, "aes-256-gcm", fp_session_str_get_key(), OPENSSL_RAW_DATA, $iv, $tag, "fp_session_str");
  if ($plaintext === FALSE) {
    return FALSE;
  }

  $parts = explode("|", $plaintext, 3);
  if (count($parts) != 3) {
    return FALSE;
  }

  return array(
    "expires" => intval($parts[0]),
    "ip" => $parts[1],
    "session_id" => $parts[2],
  );
}


/**
 * Simple function that adds spaces after commas in CSV strings.  Makes them easier to read.
 */
function fp_space_csv($str) {
  $str = str_replace(",", ", ", $str);
  // Get rid of double spaces we might have introduced.
  $str = str_replace(",  ", ", ", $str);
  $str = str_replace(",  ", ", ", $str);
  $str = str_replace(",  ", ", ", $str);


  $str = trim($str);
  return $str;
}


/**
 * Simple function to split a basic CSV string, trim all elements, then return
 * the resulting array.
 */
function csv_to_array($csv_string) {
  $temp = explode(",", $csv_string);
  $temp = array_map("trim", $temp);
  return $temp;
}


/**
 * Splits a basic csv but returns an array suitable for the form_api, retuns assoc array.
 */
function csv_to_form_api_array($csv_string, $delimeter = ",") {
  $rtn = array();
  $temp = explode($delimeter, $csv_string);
  foreach ($temp as $line) {
    $line = trim($line);
    if (!$line) continue;

    $key = strtolower(fp_get_machine_readable($line));
    $rtn[$key] = $line;

  }

  return $rtn;

}


/**
 * Similar to @see csv_to_form_api_array(), this function
 * takes a multi-line string like this:
 *   key1 ~ Value One
 *   key2 ~ Value Two
 * And returns an assoc array suitable for the form_api.
 */
function csv_multiline_to_form_api_array($csv_string, $delim = '~') {
  $rtn = [];

  foreach (explode("\n", trim($csv_string)) as $line) {
    [$key, $value] = array_map('trim', explode($delim, $line, 2));

    $key = strtolower(fp_get_machine_readable($key));

    $rtn[$key] = $value;

  }

  return $rtn;
}




/**
 * From https://www.php.net/manual/en/function.str-getcsv.php#117692
 */
function csv_multiline_to_array($csv_str, $bool_keep_header_row = TRUE) {
  $csv = array_map('str_getcsv', explode("\n", trim($csv_str)));
  array_walk($csv, function(&$a) use ($csv) {
    if (count($a) == count($csv[0])) {
      $a = array_combine($csv[0], $a);
    }
    else {
      fpm("Warning: issue converting multiline CSV to an array within FlightPath.  Not the same number of elements.");
      return NULL;
    }
  });
  if (!$bool_keep_header_row) {
    array_shift($csv); # remove column header
  }

  return $csv;

}


/**
 * Add a "message" to the top of the screen.  Useful for short messages like "You have been logged out"
 * or "Form submitted successfully."
 *
 * @param String $msg
 *          This is the string message itself.
 * @param String $type
 *          The "type" of message.  This string is added as a CSS class to the message, for theming later.
 *          Examples: "status", "warning", "error"
 * @param boolean $bool_no_repeat
 *          Boolean.  Should the message show more than once per page view?  Set to TRUE if it should NOT.
 */
function fp_add_message($msg, $type = "status", $bool_no_repeat = FALSE) {

  $md5 = md5($type . $msg);

  if ($bool_no_repeat && isset($_SESSION["fp_messages"]) && is_array($_SESSION["fp_messages"])) {
    // Make sure this message isn't already in the session.
    foreach($_SESSION["fp_messages"] as $s) {
      if ($s["md5"] == $md5) return;
    }
  }


  $_SESSION["fp_messages"][] = array("type" => $type, "msg" => $msg, "md5" => $md5);
}


/*
  Does the string end with the provided needed?
*/
function fp_str_ends_with ($haystack, $needle) {
    return substr_compare($haystack, $needle, -strlen($needle)) === 0;
}



/**
 * Add an extra CSS file to the page with this function.
 * Ex:    fp_add_css(fp_get_module_path("admin") . '/css/admin.css');
 *
 * @param String $path_to_css
 */
function fp_add_css($path_to_css) {

  // Init if needed
  if (!isset($GLOBALS['fp_extra_css'])) $GLOBALS['fp_extra_css'] = array();


  if (!in_array($path_to_css, $GLOBALS['fp_extra_css'])) {
    $GLOBALS["fp_extra_css"][] = $path_to_css;
  }
}



/**
 * Add extra javascript to the page.
 *
 * - type = file... $js is expected to be the path to a javascript file.
 * - type = setting... $js is expected to be an associative array of settings.
 *            For example:  array("my_path" => "blah", "my_color" => "red").
 *            They will be available in javascript in the object FlightPath like so:
 *              FlightPath.settings.my_color;
 *
 * Ex: fp_add_js(fp_get_module_path("admin") . '/js/admin.js');
 *
 * @see fp_add_css()
 *
 */
function fp_add_js($js, $type = "file") {

  // Init if needed
  if (!isset($GLOBALS['fp_extra_js'])) $GLOBALS['fp_extra_js'] = array();


  if ($type == "file") {
    if (!in_array($js, $GLOBALS['fp_extra_js'])) {
      $GLOBALS["fp_extra_js"][] = $js;
    }
  }

  if ($type == "setting") {
    if (!isset($GLOBALS["fp_extra_js_settings"])) $GLOBALS["fp_extra_js_settings"] = array();

    // Instead of using array_merge_recursive, this guarantees that keys are not re-used.
    foreach ($js as $key => $val) {
      $GLOBALS["fp_extra_js_settings"][$key] = $val;
    }


  }

}


/**
 * This function will create a string from a 1 dimensional assoc array.
 * Ex:   arr = array("pet" => "dog", "name" => "Rex")
 *      will return:    pet_S-dog,name_S-Rex    under the default settings.
 *
 * The separator is meant to be a string extremely unlikely to be used in the key or values.
 *
 * Use the fp_explode_assoc function to piece it back together.
 * @see fp_explode_assoc
 */
function fp_join_assoc($arr, $glue = ",", $assign_sep = "_S-") {
  $rtn = "";

  foreach ($arr as $key => $val) {
    $rtn .= $key . $assign_sep . $val . $glue;
  }

  // Should be an extra glue character at the end we need to trim off.
  $rtn = rtrim($rtn, $glue);

  return $rtn;
}

/**
 * Takes a string (created by fp_join_assoc()) and re-creates the 1 dimensional assoc array.
 *
 * The separator is meant to be a string extremely unlikely to be used in the key or values.
 *
 * @see fp_join_assoc()
 */
function fp_explode_assoc($string, $delim = ",", $assign_sep = "_S-") {
  $rtn = array();

  $temp = explode($delim, $string);
  foreach($temp as $line) {
    $line = trim($line);
    if ($line == "") continue;

    $temp2 = explode($assign_sep, $line);
    if (is_numeric($temp2[1])) {
      $temp2[1] = $temp2[1] * 1;  // if its numeric anyway, make it have a numeric type.
    }

    $rtn[$temp2[0]] = $temp2[1];

  }

  return $rtn;
}



/**
 * Return the filepath to the module
 *
 * @param string $module
 * @param bool $bool_include_file_system_path
 * @param bool $bool_include_base_path
 * @return string
 */
function fp_get_module_path($module, $bool_include_file_system_path = FALSE, $bool_include_base_path = TRUE) {

  $p = menu_get_module_path($module, $bool_include_file_system_path);

  if ($bool_include_file_system_path == FALSE && $bool_include_base_path == TRUE) {
    $p = base_path() . "/" . $p;
  }

  return $p;
}



/**
 * Convenience function to return the /files system path.  Does NOT end with a trailing slash.
 *
 */
function fp_get_files_path() {
  $p = $GLOBALS["fp_system_settings"]["file_system_path"] . "/custom/files";

  return $p;
}


/**
 * Convenience function to return the temporary directory path. Does NOT end with a trailing slash.
 * Ex:  /tmp
 */
function fp_get_tmp_path() {
  return variable_get("tmp_path", "/tmp");
}



/**
 * Simply returns TRUE or FALSE if the user is a student.  (has the is_student == 1
 *
 * If account is null, the global user will be used.
 */
function fp_user_is_student($account = null) {
  global $user;
  if ($account == NULL) {
    $account = $user;
  }

  return (bool)$account->is_student;

}




/**
 * Simply returns the module's row from the modules table, if it exists.
 *
 * @param string $module
 */
function fp_get_module_details($module) {

  // Special case if we are looking up flightpath itself
  if ($module == "flightpath") {
    $rtn = array(
      "info" => array("name" => t("FlightPath (Core)")),
      "version" => FLIGHTPATH_VERSION,
    );
    return $rtn;
  }

  $res = db_query("SELECT * FROM modules WHERE name = '?' ", $module);
  $cur = db_fetch_array($res);
  if ($test = unserialize($cur["info"])) {
    $cur["info"] = $test;
  }

  return $cur;
}



/**
 * This function will facilitate translations by using hook_translate()
 *
 * Allows variable replacements.  Use like this:
 * t("@name's blob", array("@name" => "Richard"));
 * or simply
 * t("My blob");  if you don't need replacements.
 *
 * Not implimented yet.
 */
function t($str, $vars = array()) {

  $langcode = $GLOBALS["fp_system_settings"]["language"] ?? 'en';

  // First, change $str if any other modules implement hook_translate().
  invoke_hook("translate", array(&$str, $langcode, $vars));  // str is passed by ref, so no return needed.

  if (is_array($vars) && count($vars) > 0) {
    foreach ($vars as $var => $val) {

      // If var begins with %, it means we want to italicize the val.
      if (strstr($var, "%")) {
        $val = "<em>$val</em>";
      }

      if ($val === NULL || $val === FALSE) $val = "";  // change to empty string for PHP 8x

      $str = str_replace($var, $val, $str);
    }
  }

  return $str;
}


/**
 * Provides translation functionality when database is not available.
 *
 * TODO: Not implemented yet
 */
function st($str, $vars = array()) {
  // Not implemented yet.  For now, just replicate t().
  if (is_array($vars) && count($vars) > 0) {
    foreach ($vars as $var => $val) {

      // If var begins with %, it means we want to italicize the val.
      if (strstr($var, "%")) {
        $val = "<em>$val</em>";
      }

      $str = str_replace($var, $val, $str);
    }
  }

  return $str;
}

/**
 * Shortcut for getting the base_url variable from the global system settings.
 */
function base_url() {
  $p = $GLOBALS["fp_system_settings"]["base_url"];

  return $p;
}

/**
 * Shortcut for getting the base_path variable from the global system settings.
 */
function base_path() {
  $p = $GLOBALS["fp_system_settings"]["base_path"];

  // the base_path setting isn't set, so just use '.', meaning, start
  // at the currect directory by default.
  if ($p == "") {
    $p = ".";
  }

  // if our base_path is simply "/" (meaning, we are hosted on a bare domain), then we should
  // actually return nothing, so as not to cause errors with other systems.
  if ($p == "/") {
    $p = "";
  }

  return $p;
}


/**
 * Convert a term code into a description.  Ex: 20095 = Spring of 2009.
 */
function get_term_description($term_code, $bool_abbreviate = FALSE, $school_id = 0) {
    // Describe the term in plain english, for displays.
    // Ex:  "Fall of 2002."
    $rtn = "";

    if (!$term_code) $term_code = '';

    // If already in our GLOBALS cache, then just return that.
    if (isset($GLOBALS['fp_cache_get_term_description'][$term_code][intval($bool_abbreviate)][$school_id])) {
      return $GLOBALS['fp_cache_get_term_description'][$term_code][intval($bool_abbreviate)][$school_id];
    }


    // See if any modules would like to act on the term_code before we proceed.
    invoke_hook("alter_term_code_prior_to_description", array(&$term_code, &$bool_abbreviate, $school_id));


    if (strstr($term_code, "1111")) {
      return "(data unavailable at this time)";
    }

    $year4 = intval(trim(substr($term_code, 0, 4)));
    $year2 = intval(trim(substr($term_code, 2, 2)));
    $ss = trim(substr($term_code, 4, strlen($term_code) - 4));

    $year4p1 = $year4 + 1;
    $year4m1 = $year4 - 1;

    // left-pad these with 0's if needed.
    $year2p1 = @fp_number_pad($year2 + 1, 2);
    $year2m1 = @fp_number_pad($year2 - 1, 2);

    // Let's look at the term_code_structure setting and attempt to match
    // what we have been supplied.
    // We expect this structure to look something like:
    // [Y4]60, Spring, Spring of [Y4], Spr '[Y2]
    // [Y4]40, Fall, Fall of [Y4-1], Fall '[Y2-1]

    $temp = @variable_get_for_school("term_code_structure", '', $school_id);
    $structures = explode("\n", $temp);

    foreach ($structures as $structure) {
      // Perform the necessary replacement patterns on the structure.
      $structure = str_replace("[Y4]", $year4, $structure);
      $structure = str_replace("[Y2]", $year2, $structure);
      $structure = str_replace("[Y4-1]", $year4m1, $structure);
      $structure = str_replace("[Y2-1]", $year2m1, $structure);
      $structure = str_replace("[Y4+1]", $year4p1, $structure);
      $structure = str_replace("[Y2+1]", $year2p1, $structure);

      // Now, break up the structure to make it easier to work with.
      $tokens = explode(",", $structure);
      $term_def = @trim($tokens[0]);
      $full_description = @trim($tokens[2]);
      $abbr_description = @trim($tokens[3]);

      // Does our term_code match the termDef?
      if ($term_def == $term_code) {
        if ($bool_abbreviate) {
          return $abbr_description;
        }
        else {
          return $full_description;
        }
      }

    }

    // No descr could be found, so just display the term_code itself.
    if (trim($rtn) == "") {
      $rtn = $term_code;
    }

    // Save to our GLOBALS cache
    $GLOBALS['fp_cache_get_term_description'][$term_code][intval($bool_abbreviate)][$school_id] = $rtn;

    return $rtn;
  }





/**
 * Redirect the user's browser to the specified internal path + query.
 *
 * We will automatically add the current_student_cwid variable, if it is not present
 * in the query.
 *
 * Example uses:
 *  - fp_goto("admin");
 *  - fp_goto("test/1234");
 *  - fp_goto("test/123", "selection=yes&fruit=apple");
 */
function fp_goto($path, $query = "") {
  global $current_student_cwid;


  // Were we sent an array instead of separate values?  That's OK if so, let's separate them back out.
  if (is_array($path)) {
    // Read the query before $path is replaced by its first element.
    $query = (string) ($path[1] ?? '');
    $path = (string) ($path[0] ?? '');
  }


  if ($current_student_cwid != "" && !strstr($query, "current_student_cwid=")) {
    // If the query doesn't contain the current_student_cwid, then add it in.
    $query .= "&current_student_cwid=$current_student_cwid";
  }

  // If courses were added to the course inventory during this page request (for example, we just loaded a student),
  // keep them in the session, so the page we are redirecting to does not have to look them up again.
  if (function_exists("system_save_course_inventory_to_session")) {
    system_save_course_inventory_to_session();
  }

  // Close the seesion before we try to redirect.
  session_write_close();

  if ($path == "<front>") {
    $path = variable_get("front_page", "main");
  }

  $location = fp_url($path, $query);


  if (str_starts_with($path, "http://") || str_starts_with($path, "https://")) {
    // We are going to an external address.
    if (str_starts_with($query, "&")) {
      // Need to add ? to the query.
      $query = "?fprnd=" . mt_rand(9,999999) . $query;
    }
    $location = $path . $query;
  }


  header('Location: ' . $location);
  exit();

}

/**
 * This works like Drupal's l() function for creating links.
 * Ex:  l("Click here for course search!", "tools/course-search", "abc=xyz&hello=goodbye", array("class" => "my-class"));
 * Do not include preceeding or trailing slashes.
 */
function l($text, $path, $query = "", $attributes = array()) {
  $rtn = "";

  if (!$query) $query = "";  // For compatibility with PHP 8.2, make sure it isn't NULL or FALSE

  if ($path == "<front>") {
    $path = variable_get("front_page", "main");
  }


  // Does the path contain possible replacement patterns? (look for %)
  if (strpos($path, "%") !== 0) {
    $path = menu_convert_replacement_pattern($path);
  }

  // Does the query contain possible replacement patterns? (look for %)
  if (strpos($query, "%") !== 0) {
    $query = menu_convert_replacement_pattern($query);
  }

  $rtn .= '<a href="' . fp_url($path, $query) . '" ';

  foreach ($attributes as $key => $value) {
    $rtn .= $key . '="' . $value . '" ';
  }

  $rtn .= ">$text</a>";



  return $rtn;
}



/**
 * This convenience function returns the absolute URL to the path requested.
 * @see fp_url()
 */
function fp_url_absolute($path, $query = "") {
  return base_url() . '/' . fp_url($path, $query, FALSE);
}








/**
 * This function will take a path, ex: "admin/config/module"
 * and a query, ex: "nid=5&whatever=yes"
 * And join them together, respecting whether or not clean URL's are enabled.
 */
function fp_url($path, $query = "", $include_base_path = TRUE) {

  if (!$query) $query = "";  // For compatibility with PHP 8.2, make sure it isn't NULL or FALSE

  if ($path == "<front>") {
    $path = variable_get("default_home_path", "main");
  }


  // If clean URLs are enabled, we should begin with a ?, if not, use an &

  $rtn = "";
  if ($include_base_path) {
    $rtn .= base_path() . "/";
  }


  // Make sure that $rtn isn't now "//".  This can happen if our
  // site is hosted on a bare domain.  Ex:  http://fp.example.com
  // And we have set the base_path to simply "/"
  if ($rtn == "//") $rtn = "/";

  $bool_clean_urls = variable_get("clean_urls", FALSE);
  if (!$bool_clean_urls) {
    // Clean URLs are NOT enabled!  Let's make sure the URL contains "index.php?q="
    $rtn .= "index.php?q=";
  }


  $rtn .= $path;

  if ($query != "") {
    // Is there a ? already in the $rtn?  If not, add a ?.  If so, use a &.
    if (!strstr($rtn, "?")) {
      $rtn .= "?";
    }
    else {
      $rtn .= "&";
    }

    $rtn .= $query;
  }

  return $rtn;

}




  /**
   * This function will attempt to determine automatically
   * if we are on a mobile device, and should therefor use the mobile
   * theme and layout settings.
   *
   */
function fp_screen_is_mobile(){

  depricated_message("calling fp_screen_is_mobile is no longer used as of FP 6.x");

  if (isset($GLOBALS["fp_page_is_mobile"])) {
    return $GLOBALS["fp_page_is_mobile"];
  }

  $user_agent = $_SERVER['HTTP_USER_AGENT'];

  $look_for = array(
    "ipod",
    "iphone",
    "android",
    "opera mini",
    "blackberry",
    "(pre\/|palm os|palm|hiptop|avantgo|plucker|xiino|blazer|elaine)",
    "(iris|3g_t|windows ce|opera mobi|windows ce; smartphone;|windows ce; iemobile)",
    "(smartphone|iemobile)",
    );

  $is_mobile = FALSE;

  foreach ($look_for as $test_agent) {
    if (preg_match('/' . $test_agent . '/i',$user_agent)) {
       $is_mobile = TRUE;
      break;
    }
  }


  $GLOBALS["fp_page_is_mobile"] = $is_mobile;
  return $is_mobile;

} // ends function mobile_device_detect






/**
 * Simple function that returns TRUE if the module is enabled, FALSE otherwise.
 *
 * We also will use our existing GLOBALS cache.
 */
function module_enabled($module_name) {

  return (isset($GLOBALS["fp_system_settings"]["modules"][$module_name]));

}




/**
 * Return an array of enabled modules which implement the provided hook.
 * Do not include the preceeding "_" on the hook name!
 *
 * We can optionally provide the names of modules to skip.  Ex:  array('my_module', 'other_module', ... etc)
 *
 */
function modules_implement_hook($hook = "example_hook_here", $skip_modules = array()) {

  // Going to use a global array to keep track of what hooks exist.
  if (!isset($GLOBALS['hook_cache'])) $GLOBALS['hook_cache'] = array();

  // Have we already cached this list previously?
  if (isset($GLOBALS['hook_cache'][$hook])) return $GLOBALS['hook_cache'][$hook];

  // We have not already cached this, so let's look for it fresh...

  $rtn = array();

  // If we are in the install script, the GLOBALS array won't be set up, since there is no
  // settings file yet.  If that's the case, create a blank array so we don't have an issue.
  if (!isset($GLOBALS['fp_system_settings'])) $GLOBALS['fp_system_settings'] = array();
  if (!isset($GLOBALS['fp_system_settings']['modules'])) $GLOBALS['fp_system_settings']['modules'] = array();


  foreach ($GLOBALS["fp_system_settings"]["modules"] as $module => $value) {
    if (isset($value["enabled"]) && $value["enabled"] != "1") {
      // Module is not enabled.  Skip it.
      continue;
    }

    if (in_array($module, $skip_modules)) continue;

    if (function_exists($module . '_' . $hook)) {
      $rtn[] = $module;
    }
  }

  $GLOBALS['hook_cache'][$hook] = $rtn;

  return $rtn;
}



/**
 * Invokes a hook to get numbers on the total, read, and unread values from our modules, to find out
 * if we need to place a badge on the bell icon at the top of the screen.
 */
function fp_recalculate_alert_count_by_type($account = NULL) {
  global $user;
  if ($account === NULL) $account = $user;

  if ($account->uid == 0) return FALSE;


  $res = invoke_hook("get_alert_count_by_type", array($account));
  $_SESSION['fp_alert_count_by_type'] = $res;
  $_SESSION['fp_alert_count_by_type_last_check'] = time();
}



/**
 * This is a simple function which attempts to trim a String.  However, if $val is NOT a string, it will
 * cast it to string.
 *
 * This is to prevent deprecated warnings in PHP 8+, and can be used as
 * a drop-in replacement in place of trim()
 */
function fp_trim($val = NULL) {

  if (is_string($val)) {
    return trim($val);
  }

  if (is_numeric($val)) {
    $val = "" . $val;
    return trim($val);
  }

  if ($val === NULL || $val === FALSE) {
    return '';
  }


  // if $val is an array or object, intentionally return the trim() so it will cause a warning.
  return trim($val);

}


/**
 * Returns back the total, read, and unread numbers previously calculated to see if we need to place
 * a badge next to the bell icon at the top of the screen.  If unset, we will call the recalculate function.
 */
function fp_get_alert_count_by_type($account = NULL) {
  global $user;
  if ($account === NULL) $account = $user;

  if ($account->uid == 0) return FALSE;

  if (!isset($_SESSION['fp_alert_count_by_type_last_check'])) {
    $_SESSION['fp_alert_count_by_type_last_check'] = 0;
  }

  // Should we recalculate again?
  $test = time() - intval(variable_get('recalculate_alert_badge_seconds', 30));

  if ($_SESSION['fp_alert_count_by_type_last_check'] < $test) {
    unset($_SESSION['fp_alert_count_by_type']);  // this will force us to recalculate.
  }

  if (!isset($_SESSION['fp_alert_count_by_type'])) {
    fp_recalculate_alert_count_by_type($account);
  }

  return $_SESSION['fp_alert_count_by_type'];

}



/**
 * Invoke all module hooks for the supplied hook.
 */
function invoke_hook($hook = "example_hook_here", $params = array()) {
  $rtn = array();
  $modules = modules_implement_hook($hook);
  foreach($modules as $module) {
    $rtn[$module] = call_user_func_array($module . "_" . $hook, $params);
  }
  return $rtn;
}



/**
 * This is a convenience function which simply passes through to fpm(), due entirely because
 * of typos with fpm().
 *
 * @see fpm()
 */
function dpm($var, $max_levels = 15) {
  fpm("You typed 'dpm()' instead of 'fpm()'. Make sure to use fpm() next time.");
  fpm($var, $max_levels);
}

/**
 * Uses fp_add_message, but in this case, it also adds in the filename and line number
 * which the message came from!
 *
 * Most useful for developers, tracking down issues.  It's also only visible to administrators
 * with the "view_fpm_debug" permission. So if you need to display a message only to admins,
 * you can use fpm() as a shortcut.
 *
 * Note: If you attempt to fpm() an array
 * or object with too many levels of nesting, it may run out of memory and your script will die.
 */
function fpm($var, $max_levels = 15) {

  if (!user_has_permission("view_fpm_debug")) {
    return;
  }

  // Complex variable?  Change it to print_r.
  $str = $var;
  if (is_array($str) || is_object($str)) {
    $str = "<div class='fp-html-print-r-wrapper'>" . fp_html_print_r($str, "", 0, $max_levels) . "</div>";
  }

  $arr = debug_backtrace();
  //pretty_print($arr);

  $t = 0;

  if (@$arr[1]['function'] == 'fpmct') {
    $t = 1;
  }

  $file = $arr[$t]["file"];
  if (strlen($file) > 70) {
    $file = "..." . substr($file, strlen($file) - 70);
  }
  $str .= "<div class='fp-message-backtrace'>line {$arr[$t]["line"]}: $file</div>";

  fp_add_message("&bull; " . $str);


}

/**
 * Displays a depricated message on screen.  Useful for tracking down
 * when depricated functions are being used.
 */
function depricated_message($str = "A depricated function has been called.") {
  fpm($str);
  fpm(debug_backtrace());
}


/**
 * Convenience function, will use fp_debug_ct() to display
 * a message, and the number of miliseconds since its last call.
 */
function fpmct($val, $var = "") {
  fpm(fp_debug_ct($val, $var));
}




/**
 * Similar to print_r, this will return an HTML-friendly
 * click-to-open system similar in design to Krumo.
 */
function fp_html_print_r($var, $name = "", $cnt = 0, $max_levels = 20) {
  $rtn = "";

  if ($cnt > $max_levels) {
    // Max levels deep.  Deeper, and PHP might run
    // out of memory or complain.
    $rtn .= "<div class='fp-html-print-r-too-deep'>
              " . t("Depth too great. To view deeper,
                     rephrase your fpm() call, starting at this depth.") . "
             </div>";
    return $rtn;
  }

  $type = gettype($var);
  $rnd = md5(mt_rand(0, 999999) . microtime() . $type . $name);

  if ($type == "boolean") {
    $var = ($var == TRUE) ? "TRUE" : "FALSE";
  }

  $count = "";
  if ($type == "string") {
    $count = " - " . strlen($var) . " " . t("chars");
  }

  if ($type == "array" || $type == "object") {


    if ($type == "array") {
      $count = " - " .  count($var) . " " . t("elements");
    }

    if ($type == "object") {
      $count = " - " . get_class($var);
    }

    $rtn .= "<div class='fp-html-print-r-multi-row'>
               <div class='fp-html-print-r-selector'
                  onClick='\$(\"#fp-html-print-r-var-value-$rnd\").toggle(\"medium\");'
                  >
                  <span class='fp-html-print-r-var-name'>$name</span>
                  <span class='fp-html-print-r-var-type'>($type$count)</span>
                  </div>
               <div class='fp-html-print-r-var-value' id='fp-html-print-r-var-value-$rnd' style='display: none;'>";
    foreach ($var as $key => $value) {
      $rtn .= fp_html_print_r($value, $key, ($cnt + 1), $max_levels);
    }

    $rtn .= "</div>
             </div>";
  }
  else if ($type == "string" && strlen($var) > 50) {
    // If the variable is fairly long, we want to also make it a hide-to-show type field.
    $rtn .= "<div class='fp-html-print-r-multi-row'>
               <div
                  onClick='\$(\"#fp-html-print-r-var-value-$rnd\").toggle(\"medium\");'
                  >
                    <span class='fp-html-print-r-var-name'>$name</span>
                    <span class='fp-html-print-r-var-type'>($type$count)</span>
                    <span class='fp-html-print-r-var-value-abbr'>" . htmlentities(substr($var, 0, 50)) . "...</span>
                  </div>
               <div class='fp-html-print-r-var-value' id='fp-html-print-r-var-value-$rnd' style='display: none;'>
               ";
    $rtn .= htmlentities($var);
    $rtn .= "</div></div>";
  }
  else {

    $html_val = $var;
    if ($type != "resource") {
      $html_val = htmlentities("" . $var);
    }

    $rtn .= "<div class='fp-html-print-r-single-row'>
                <span class='fp-html-print-r-var-name'>$name</span>
                <span class='fp-html-print-r-var-type'>($type$count)</span>
                <span class='fp-html-print-r-var-value'>$html_val</span>
           </div>";
  }

  return $rtn;
}



/**
 * This is used usually when being viewed by a mobile device.
 * It will shorten a catalog year range of 2008-2009 to just
 *  "08-09" or "2008-09"  or even "09-2009".
 *
 *
 * @param string $cat_range - Ex:  2006-2007
 */
function get_shorter_catalog_year_range($cat_range, $abbr_first = true, $abbr_second = true) {

  $temp = explode("-", $cat_range);

  $first = $temp[0];
  $second = $temp[1];

  if ($abbr_first) {
    $first = substr($first, 2, 2);
  }
  if ($abbr_second) {
    $second = substr($second, 2, 2);
  }

  return "$first-$second";
}



/**
 * This will find and include the module in question, calling
 * it's hook_init() function if it has one.
 *
 * Will return TRUE or FALSE for success or failure to include
 * the module.
 *
 * If the use_module_path is set to some value, we will not attempt to use
 * the setting for this module's path.  Useful if we do not have the module in our
 * modules table yet.
 *
 * Example use:  include_module("course_search");
 *
 * @param string $module
 */
function include_module($module, $bool_call_init = TRUE, $use_module_path = "") {

  $system_path = trim($GLOBALS["fp_system_settings"]["file_system_path"]);

  $module_path = "";
  if (isset($GLOBALS["fp_system_settings"]["modules"][$module])) {
    $module_path = $GLOBALS["fp_system_settings"]["modules"][$module]["path"];
  }

  if ($use_module_path != "") {
    $module_path = $use_module_path;
  }

  if ($module_path != "") {
    $path = $module_path . "/$module.module";


    if (file_exists($system_path . "/" . $path)) {
      require_once($system_path . "/" . $path);
    }
    else {
      print "<br><b>Could not find module '$module' at '$system_path/$path'</b><br>";
    }
    // Now that we have included it, call the module's hook_init() method.
    if ($bool_call_init) {
      if (function_exists($module . "_init")) {
        call_user_func($module . "_init");
      }
    }
    return TRUE;
  }

  return FALSE;
}


/**
 * Find and include the module's .install file, if it exists.
 * Returns TRUE or FALSE if it was able to find & include the file.
 */
function include_module_install($module, $path) {
  $system_path = trim($GLOBALS["fp_system_settings"]["file_system_path"]);

  $install_path = $path . "/$module.install";
  if (file_exists($system_path . "/" . $install_path)) {
    require_once($system_path . "/" . $install_path);
    return TRUE;
  }

  return FALSE;
}



/**
 * Creates a javascript "confirm" link, so when clicked it asks the user a question, then proceeds
 * if they select OK.  The main reason I want to do this is so I can pass the $question through
 * my t() function. (do it when you call this function)
 */
function fp_get_js_confirm_link($question, $action_if_yes, $link_text, $extra_class = "", $link_title = "") {

  $rtn = "";

  $question = fp_reduce_whitespace($question);

  //$question = htmlentities($question, ENT_QUOTES);
  //$question = str_replace("\n", "\\n", $question);

  $question = str_replace("\\n", "<br>", $question);
  $question = str_replace("\n", "<br>", $question);
  $question_64 = base64_encode($question);  // convert to base_64 so we can have HTML


  $link_title = htmlentities($link_title, ENT_QUOTES);

  //$rtn .= "<a href='javascript: if(fp_confirm(\"$question\")) { $action_if_yes;  }' class='$extra_class' title='$link_title'>$link_text</a>";

  // Using new fp_confirm code
  $action_if_yes_64 = base64_encode($action_if_yes);
  $rtn .= "<a href='javascript: fp_confirm(\"$question_64\",\"base64\",\"$action_if_yes_64\");' class='$extra_class' title='$link_title'>$link_text</a>";


  return $rtn;
}

/**
 * Creates a javascript "prompt" link, which will ask the user a question.
 *
 * Similar to the fp_get_js_confirm_link function, but this is a prompt box
 * which lets the user type in a response.
 *
 *
 * @see fp_get_js_confirm_link
 */
function fp_get_js_prompt_link($question, $default, $action_if_yes, $link_text, $extra_class = "") {

  $rtn = "";

  $question = fp_reduce_whitespace($question);

  $question = htmlentities($question, ENT_QUOTES);
  $question = str_replace("\n", "\\n", $question);

  $rtn .= "<a href='javascript: var response = prompt(\"$question\", \"$default\");
                                if (response != null)
                                {
                                   $action_if_yes ;
                                }
                                ' class='$extra_class'>$link_text</a>";


  return $rtn;
}


/**
 * Creates a javascript "alert" link, which tells the user some message with javascript alert().
 *
 * Similar to the fp_get_js_confirm_link function, but this is a simple alert message,
 * with no user input.
 *
 *
 * @see fp_get_js_confirm_link
 */
function fp_get_js_alert_link($message, $link_text = NULL, $extra_css_class = "", $link_title = "View help for this item") {

  $rtn = "";

  if ($link_text == "" || $link_text == NULL) {

    $link_text = "<span class='pop-q-mark'><i class='fa fa-question-circle'></i></span>";
  }

  $message = str_replace("\n", " ", $message);
  $message = fp_reduce_whitespace($message);


  $rtn .= "<a href='javascript: fp_alert(\"" . base64_encode($message) . "\",\"base64\");' title='$link_title' class='fp-alert-link $extra_css_class'>$link_text</a>";


  return $rtn;

}


/**
 * Simple helper function to reduce whitespace (like double-spaces)
 *
 * @param string $str
 */
function fp_reduce_whitespace($str) {
  // Cheap hack to get rid of whitespace
  for ($t = 0; $t < 5; $t++) {
    $str = str_replace("  ", " ", $str);
    $str = str_replace("\n ", "\n", $str);
  }



  return $str;
}



/**
 * Does the user have the specified role?
 */
function user_has_role($role, $account = NULL) {
  global $user;

  if ($account == NULL) $account = $user;

  // Admin always = TRUE
  if ($account->uid == 1) return TRUE;

  // Check for other users...
  if (in_array($role, $account->roles)) return TRUE;

  return FALSE;

}


/**
 * Returns TRUE or FALSE if the logged in user has access based on the
 * permission supplied.
 *
 * @param String $permission
 */
function user_has_permission($permission = "", $account = NULL) {
  global $user;

  if ($account == NULL) $account = $user;
  //fpm("checking permission $permission");

  if ($account == NULL) {
    // The account is STILL null, so return FALSE.
    // Most likely anonymous user.
    return FALSE;
  }

  // If the user is admin (id == 1) then they always have access.
  if ($account->uid == 1) return TRUE;

  if (!isset($account->permissions) || !is_array($account->permissions)) return FALSE;   // not set up yet; anonymous user most likely.

  // Otherwise, simply check their permissions array.
  if (in_array($permission, $account->permissions)) {
    return TRUE;
  }


  return FALSE;

}




/**
 * This function will read through all the modules' permissions and
 * return back an array.  Specifically, it retrieves arrays from each
 * modules' hook_perm() function.
 *
 */
function get_modules_permissions() {
  $rtn = array();


  foreach ($GLOBALS["fp_system_settings"]["modules"] as $module => $value) {

    if (isset($value["disabled"]) && $value["disabled"] == "yes") {
      // Module is not enabled.  Skip it.
      continue;
    }


    if (function_exists($module . "_perm")) {
      $rtn[$module][] = call_user_func($module . "_perm");
    }
  }

  return $rtn;
}



/**
 * Similar to get_modules_permissions, this will scan through all installed
 * modules' hook_menu() functions, and assemble an array which is sorted
 * by "location" and then by "weight".
 *
 */
function get_modules_menus() {

  $menus = array();
  foreach ($GLOBALS["fp_system_settings"]["modules"] as $module => $value) {
    if (isset($value["disabled"]) && $value["disabled"] == "yes") {
      // Module is not enabled.  Skip it.
      continue;
    }
    if (function_exists($module . "_menu")) {
      $menus[] = call_user_func($module . "_menu");
    }
  }

  // Let's re-order based on weight...
  // Convert to a single dimensional array for easier sorting.
  $temp = array();
  foreach ($menus as $c => $value) {
    foreach ($menus[$c] as $d => $menu_data) {
      $w = $menu_data["weight"];
      if ($w == "") $w = "0";

      // We need to front-pad $w with zeros, so it is the same length
      // for every entry.  Otherwise it will not sort correctly.
      $w = fp_number_pad($w, 10);

      $temp[] = "$w~~$c~~$d";
    }
  }

  // Now, sort $temp...
  sort($temp);

  // Now, go back through $temp and get our new array...
  $new_array = array();

  foreach ($temp as $t) {
    $vals = explode("~~", $t);
    $c = $vals[1];
    $d = $vals[2];

    // Place them into subarrays indexed by location
    // @phpstan-ignore-next-line   (phpstan gets confused by the complexity of the next line)
    $new_array[$menus[$c][$d]["location"]][] = $menus[$c][$d];


  }

  return $new_array;

}


/**
 * Returns a value which a spreadsheet program will show as text, instead of running it as a formula.
 *
 * Values which begin like a formula get a ' in front of them.  Numbers (including negative numbers, and phone numbers
 * which begin with +) are not changed.
 *
 * @param mixed $value
 *
 * @return mixed
 */
function fp_csv_safe_value($value) {
  if (!is_string($value) || is_numeric($value)) return $value;

  // Spreadsheets might ignore spaces at the beginning.
  $test = ltrim($value, " ");
  if ($test === "" || strpos("=+-@\t\r\n", $test[0]) === FALSE) return $value;

  // A placeholder which is only dashes cannot be a formula.
  if (trim($test, "- ") === "") return $value;

  return "'" . $value;
}


/**
 * Converts an array of fields into one CSV-formatted row.
 *
 * PHP's fputcsv() automatically encloses and escapes values containing
 * delimiters, enclosure quotes, or line breaks.  Values which a spreadsheet would
 * run as a formula are changed by fp_csv_safe_value().
 *
 * @param array $fields
 *   Field values for the row.
 *
 * @return string
 *   The CSV-formatted row, including its trailing line ending.
 */
function fp_array_to_csv_row($fields) {
  $handle = fopen('php://temp', 'r+');
  fputcsv($handle, array_map('fp_csv_safe_value', $fields), ',', '"', '');
  rewind($handle);
  $row = stream_get_contents($handle);
  fclose($handle);

  return $row;
}

/**
 * Simple function to left padd numbers with 0's.
 * 1 becomes 001
 * 20 becomes 020
 * and so on.
 *
 * @param int $number
 * @param int $len
 * @return String
 */
function fp_number_pad($number, $len) {
  return str_pad((int) $number, $len, "0", STR_PAD_LEFT);
}


/**
 * This simple function will take a number and truncate the number of decimals
 * to the requested places.  This can be used in place of number_format(), which *rounds*
 * numbers.
 *
 * For example, number_format(1.99999, 2) gives you 2.00.
 * But THIS function gives:
 *   fp_truncate_decimals(1.999999, 2) = 1.99
 *
 *
 * @param int $places
 */
function fp_truncate_decimals($num, $places = 2) {

  // does $num contain a .?  If not, add it on.
  if (!strstr("" . $num, ".")) {
    $num .= ".0";
  }

  // Break it by .
  $temp = explode (".", "" . $num);

  // Get just the decimals and trim 'em
  $decimals = trim(substr($temp[1], 0, $places));
  if (strlen($decimals) < $places) {
    // Padd with zeros on the right!
    $decimals = str_pad($decimals, $places, "0", STR_PAD_RIGHT);
  }

  $new_num = $temp[0] . "." . $decimals;

  return $new_num;
}

/**
 * Adapted from https://api.drupal.org/api/drupal/includes%21common.inc/function/drupal_query_string_encode/6.x
 */
function fp_query_string_encode($query, $exclude = array(), $parent = '') {
  $params = array();
  foreach ($query as $key => $value) {
    $key = rawurlencode($key);
    if ($parent) {
      $key = $parent . '[' . $key . ']';
    }
    if (in_array($key, $exclude)) {
      continue;
    }
    if (is_array($value)) {
      $params[] = fp_query_string_encode($value, $exclude, $key);
    }
    else {
      $params[] = $key . '=' . rawurlencode($value);
    }
  }
  return implode('&', $params);
}




/**
 * Shortcut to fp_debug_current_time_millis()
 *
 * @see fp_debug_current_time_millis()
 *
 * @param string $debug_val
 * @param mixed $var
 * @return string
 */
function fp_debug_ct($debug_val = "", $var = "")
{ // Shortcut to the other function.
  return fp_debug_current_time_millis($debug_val, false, $var);
}



/**
 * When called repeatedly, this function will display a message along with a milisecond count
 * out to the side.  Very useful for developers to time function calls or queries, to see how long they
 * are taking.
 *
 * For example:
 * fp_debug_ct("starting query");
 * db_query(".........") // whatever
 * fp_debug_ct("finished query");
 *
 * On screen, that would display our messages, with time values, so we can see how many milliseconds
 * it took to execute between calls of fp_debug_ct().
 *
 * @param String $debug_val
 *          The message to display on screen.
 * @param boolean $show_current_time
 *          Should we display the current time as well?
 * @param String $var
 *          Optional.  Include a variable name so you can have more than one timer running
 *          at the same time.
 * @return string
 */
function fp_debug_current_time_millis($debug_val = "", $show_current_time = true, $var = "")
{
  // Display the current time in milliseconds, and, if available,
  // show how many milliseconds its been since the last time
  // this function was called.  This helps programmers tell how
  // long a particular function takes to run.  Just place a call
  // to this function before and after the function call.

  $rtn = "";

  $debug_string = $debug_val;
  if (is_array($debug_val) || is_object($debug_val)) {
    $debug_string = "<pre>" . print_r($debug_val, true) . "</pre>";
  }

  $last_time = @($GLOBALS["current_time_millis" . $var]) * 1;  //*1 forces numeric

  $cur_time = microtime(true) * 1000;

  $debug_string = "<span style='color:red;'>DEBUG:</span>
            <span style='color:green;'>$debug_string</span>";

  $rtn .= "<div style='background-color: white;'>$debug_string";

  if ($last_time > 1)
  {
    $diff = round($cur_time - $last_time,2);
    $rtn .= "<span style='color: blue;'> ($diff" . t("ms since last call") . "</span>";
  } else {
    // Start of clock...
    $rtn .= "<span style='color: blue;'> --- </span>";
  }

  $rtn .= "</div>";
  $GLOBALS["current_time_millis" . $var] = $cur_time;
  $GLOBALS["current_time_millis"] = $cur_time;

  return $rtn;
}

