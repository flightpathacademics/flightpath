<?php

require_once __DIR__ . '/../bootstrap.php';

/**
 * Tests for Engagements navigation, content registration, and phone helpers.
 */
class EngagementsTest extends FlightPathTestCase {

  private bool $disabledTabsExisted;
  private mixed $originalDisabledTabs;
  private array $smsVariables = array();
  private array $smsHistoryIds = array();
  private const TEST_USER_ID = 918273;

  protected function setUp(): void {
    parent::setUp();

    if (!function_exists('engagements_menu')) {
      require_once __DIR__ . '/../../modules/engagements/engagements.module';
    }

    $this->disabledTabsExisted = variable_exists('system_disable_student_tabs');
    $this->originalDisabledTabs = variable_get('system_disable_student_tabs', array());

    foreach (array('sms_from_phone', 'sms_mass_phone', 'sms_header', 'sms_project_id', 'sms_mass_sms_password') as $name) {
      $this->smsVariables[$name] = array(
        'exists' => variable_exists($name),
        'value' => variable_get($name),
      );
    }
  }

  protected function tearDown(): void {
    if ($this->disabledTabsExisted) {
      variable_set('system_disable_student_tabs', $this->originalDisabledTabs);
    }
    else {
      variable_delete('system_disable_student_tabs');
    }

    foreach ($this->smsVariables as $name => $setting) {
      if ($setting['exists']) {
        variable_set($name, $setting['value']);
      }
      else {
        variable_delete($name);
      }
    }

    db_query('DELETE FROM user_settings WHERE user_id = ?', array(self::TEST_USER_ID));
    foreach ($this->smsHistoryIds as $messageId) {
      db_query('DELETE FROM sms_history WHERE mid = ?', array($messageId));
    }

    unset($_GET['window_mode']);
    parent::tearDown();
  }

  /**
   * Confirms normal navigation exposes the Engagements tab and keeps its email,
   * SMS, and mass-message configuration routes under appropriate permissions.
   */
  public function testMenuDefinesEngagementAndConfigurationRoutes(): void {
    variable_set('system_disable_student_tabs', array());

    $items = engagements_menu();

    $this->assertSame('engagements_display_main', $items['engagements']['page_callback']);
    $this->assertSame(array('can_view_engagements'), $items['engagements']['access_arguments']);
    $this->assertSame(MENU_TYPE_TAB, $items['engagements']['type']);
    $this->assertSame(array('engagements_email_settings_form', 'system_settings'), $items['admin/config/email']['page_arguments']);
    $this->assertSame(array('engagements_sms_settings_form', 'system_settings'), $items['admin/config/sms']['page_arguments']);
    $this->assertSame(array('can_send_mass_sms'), $items['admin-tools/mass-sms']['access_arguments']);
  }

  /**
   * Ensures administrators can disable only the student-facing Engagements tab
   * while retaining the module's callback endpoints and configuration routes.
   */
  public function testMenuOmitsDisabledEngagementsTab(): void {
    variable_set('system_disable_student_tabs', array('engagements' => 'engagements'));

    $items = engagements_menu();

    $this->assertArrayNotHasKey('engagements', $items);
    $this->assertArrayHasKey('engagements-handle-incoming-sms', $items);
    $this->assertArrayHasKey('admin/config/email', $items);
  }

  /**
   * Confirms engagement content captures communication direction, type, time,
   * visibility, and attachments, including the popup-dialog completion route.
   */
  public function testContentTypeDefinesEngagementFieldsAndPopupRedirect(): void {
    $_GET['window_mode'] = 'popup';

    $types = engagements_content_register_content_type();
    $engagement = $types['engagement'];

    $this->assertSame('Engagement', $engagement['title']);
    $this->assertSame('content-dialog-handle-after-save', $engagement['settings']['#redirect']['path']);
    $this->assertSame('datetime-local', $engagement['fields']['activity_datetime']['type']);
    $this->assertTrue($engagement['fields']['engagement_type']['required']);
    $this->assertSame(array('sent' => 'Sent', 'received' => 'Received'), $engagement['fields']['direction']['options']);
    $this->assertSame('file', $engagement['fields']['attachment']['type']);
    $this->assertSame('radios', $engagement['fields']['visibility']['type']);
  }

