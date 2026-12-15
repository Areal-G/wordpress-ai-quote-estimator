<?php
/**
 * Settings, the encrypted API key and the webhook address check.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Http\Webhook_Url;
use AlderFinch\Estimates\Secret_Box;
use AlderFinch\Estimates\Settings;

/**
 * Each field's sanitize rule keeps the saved value when the new one is wrong, and says why.
 */
final class SettingsTest extends Test_Case {

	/**
	 * Settings over a box with fixed keys.
	 */
	private function settings(): Settings {
		return new Settings( Secret_Box::from_site_salts() );
	}

	/**
	 * The messages add_settings_error() recorded, keyed by code.
	 *
	 * @return array<string, string>
	 */
	private static function errors(): array {
		$errors = array();

		foreach ( get_settings_errors( Settings::OPTION ) as $error ) {
			$errors[ $error['code'] ] = $error['message'];
		}

		return $errors;
	}

	/**
	 * Forgets the recorded settings messages.
	 */
	private static function clear_errors(): void {
		global $wp_settings_errors;
		$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Clears messages between tests.
	}

	public function set_up(): void {
		parent::set_up();

		self::clear_errors();
	}

	public function test_secret_box_round_trip(): void {
		$box    = Secret_Box::from_site_salts();
		$secret = $box->encrypt( self::API_KEY );

		$this->assertNotSame( self::API_KEY, $secret );
		$this->assertStringNotContainsString( '4f2a', $secret );
		$this->assertSame( self::API_KEY, $box->decrypt( $secret ) );
		$this->assertNotSame( $secret, $box->encrypt( self::API_KEY ), 'Each encryption uses a new nonce.' );
	}

	public function test_secret_box_refuses_changed_or_foreign_text(): void {
		$box    = Secret_Box::from_site_salts();
		$secret = $box->encrypt( self::API_KEY );
		$bytes  = (string) base64_decode( substr( $secret, strlen( Secret_Box::PREFIX ) ), true );

		$bytes[ strlen( $bytes ) - 1 ] = chr( ord( $bytes[ strlen( $bytes ) - 1 ] ) ^ 1 );

		$this->assertNull( $box->decrypt( Secret_Box::PREFIX . base64_encode( $bytes ) ) );
		$this->assertNull( ( new Secret_Box( 'other salts' ) )->decrypt( $secret ) );
		$this->assertNull( $box->decrypt( 'not base64 !' ) );
		$this->assertNull( $box->decrypt( '' ) );
	}

