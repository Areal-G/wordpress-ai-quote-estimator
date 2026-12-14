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

	public function set_up(): void {
		parent::set_up();

		global $wp_settings_errors;
		$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Clears messages between tests.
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
		$bytes  = (string) base64_decode( $secret, true );

		$bytes[ strlen( $bytes ) - 1 ] = chr( ord( $bytes[ strlen( $bytes ) - 1 ] ) ^ 1 );

		$this->assertNull( $box->decrypt( base64_encode( $bytes ) ) );
		$this->assertNull( ( new Secret_Box( 'other salts' ) )->decrypt( $secret ) );
		$this->assertNull( $box->decrypt( 'not base64 !' ) );
		$this->assertNull( $box->decrypt( '' ) );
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
		$this->settings()->sanitize( array( 'api_key' => '  sk-ant-new-key-111111111111111111119999  ' ) );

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
		$values = $this->settings()->sanitize(
			array(
				'model'            => 'claude-sonnet-5-5',
				'business'         => "  Kitchens and baths.\n<b>No roofs.</b>  ",
				'service_area'     => '984*, 983, 98501',
				'webhook_url'      => 'http://n8n:5678/webhook/lead',
				'webhook_secret'   => 'a-new-secret-1234',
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
			'short secret'         => array( 'webhook_secret', 'short' ),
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

		$this->assertSame( $before[ $field ], $after[ $field ] );
		$this->assertArrayHasKey( 'af_estimates_' . $field, self::errors() );
	}

	public function test_the_webhook_message_names_the_schemes(): void {
		$this->settings()->sanitize( array( 'webhook_url' => 'ftp://example.com/hook' ) );

		$this->assertMatchesRegularExpression( '/webhook URL.*https?:\/\//i', self::errors()['af_estimates_webhook_url'] );
	}

	public function test_an_empty_secret_keeps_the_saved_one_and_the_box_clears_it(): void {
		$this->assertSame( self::SECRET, $this->settings()->sanitize( array( 'webhook_secret' => '' ) )['webhook_secret'] );
		$this->assertSame( '', $this->settings()->sanitize( array( 'clear_webhook_secret' => '1' ) )['webhook_secret'] );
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
	 * Webhook addresses.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function url_provider(): array {
		return array(
			'https'           => array( 'https://hooks.example.com/lead', true ),
			'docker name'     => array( 'http://n8n:5678/webhook/lead', true ),
			'stand-in'        => array( 'http://stub-ai:8641/webhook/lead', true ),
			'localhost'       => array( 'http://localhost:5678/webhook', true ),
			'private ip'      => array( 'http://192.168.1.20/hook', true ),
			'loopback'        => array( 'http://127.0.0.1:8641/hook', true ),
			'dot test'        => array( 'http://crm.test/hook', true ),
			'docker internal' => array( 'http://host.docker.internal:8641/', true ),
			'public http'     => array( 'http://example.com/hook', false ),
			'public ip http'  => array( 'http://8.8.8.8/hook', false ),
			'ftp'             => array( 'ftp://example.com/', false ),
			'no scheme'       => array( 'example.com/hook', false ),
			'user info'       => array( 'https://a:b@example.com/', false ),
			'javascript'      => array( 'javascript:alert(1)', false ),
		);
	}

	/**
	 * Only https, or http to a local or Docker host.
	 *
	 * @dataProvider url_provider
	 *
	 * @param string $url     Address.
	 * @param bool   $allowed Whether it is allowed.
	 */
	public function test_webhook_addresses( string $url, bool $allowed ): void {
		$this->assertSame( $allowed, Webhook_Url::is_allowed( $url ) );
	}
}