  /**
   * Verifies phone-number normalization accepts common United States formats
   * and rejects invalid lengths before an SMS provider can be contacted.
   */
  public function testPhoneNormalizationAndFormatting(): void {
    $this->assertSame('5551234567', engagements_convert_to_valid_phone_number('(555) 123-4567'));
    $this->assertSame('5551234567', engagements_convert_to_valid_phone_number('1-555-123-4567'));
    $this->assertFalse(engagements_convert_to_valid_phone_number('555-123'));
    $this->assertSame('(555) 123-4567', engagements_convert_to_pretty_phone_number('5551234567'));
  }

  /**
   * Ensures configured normal and mass-text phone lines retain their human
   * descriptions and honor an explicit default before messages are composed.
   */
  public function testFromPhoneParserUsesDescriptionsAndExplicitDefault(): void {
    variable_set('sms_from_phone', "555-111-1111 ~ Advising Office\n555-222-2222 ~ Evening Advising ~ default");
    variable_set('sms_mass_phone', '555-333-3333 ~ Outreach Campaign ~ default');

    $normalLines = engagements_get_from_phones();
    $massLines = engagements_get_from_phones(TRUE);

    $this->assertSame('5552222222', $normalLines['default']['num']);
    $this->assertSame('Evening Advising', $normalLines['default']['description']);
    $this->assertSame('Advising Office', $normalLines['lines']['5551111111']['description']);
    $this->assertSame('5553333333', $massLines['default']['num']);
    $this->assertSame('Outreach Campaign', $massLines['lines']['5553333333']['description']);
  }

  /**
   * Verifies the SMS settings form preserves configured values and documents
   * the default-line convention that determines routine sending behavior.
   */
  public function testSmsSettingsFormUsesConfiguredValuesAndGuidance(): void {
    variable_set('sms_from_phone', '555-111-1111 ~ Advising ~ default');
    variable_set('sms_mass_phone', '555-333-3333 ~ Outreach');
    variable_set('sms_header', '(@initials) @name:');

    $form = engagements_sms_settings_form();

    $this->assertSame('textarea', $form['sms_from_phone']['type']);
    $this->assertSame('555-111-1111 ~ Advising ~ default', $form['sms_from_phone']['value']);
    $this->assertSame('555-333-3333 ~ Outreach', $form['sms_mass_phone']['value']);
    $this->assertSame('(@initials) @name:', $form['sms_header']['value']);
    $this->assertTrue($form['sms_header']['required']);
    $this->assertStringContainsString("Notice that the 'default' designation", strip_tags($form['sms_from_phone']['description']));
  }

  /**
   * Confirms receipt-notification preferences are selected only for configured
   * normal or mass-text lines, so unrelated user settings cannot trigger mail.
   */
  public function testSmsReceiptPreferencesUseConfiguredPhoneLines(): void {
    variable_set('sms_from_phone', '555-111-1111 ~ Advising ~ default');
    variable_set('sms_mass_phone', '555-333-3333 ~ Outreach ~ default');
    user_set_setting(self::TEST_USER_ID, 'notify_sms_receipt__5551111111', '5551111111');
    user_set_setting(self::TEST_USER_ID, 'notify_sms_receipt__5553333333', '5553333333');
    user_set_setting(self::TEST_USER_ID, 'notify_sms_receipt__5559999999', '5559999999');

    $selected = engagements_get_user_notify_sms_receipt_values(self::TEST_USER_ID);

    $this->assertSame(array(
      '5551111111' => 5551111111,
      '5553333333' => 5553333333,
    ), $selected);
  }