	public function test_new_values_use_the_keyed_derivation_and_old_ones_stay_readable(): void {
		$box     = new Secret_Box( 'site salts' );
		$current = $box->encrypt( self::API_KEY );

		// A value from version 1: no prefix, key = unkeyed BLAKE2b of the context and the salts.
		$nonce  = str_repeat( "\1", SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$key    = sodium_crypto_generichash( 'af-estimates|api-key|v1site salts', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
		$legacy = base64_encode( $nonce . sodium_crypto_secretbox( self::API_KEY, $nonce, $key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Builds a stored value.

		$this->assertStringStartsWith( 'v2:', $current );
		$this->assertSame( self::API_KEY, $box->decrypt( $current ) );
		$this->assertSame( self::API_KEY, $box->decrypt( $legacy ) );
		$this->assertNull( $box->decrypt( Secret_Box::PREFIX . $legacy ), 'A version 1 value is not read with the new key.' );
	}

	/**
	 * Constant values and whether the salts count as set in wp-config.php.
	 *
	 * @return array<string, array{0: array<string, string>, 1: bool}>
	 */
	public function salts_provider(): array {
		$all = array(
			'AUTH_KEY'         => 'a',
			'AUTH_SALT'        => 'b',
			'SECURE_AUTH_KEY'  => 'c',
			'SECURE_AUTH_SALT' => 'd',
		);

		return array(
			'all set'       => array( $all, true ),
			'one missing'   => array( array_diff_key( $all, array( 'SECURE_AUTH_SALT' => true ) ), false ),
			'one empty'     => array( array( 'AUTH_SALT' => '' ) + $all, false ),
			'sample phrase' => array( array( 'AUTH_KEY' => 'put your unique phrase here' ) + $all, false ),
		);
	}

	/**
	 * The settings page warns unless all four keys and salts are in wp-config.php.
	 *
	 * @dataProvider salts_provider
	 *
	 * @param array<string, string> $constants Defined constants.
	 * @param bool                  $expected  Whether the salts count as set.
	 */
	public function test_salts_count_only_when_all_four_are_set_in_config( array $constants, bool $expected ): void {
		$this->assertSame( $expected, Secret_Box::salts_in_config( static fn( string $name ): ?string => $constants[ $name ] ?? null ) );
	}

	public function test_the_api_key_is_stored_encrypted(): void {
		$stored = (string) get_option( Settings::API_KEY_OPTION );

		$this->assertNotSame( '', $stored );
		$this->assertStringNotContainsString( self::API_KEY, $stored );
		$this->assertSame( self::API_KEY, $this->settings()->api_key() );
		$this->assertSame( 'saved', $this->settings()->api_key_source() );
		$this->assertSame( '4f2a', $this->settings()->api_key_hint() );
	}

	public function test_a_key_saved_with_other_salts_is_unreadable(): void {
		update_option( Settings::API_KEY_OPTION, ( new Secret_Box( 'old salts' ) )->encrypt( self::API_KEY ) );

		$this->assertSame( 'unreadable', $this->settings()->api_key_source() );
		$this->assertSame( '', $this->settings()->api_key() );
	}

	public function test_a_key_entered_in_the_form_is_saved_encrypted(): void {
		update_option( Settings::OPTION, $this->settings()->sanitize( array( 'api_key' => '  sk-ant-new-key-111111111111111111119999  ' ) ) );

		$this->assertSame( 'sk-ant-new-key-111111111111111111119999', $this->settings()->api_key() );
		$this->assertArrayNotHasKey( 'api_key', $this->settings()->sanitize( array() ) );
	}

	public function test_a_key_that_does_not_look_like_a_key_is_refused(): void {
		$this->settings()->sanitize( array( 'api_key' => 'short' ) );

		$this->assertSame( self::API_KEY, $this->settings()->api_key() );
		$this->assertArrayHasKey( 'af_estimates_api_key', self::errors() );
	}

	/**
	 * The wp-config.php constant wins over the saved key, and the form says so.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_constant_wins_over_the_saved_key(): void {
		define( 'AF_ESTIMATES_API_KEY', 'sk-ant-from-wp-config-0000000000000000c0de' );

		$this->assertSame( 'sk-ant-from-wp-config-0000000000000000c0de', $this->settings()->api_key() );
		$this->assertSame( 'constant', $this->settings()->api_key_source() );
		$this->assertSame( 'c0de', $this->settings()->api_key_hint() );

		$this->settings()->sanitize( array( 'api_key' => 'sk-ant-typed-in-the-form-000000000000000' ) );
		$this->assertArrayHasKey( 'af_estimates_api_key', self::errors() );
		$this->assertSame( 'sk-ant-from-wp-config-0000000000000000c0de', $this->settings()->api_key() );
	}

	public function test_valid_values_are_saved(): void {
		add_filter( 'af_estimates_allow_local_webhooks', '__return_true' );

		$values = $this->settings()->sanitize(
			array(
				'model'            => 'claude-sonnet-5-5',
				'business'         => "  Kitchens and baths.\n<b>No roofs.</b>  ",
				'service_area'     => '984*, 983, 98501',
				'webhook_url'      => 'http://n8n:5678/webhook/lead',
				'webhook_secret'   => 'a-new-secret-1234',
				'webhook_auth'     => 'header',
				'notify_email'     => 'sam@alderfinch.example',
				'phone'            => '(253) 555-0142',
				'visitor_limit'    => '3',
				'site_limit'       => '120',
				'retention_months' => '24',
				'booking_url'      => 'https://alderfinch.example/book',
			)
		);

		$this->assertSame( array(), self::errors() );
		$this->assertSame( 'claude-sonnet-5-5', $values['model'] );
		$this->assertSame( "Kitchens and baths.\nNo roofs.", $values['business'] );
		$this->assertSame( array( '984', '983', '98501' ), $values['service_area'] );
		$this->assertSame( 'http://n8n:5678/webhook/lead', $values['webhook_url'] );
		$this->assertSame( 'a-new-secret-1234', $values['webhook_secret'] );
		$this->assertSame( 'header', $values['webhook_auth'] );
		$this->assertSame( 3, $values['visitor_limit'] );
		$this->assertSame( 120, $values['site_limit'] );
		$this->assertSame( 24, $values['retention_months'] );
		$this->assertSame( '984*, 983*, 98501', Settings::format_service_area( $values['service_area'] ) );
	}

	/**
	 * Wrong values and the field they belong to.
	 *
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public function invalid_provider(): array {
		return array(
			'unknown model'        => array( 'model', 'gpt-5' ),
			'business too long'    => array( 'business', str_repeat( 'a', 801 ) ),
			'service area words'   => array( 'service_area', 'Tacoma' ),
			'ftp webhook'          => array( 'webhook_url', 'ftp://example.com/hook' ),
			'public http webhook'  => array( 'webhook_url', 'http://example.com/hook' ),
			'webhook with a login' => array( 'webhook_url', 'https://user:pass@example.com/hook' ),
			'private host'         => array( 'webhook_url', 'http://192.168.1.20/hook' ),
			'docker name'          => array( 'webhook_url', 'http://n8n:5678/webhook/lead' ),
			'metadata address'     => array( 'webhook_url', 'http://169.254.169.254/latest/meta-data' ),
			'short secret'         => array( 'webhook_secret', 'short' ),
			'unknown auth mode'    => array( 'webhook_auth', 'basic' ),
			'secret with spaces'   => array( 'webhook_secret', 'has some spaces' ),
			'bad email'            => array( 'notify_email', 'sam at example' ),
			'visitor limit zero'   => array( 'visitor_limit', '0' ),
			'visitor limit text'   => array( 'visitor_limit', 'five' ),
			'visitor limit high'   => array( 'visitor_limit', '101' ),
			'site limit fraction'  => array( 'site_limit', '1.5' ),
			'retention not listed' => array( 'retention_months', '7' ),
			'booking javascript'   => array( 'booking_url', 'javascript:alert(1)' ),
		);
	}

	/**
	 * A wrong value keeps the saved one and adds a message for its field.
	 *
	 * @dataProvider invalid_provider
	 *
	 * @param string $field Field.
	 * @param mixed  $value Wrong value.
	 */
	public function test_wrong_values_keep_the_saved_value( string $field, mixed $value ): void {
		$before = $this->settings()->all();
		$after  = $this->settings()->sanitize( array( $field => $value ) );

		// A secret is never in the saved values; a rejected one is not added for store_secrets() to save.
		$this->assertSame( $before[ $field ] ?? null, $after[ $field ] ?? null );
		$this->assertArrayHasKey( 'af_estimates_' . $field, self::errors() );
	}

	public function test_the_webhook_message_names_the_schemes(): void {
		$this->settings()->sanitize( array( 'webhook_url' => 'ftp://example.com/hook' ) );

		$this->assertStringContainsString( 'https://', self::errors()['af_estimates_webhook_url'] );

		add_filter( 'af_estimates_allow_local_webhooks', '__return_true' );
		self::clear_errors();
		$this->settings()->sanitize( array( 'webhook_url' => 'ftp://example.com/hook' ) );
		$this->assertStringContainsString( 'http://n8n:5678', self::errors()['af_estimates_webhook_url'], 'With local webhooks on, the message names the local form.' );
	}

	public function test_an_empty_secret_keeps_the_saved_one_and_the_box_clears_it(): void {
		$this->assertArrayNotHasKey( 'webhook_secret', $this->settings()->sanitize( array( 'webhook_secret' => '' ) ) );
		$this->assertSame( '', $this->settings()->sanitize( array( 'clear_webhook_secret' => '1' ) )['webhook_secret'] );

		update_option( Settings::OPTION, $this->settings()->sanitize( array( 'webhook_secret' => '' ) ) );
		$this->assertSame( self::SECRET, $this->settings()->webhook_secret() );

		update_option( Settings::OPTION, $this->settings()->sanitize( array( 'clear_webhook_secret' => '1' ) ) );
		$this->assertSame( '', $this->settings()->webhook_secret() );
		$this->assertFalse( get_option( Settings::WEBHOOK_SECRET_OPTION ) );
	}

	public function test_the_webhook_secret_and_api_key_are_stored_encrypted(): void {
		update_option(
			Settings::OPTION,
			$this->settings()->sanitize(
				array(
					'webhook_secret' => 'a-new-secret-1234',
					'api_key'        => 'sk-ant-typed-in-the-form-00000000000000beef',
				)
			)
		);

		$stored = get_option( Settings::OPTION );
		$this->assertIsArray( $stored );
		$this->assertArrayNotHasKey( 'webhook_secret', $stored );
		$this->assertArrayNotHasKey( 'api_key', $stored );
		$this->assertStringNotContainsString( 'a-new-secret-1234', (string) get_option( Settings::WEBHOOK_SECRET_OPTION ) );
		$this->assertSame( 'a-new-secret-1234', $this->settings()->webhook_secret() );
		$this->assertSame( 'sk-ant-typed-in-the-form-00000000000000beef', $this->settings()->api_key() );
	}

	public function test_sanitizing_writes_nothing(): void {
		$this->settings()->sanitize( array( 'api_key' => 'sk-ant-typed-in-the-form-00000000000000beef' ) );

		$this->assertSame( self::API_KEY, $this->settings()->api_key(), 'The key is stored when the settings are saved, not while they are checked.' );
	}

	public function test_a_plain_secret_from_an_older_version_is_encrypted_on_upgrade(): void {
		remove_all_filters( 'pre_update_option_' . Settings::OPTION );
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'webhook_secret' => 'old-plain-secret' ) ) );
		$legacy = get_option( Settings::OPTION );
		$this->assertIsArray( $legacy );
		unset( $legacy['webhook_auth'] );
		update_option( Settings::OPTION, $legacy );
		delete_option( Settings::WEBHOOK_SECRET_OPTION );

		\AlderFinch\Estimates\Installer::encrypt_webhook_secret();

		$stored = get_option( Settings::OPTION );
		$this->assertIsArray( $stored );
		$this->assertArrayNotHasKey( 'webhook_secret', $stored );
		$this->assertSame( 'old-plain-secret', $this->settings()->webhook_secret() );
		$this->assertSame( Settings::WEBHOOK_AUTH_HEADER, $this->settings()->webhook_auth(), 'Older versions sent the header, so the receiver keeps working.' );
	}

	public function test_saving_through_the_settings_api_uses_the_sanitizer(): void {
		( new \AlderFinch\Estimates\Admin\Settings_Page( \AlderFinch\Estimates\Plugin::instance() ) )->register_setting();

		update_option( Settings::OPTION, array_merge( $this->settings()->all(), array( 'webhook_url' => 'gopher://old.example' ) ) );

		$this->assertSame( self::WEBHOOK_URL, $this->settings()->webhook_url() );
	}

	public function test_empty_values_fall_back(): void {
		update_option(
			Settings::OPTION,
			array_merge(
				$this->settings()->all(),
				array(
					'notify_email' => '',
					'booking_url'  => '',
				)
			)
		);

		$this->assertSame( get_option( 'admin_email' ), $this->settings()->notify_email() );
		$this->assertSame( home_url( '/about/#visit' ), $this->settings()->booking_url() );
	}

	/**
	 * Webhook addresses, without and with local webhooks allowed.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: bool}>
	 */
	public function url_provider(): array {
		return array(
			'https'             => array( 'https://hooks.example.com/lead', true, true ),
			'docker name'       => array( 'http://n8n:5678/webhook/lead', false, true ),
			'stand-in'          => array( 'http://stub-ai:8641/webhook/lead', false, true ),
			'localhost'         => array( 'http://localhost:5678/webhook', false, true ),
			'private ip'        => array( 'http://192.168.1.20/hook', false, true ),
			'private ip https'  => array( 'https://10.0.0.5/hook', false, true ),
			'loopback'          => array( 'http://127.0.0.1:8641/hook', false, true ),
			'dot test'          => array( 'http://crm.test/hook', false, true ),
			'docker internal'   => array( 'http://host.docker.internal:8641/', false, true ),
			'metadata ip'       => array( 'http://169.254.169.254/latest/meta-data/', false, false ),
			'metadata ip https' => array( 'https://169.254.169.254/', false, false ),
			'metadata name'     => array( 'http://metadata.google.internal/', false, false ),
			'metadata ipv6'     => array( 'http://[fd00:ec2::254]/', false, false ),
			'public http'       => array( 'http://example.com/hook', false, false ),
			'public ip http'    => array( 'http://8.8.8.8/hook', false, false ),
			'ftp'               => array( 'ftp://example.com/', false, false ),
			'no scheme'         => array( 'example.com/hook', false, false ),
			'user info'         => array( 'https://a:b@example.com/', false, false ),
			'javascript'        => array( 'javascript:alert(1)', false, false ),
		);
	}

	/**
	 * Only https to a public host; private hosts and plain http to them only when local webhooks are allowed; cloud
	 * metadata addresses never.
	 *
	 * @dataProvider url_provider
	 *
	 * @param string $url       Address.
	 * @param bool   $allowed   Whether it is allowed by default.
	 * @param bool   $allowed_local Whether it is allowed with local webhooks on.
	 */
	public function test_webhook_addresses( string $url, bool $allowed, bool $allowed_local ): void {
		$this->assertSame( $allowed, Webhook_Url::is_allowed( $url ) );

		add_filter( 'af_estimates_allow_local_webhooks', '__return_true' );
		$this->assertSame( $allowed_local, Webhook_Url::is_allowed( $url ) );
	}
}
