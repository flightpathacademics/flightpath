<?php

require_once __DIR__ . '/bootstrap.php';

/**
 * Tests how new installations generate their secrets, and how cron.php checks
 * its token.
 *
 * install.php and cron.php run as soon as they are loaded (install.php starts
 * the installer and cron.php runs cron), so these tests read their source.
 * install_get_random_string() is copied out of install.php and run.
 */
class InstallSecretsTest extends FlightPathTestCase {

  /**
   * Returns the source of a file in the FlightPath root directory.
   *
   * @param string $filename
   *   The file name, such as "install.php".
   *
   * @return string
   *   The file's contents.
   */
  private function getRootFileSource(string $filename): string {
    $source = file_get_contents(__DIR__ . '/../' . $filename);
    $this->assertIsString($source);

    return $source;
  }

  /**
   * Defines install_get_random_string() from install.php's source, so the
   * real generator can be exercised without running the installer.
   */
  private function loadInstallGetRandomString(): void {
    if (function_exists('install_get_random_string')) {
      return;
    }

    $source = $this->getRootFileSource('install.php');
    $found = preg_match('/^function install_get_random_string\(.*?^\}/ms', $source, $matches);
    $this->assertSame(1, $found, 'install_get_random_string() was not found in install.php.');

    eval($matches[0]);
  }

  /**
   * Ensures new installations get a cron token from a secure random source,
   * not from md5(time()), which can be guessed from the install date.
   */
  public function testInstallerGeneratesCronTokenFromSecureRandomBytes(): void {
    $source = $this->getRootFileSource('install.php');

    $this->assertStringContainsString('"%CRON_SECURITY_TOKEN%", bin2hex(random_bytes(32))', $source);
    $this->assertStringNotContainsString('md5(time())', $source);
  }

  /**
   * Ensures the encryption key string generator uses random_int(), not
   * mt_rand(), whose small seed makes its output guessable.
   */
  public function testInstallerRandomStringUsesSecureGenerator(): void {
    $source = $this->getRootFileSource('install.php');
    preg_match('/^function install_get_random_string\(.*?^\}/ms', $source, $matches);

    $this->assertNotEmpty($matches[0] ?? '');
    $this->assertStringContainsString('random_int(', $matches[0]);
    $this->assertStringNotContainsString('mt_rand(', $matches[0]);
    $this->assertStringContainsString('"%ENCRYPTION_KEY_STRING%", install_get_random_string(99)', $source);
  }

  /**
   * Confirms the generated encryption key string has the requested length,
   * uses only characters that are safe inside the double-quoted settings.php
   * line (no quotes, backslashes or $), and differs between calls.
   */
  public function testInstallerRandomStringHasExpectedLengthAndCharacters(): void {
    $this->loadInstallGetRandomString();

    $first = install_get_random_string(99);
    $second = install_get_random_string(99);

    $this->assertSame(99, strlen($first));
    $this->assertSame(32, strlen(install_get_random_string(32)));
    $this->assertMatchesRegularExpression('/^[0-9a-zA-Z!@^&#%*]+$/', $first);
    $this->assertNotSame($first, $second);
  }

  /**
   * Ensures the installer refuses to continue without the OpenSSL extension and
   * AES-256-GCM, which encrypted session strings (fp_session_str) need.
   */
  public function testInstallerRequiresSessionStringEncryption(): void {
    $source = $this->getRootFileSource('install.php');
    $found = preg_match('/^function install_check_requirements\(.*?^\}/ms', $source, $matches);
    $this->assertSame(1, $found, 'install_check_requirements() was not found in install.php.');

    $this->assertStringContainsString('fp_session_str_encryption_available()', $matches[0]);
  }

  /**
   * Ensures cron.php compares its token in constant time with hash_equals(),
   * and refuses a blank token or a blank configured token.
   */
  public function testCronComparesTokenWithHashEquals(): void {
    $source = $this->getRootFileSource('cron.php');

    $this->assertStringContainsString('hash_equals($site_cron_token, $token)', $source);
    $this->assertStringContainsString("\$token == ''", $source);
    $this->assertStringContainsString("\$site_cron_token == ''", $source);
    $this->assertStringNotContainsString('$token != ', $source);
  }

  /**
   * New settings files explain how to allow calendar feeds from the school's own network, but do not allow any.
   */
  public function testSettingsTemplateDescribesPrivateCalendarServers(): void {
    $source = $this->getRootFileSource('install.php');

    $this->assertStringContainsString('// $system_settings["calendar_private_feed_hosts"] = array(', $source);
    $this->assertDoesNotMatchRegularExpression('/^\s*\$system_settings\["calendar_private_feed_hosts"\]/m', $source);
  }

}