  /**
   * Confirms phone options label ordinary defaults and campaign-only mass-text
   * lines distinctly, so staff cannot confuse the sending channels.
   */
  public function testPhoneOptionsLabelDefaultAndMassTextLines(): void {
    variable_set('sms_from_phone', '555-111-1111 ~ Advising ~ default');
    variable_set('sms_mass_phone', '555-333-3333 ~ Outreach ~ default');

    $normalOptions = engagements_get_from_phones_for_fapi(TRUE);
    $massOptions = engagements_get_from_phones_for_fapi(TRUE, NULL, TRUE);

    $this->assertSame('[Default] (555) 111-1111 - Advising', $normalOptions[5551111111]);
    $this->assertSame('[[[Mass Texts]]] (555) 333-3333 - Outreach', $massOptions[5553333333]);
  }

  /**
   * Verifies SMS-history lookup returns the latest record for a provider ID
   * and reports a missing provider ID without manufacturing a result.
   */
  public function testSmsHistoryLookupReturnsNewestMatchingRecord(): void {
    $messageSid = 'test-sid-' . uniqid('', TRUE);
    db_query('INSERT INTO sms_history (message_sid, body, direction) VALUES (?, ?, ?)', array($messageSid, 'Earlier message', 'outbound'));
    $this->smsHistoryIds[] = intval(db_insert_id());
    db_query('INSERT INTO sms_history (message_sid, body, direction) VALUES (?, ?, ?)', array($messageSid, 'Latest message', 'inbound'));
    $this->smsHistoryIds[] = intval(db_insert_id());

    $record = engagements_get_sms_from_history($messageSid);

    $this->assertSame('Latest message', $record['body']);
    $this->assertSame('inbound', $record['direction']);
    $this->assertFalse(engagements_get_sms_from_history('missing-' . $messageSid));
  }

  /**
   * Ensures an unconfigured SMS provider prevents the mass-message form from
   * offering delivery controls that could never complete successfully.
   */
  public function testMassSmsFormShowsConfigurationRequirement(): void {
    variable_set('sms_project_id', '');

    $form = engagements_mass_sms_form();

    $this->assertArrayHasKey('mark_disabled', $form);
    $this->assertStringContainsString('SMS Not Configured', strip_tags($form['mark_disabled']['value']));
    $this->assertArrayNotHasKey('recipients', $form);
  }

  /**
   * Confirms a mass-text submission must supply the configured safeguard
   * password, preventing an accidental bulk-message batch from being created.
   */
  public function testMassSmsValidationRequiresConfiguredPassword(): void {
    $errorsExisted = array_key_exists('fp_form_errors', $_SESSION);
    $originalErrors = $_SESSION['fp_form_errors'] ?? NULL;
    try {
      variable_set('sms_mass_sms_password', 'test-only-secret');
      $_SESSION['fp_form_errors'] = array();

      engagements_mass_sms_form_validate(array(), array('values' => array('password' => 'incorrect')));

      $this->assertTrue(form_has_errors());
      $this->assertSame('password', $_SESSION['fp_form_errors'][0]['name']);

      $_SESSION['fp_form_errors'] = array();
      engagements_mass_sms_form_validate(array(), array('values' => array('password' => 'test-only-secret')));
      $this->assertFalse(form_has_errors());
    }
    finally {
      if ($errorsExisted) {
        $_SESSION['fp_form_errors'] = $originalErrors;
      }
      else {
        unset($_SESSION['fp_form_errors']);
      }
    }
  }

  /**
   * Verifies incoming-SMS notification lookup returns only users who selected
   * that exact receiving number, keeping independently configured lines apart.
   */
  public function testSmsReceiptRecipientLookupUsesExactPhoneSetting(): void {
    $phoneNumber = '5557778888';
    $firstUserId = 918273;
    $secondUserId = 918274;
    try {
      user_set_setting($firstUserId, 'notify_sms_receipt__' . $phoneNumber, $phoneNumber);
      user_set_setting($secondUserId, 'notify_sms_receipt__' . $phoneNumber, $phoneNumber);
      user_set_setting($secondUserId, 'notify_sms_receipt__5557779999', '5557779999');

      $recipients = engagements_get_users_to_be_notified_for_sms_on_number($phoneNumber);
      ksort($recipients);

      $this->assertSame(array(
        $firstUserId => $firstUserId,
        $secondUserId => $secondUserId,
      ), $recipients);
    }
    finally {
      db_query('DELETE FROM user_settings WHERE user_id IN (?, ?)', array($firstUserId, $secondUserId));
    }
  }
  /**
   * Ensures permissions distinguish administration, viewing, outbound email,
   * outbound text messaging, logging, and mass-message capabilities.
   */
  public function testPermissionDefinesEngagementCapabilities(): void {
    $permissions = engagements_perm();

    $this->assertArrayHasKey('administer_engagements', $permissions);
    $this->assertArrayHasKey('can_view_engagements', $permissions);
    $this->assertArrayHasKey('can_send_email_engagements', $permissions);
    $this->assertArrayHasKey('can_send_txt_engagements', $permissions);
    $this->assertArrayHasKey('can_log_engagements', $permissions);
    $this->assertArrayHasKey('can_send_mass_sms', $permissions);
    $this->assertTrue($permissions['administer_engagements']['admin_restricted']);
  }

  /**
   * Ensures SMS media is only fetched from https addresses on SignalWire, and that
   * redirects may not lead to this server, the local network, or cloud metadata (FP-12).
   * Every case here is refused before any network request is made.
   */
  public function testSmsMediaUrlRefusesUnsafeAddresses(): void {
    $this->assertFalse(engagements_sms_media_url_is_allowed('file:///etc/passwd'));
    $this->assertFalse(engagements_sms_media_url_is_allowed('http://files.signalwire.com/a.jpg'));
    $this->assertFalse(engagements_sms_media_url_is_allowed('https://user:pass@files.signalwire.com/a.jpg'));
    $this->assertFalse(engagements_sms_media_url_is_allowed('https://files.signalwire.com:8443/a.jpg'));
    $this->assertFalse(engagements_sms_media_url_is_allowed('https://signalwire.com.evil.example/a.jpg'));
    $this->assertFalse(engagements_sms_media_url_is_allowed(''));
    $this->assertFalse(engagements_sms_media_url_is_allowed(array('https://files.signalwire.com/a.jpg')));

    // Redirect targets need not be on SignalWire, but must be public.
    $this->assertFalse(engagements_sms_media_url_is_allowed('https://127.0.0.1/a.jpg', FALSE));
    $this->assertFalse(engagements_sms_media_url_is_allowed('https://169.254.169.254/latest/meta-data/', FALSE));
    $this->assertFalse(engagements_sms_media_url_is_allowed('https://10.0.0.5/a.jpg', FALSE));
    $this->assertFalse(engagements_sms_media_url_is_allowed('https://192.168.1.10/a.jpg', FALSE));
    $this->assertFalse(engagements_sms_media_url_is_allowed('https://[::1]/a.jpg', FALSE));
  }

  /**
   * Confirms a non-SignalWire host is refused unless it is the configured SignalWire space.
   */
  public function testSmsMediaUrlRequiresSignalwireHost(): void {
    $original = variable_get('sms_space_url', NULL);

    try {
      variable_set('sms_space_url', '');
      $this->assertFalse(engagements_sms_media_url_is_allowed('https://example.com/a.jpg'));
    }
    finally {
      if ($original === NULL) {
        variable_delete('sms_space_url');
      }
      else {
        variable_set('sms_space_url', $original);
      }
    }
  }

  /**
   * Ensures a refused media URL is never fetched.
   */
  public function testFetchSmsMediaRefusesLocalFiles(): void {
    $this->assertFalse(engagements_fetch_sms_media('file:///etc/passwd'));
    $this->assertFalse(engagements_fetch_sms_media('https://127.0.0.1/a.jpg'));
  }

  /**
   * Incoming attachments are never saved under an extension a web server might run, or a browser
   * might open as a page, even when the sender chose it (FP-18).
   */
  public function testIncomingAttachmentExtensionsAreNeverScriptsOrPages(): void {
    foreach (array('php', 'PHP', 'php7', 'phtml', 'phar', 'html', 'svg', 'js', 'x-php', 'sh', 'asp') as $ext) {
      $this->assertSame('txt', engagements_get_safe_file_extension($ext), $ext);
    }
    foreach (array('pdf', 'jpg', 'png', 'docx', 'csv', 'xml', 'mp4') as $ext) {
      $this->assertSame($ext, engagements_get_safe_file_extension($ext), $ext);
    }
    $this->assertSame('bin', engagements_get_safe_file_extension(''));
    $this->assertSame('bin', engagements_get_safe_file_extension('../'));
    $this->assertSame('txt', engagements_get_safe_file_extension('p.h.p'));
    $this->assertLessThanOrEqual(10, strlen(engagements_get_safe_file_extension(str_repeat('a', 50))));
  }

  /**
   * Sending a message needs access to the student, permission for that type of message, and (for a
   * text message) permission to use that phone line.
   */
  public function testSendAccessChecksStudentPermissionAndPhoneLine(): void {
    global $user;
    variable_set('sms_from_phone', "555-111-1111 ~ Advising ~ default\n555-222-2222 ~ Housing");
    $user->id = self::TEST_USER_ID;
    $user->cwid = '55588992';  // In the sample data, this advisor has one advisee: 999999999.
    $user->is_student = FALSE;
    $permissions = array(
      'access_logged_in_content',
      'view_advisee_advising_session',
      'can_send_email_engagements',
      'can_send_txt_engagements',
      'can_send_sms_from_5551111111',
    );
    $user->permissions = $permissions;

    $this->assertSame('', engagements_get_send_access_error('email', '999999999'));
    $this->assertSame('', engagements_get_send_access_error('txt_msg', '999999999', '5551111111'));

    // Someone else's advisee, or no student at all.
    $GLOBALS['current_student_id'] = '999999999';
    foreach (array('1003210', '', '  ') as $student_id) {
      $this->assertNotSame('', engagements_get_send_access_error('email', $student_id));
      $this->assertNotSame('', engagements_get_send_access_error('txt_msg', $student_id, '5551111111'));
    }

    // A line this user may not use, or which does not exist.
    foreach (array('5552222222', '5559999999', '') as $from_number) {
      $this->assertNotSame('', engagements_get_send_access_error('txt_msg', '999999999', $from_number));
    }

    $user->permissions = array_diff($permissions, array('can_send_email_engagements'));
    $this->assertNotSame('', engagements_get_send_access_error('email', '999999999'));
    $user->permissions = array_diff($permissions, array('can_send_txt_engagements'));
    $this->assertNotSame('', engagements_get_send_access_error('txt_msg', '999999999', '5551111111'));
  }

  /**
   * The engagement form refuses to send a message the user may not send, but does not get in the way of
   * logging something which already happened.
   */
  public function testSendFormChecksAccessBeforeSending(): void {
    global $user;
    $user->id = self::TEST_USER_ID;
    $user->cwid = '55588992';
    $user->is_student = FALSE;
    $user->permissions = array('access_logged_in_content', 'view_advisee_advising_session');
    $values = array(
      'engagement_type' => 'email',
      'manual_entry' => '',
      'student_id' => '1003210',
      'faculty_id' => '55588992',
      'engagement_msg' => 'phpunit',
      'from_sms_phone' => '',
      'title' => 'phpunit',
    );

    unset($_SESSION['fp_form_errors']);
    $form_state = array('values' => $values);
    engagements_send_email_or_txt_form_validate(array(), $form_state);
    $this->assertStringContainsString('do not have access', $_SESSION['fp_form_errors'][0]['msg'] ?? '');

    // The submit handler stops as well.  (If it did not, it would go on to change this content.)
    unset($_SESSION['fp_messages']);
    $content = (object) array('cid' => 990105, 'type' => 'engagement');
    $before = clone $content;
    $form_state = array('values' => $values, 'content_object' => $content);
    engagements_send_email_or_txt_form_submit(array(), $form_state);
    $this->assertStringContainsString('do not have access', json_encode($_SESSION['fp_messages'] ?? array()));
    $this->assertEquals($before, $content);

    unset($_SESSION['fp_form_errors']);
    $values['manual_entry'] = 'Y';
    $form_state = array('values' => $values);
    engagements_send_email_or_txt_form_validate(array(), $form_state);
    $this->assertArrayNotHasKey('fp_form_errors', $_SESSION);
  }

  /**
   * An incoming Mailgun request is only accepted while it is recent, and only once.
   */
  public function testMailgunRequestsMustBeRecentAndNew(): void {
    $token = 'phpunit_' . bin2hex(random_bytes(10));
    $now = time();

    try {
      $this->assertTrue(engagements_mailgun_request_is_fresh((string) $now, $token));
      // Mailgun keeps trying for 3 days.
      $this->assertTrue(engagements_mailgun_request_is_fresh((string) ($now - (3 * 24 * 60 * 60)), $token));

      $this->assertFalse(engagements_mailgun_request_is_fresh((string) ($now - (5 * 24 * 60 * 60)), $token));
      $this->assertFalse(engagements_mailgun_request_is_fresh((string) ($now + (2 * 60 * 60)), $token));
      $this->assertFalse(engagements_mailgun_request_is_fresh('', $token));
      $this->assertFalse(engagements_mailgun_request_is_fresh($now . 'x', $token));
      $this->assertFalse(engagements_mailgun_request_is_fresh((string) $now, ''));

      variable_set(engagements_mailgun_get_token_variable_name($token), $now);
      $this->assertFalse(engagements_mailgun_request_is_fresh((string) $now, $token));
      $this->assertTrue(engagements_mailgun_request_is_fresh((string) $now, $token . 'other'));

      // Recent tokens are kept, and old ones are forgotten.
      engagements_mailgun_delete_old_tokens();
      $this->assertTrue(variable_exists(engagements_mailgun_get_token_variable_name($token)));
      variable_set(engagements_mailgun_get_token_variable_name($token), $now - (6 * 24 * 60 * 60));
      engagements_mailgun_delete_old_tokens();
      $this->assertFalse(variable_exists(engagements_mailgun_get_token_variable_name($token)));
    }
    finally {
      variable_delete(engagements_mailgun_get_token_variable_name($token));
    }

    // Receiving a message ends the page request, so we cannot run it here.  Make sure that it still remembers the token.
    $code = file_get_contents(__DIR__ . '/../../modules/engagements/engagements.module');
    $this->assertStringContainsString('variable_set(engagements_mailgun_get_token_variable_name($token), intval($timestamp));', $code);
  }

  /**
   * A text can come from a sender which is not an ordinary phone number.  That must not match the users who have
   * a blank phone number.
   */
  public function testUnusualSendersDoNotMatchBlankPhoneNumbers(): void {
    $number = '+15555550199';
    db_query("INSERT INTO user_attributes (user_id, name, value) VALUES (?, 'mobile_phone', '')", array(self::TEST_USER_ID));
    db_query("INSERT INTO user_attributes (user_id, name, value) VALUES (?, 'mobile_phone', ?)", array(self::TEST_USER_ID + 1, $number));

    try {
      $this->assertFalse(engagements_convert_to_valid_phone_number('BANK-ALERT'));
      foreach (array(FALSE, NULL, '', ' ', engagements_convert_to_valid_phone_number('BANK-ALERT')) as $sender) {
        $this->assertSame(0, engagements_get_user_id_for_mobile_phone($sender));
      }
      $this->assertSame(self::TEST_USER_ID + 1, engagements_get_user_id_for_mobile_phone($number));
    }
    finally {
      db_query('DELETE FROM user_attributes WHERE user_id IN (?, ?)', array(self::TEST_USER_ID, self::TEST_USER_ID + 1));
    }
  }
}
