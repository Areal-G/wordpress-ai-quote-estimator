<?php
/**
 * Shared helpers for the plugin's tests.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Pricing\Price_Book;
use AlderFinch\Estimates\Settings;

/**
 * Every outgoing HTTP request is answered here: recorded Messages API answers, a webhook that answers as told, and
 * a failure for anything else, so no test can reach a real server.
 */
abstract class Test_Case extends \WP_UnitTestCase {

	public const API_KEY     = 'sk-ant-test-0000000000000000000000004f2a';
	public const WEBHOOK_URL = 'https://hooks.example.com/lead';
	public const SECRET      = 'shared-secret-for-tests';

	/**
	 * Requests sent to the Messages API: url and args.
	 *
	 * @var list<array{url: string, args: array<string, mixed>}>
	 */
	protected array $api_calls = array();

	/**
	 * Requests sent to the webhook: url and args.
	 *
	 * @var list<array{url: string, args: array<string, mixed>}>
	 */
	protected array $webhook_calls = array();

	/**
	 * Answers the Messages API gives, oldest first; the last one repeats.
	 *
	 * @var list<array<string, mixed>|\WP_Error>
	 */
	protected array $api_answers = array();

	/**
	 * What the webhook answers.
	 *
	 * @var array<string, mixed>|\WP_Error
	 */
	protected array|\WP_Error $webhook_answer = array();

	/**
	 * Emails sent through wp_mail.
	 *
	 * @var list<array<string, mixed>>
	 */
	protected array $mails = array();

	/**
	 * Whether wp_mail should fail.
	 *
	 * @var bool
	 */
	protected bool $mail_fails = false;

	/**
	 * Sets up the stand-ins and default settings.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->api_calls      = array();
		$this->webhook_calls  = array();
		$this->api_answers    = array( $this->claude_answer( 'kitchen-galley' ) );
		$this->webhook_answer = self::http_answer( 202, 'Accepted' );
		$this->mails          = array();
		$this->mail_fails     = false;

		add_filter( 'pre_http_request', array( $this, 'answer_http' ), 10, 3 );
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
		// Webhook hosts resolve to a public address without asking DNS; tests that need another answer replace it.
		add_filter( 'af_estimates_webhook_host_ips', static fn(): array => array( '93.184.215.14' ) );

		// The database is rolled back between tests without the option hooks, so the loaded copy is dropped too.
		Price_Book::flush();
		update_option( Price_Book::OPTION, Price_Book::bundled()->to_array(), false );
		update_option(
			Settings::OPTION,
			array_merge(
				Settings::defaults(),
				array(
					'webhook_url'    => self::WEBHOOK_URL,
					'webhook_secret' => self::SECRET,
				)
			),
			false
		);
		Plugin::instance()->settings()->save_api_key( self::API_KEY );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
	}

	/**
	 * Removes the stand-ins.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer_http' ), 10 );
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10 );
		remove_all_filters( 'af_estimates_webhook_host_ips' );
		remove_all_filters( 'af_estimates_allow_local_webhooks' );
		unset( $_GET, $_POST, $_REQUEST );
		unset( $_SERVER['REQUEST_METHOD'] );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();

		parent::tear_down();
	}

	/**
	 * The pre_http_request stand-in.
	 *
	 * @param false|array<string, mixed>|\WP_Error $pre  Earlier answer.
	 * @param array<string, mixed>                 $args Request arguments.
	 * @param string                               $url  Request URL.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function answer_http( $pre, array $args, string $url ) {
		if ( str_ends_with( (string) wp_parse_url( $url, PHP_URL_PATH ), '/v1/messages' ) ) {
			$this->api_calls[] = array(
				'url'  => $url,
				'args' => $args,
			);

			return count( $this->api_answers ) > 1 ? array_shift( $this->api_answers ) : $this->api_answers[0];
		}

		if ( str_starts_with( $url, 'https://hooks.example.com/' ) || str_starts_with( $url, 'http://n8n:5678/' ) ) {
			$this->webhook_calls[] = array(
				'url'  => $url,
				'args' => $args,
			);

			return $this->webhook_answer;
		}

		return new \WP_Error( 'af_tests_offline', 'Tests make no real HTTP requests: ' . $url );
	}

	/**
	 * The pre_wp_mail stand-in.
	 *
	 * @param null|bool            $short_circuit Earlier answer.
	 * @param array<string, mixed> $atts          Mail arguments.
	 */
	public function catch_mail( $short_circuit, array $atts ): bool {
		if ( $this->mail_fails ) {
			return false;
		}

		$this->mails[] = $atts;

		return true;
	}

	/**
	 * Runs the email jobs WP-Cron has waiting, as the cron run started after a request would.
	 */
	protected function run_email_jobs(): void {
		foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks[ \AlderFinch\Estimates\Mailer::HOOK ] ?? array() as $event ) {
				wp_unschedule_event( (int) $timestamp, \AlderFinch\Estimates\Mailer::HOOK, $event['args'] );
				do_action_ref_array( \AlderFinch\Estimates\Mailer::HOOK, $event['args'] );
			}
		}
	}

	/**
	 * Moves a lead and its history back in time.
	 *
	 * @param int $lead_id Lead id.
	 * @param int $seconds How far back.
	 */
	protected static function backdate_lead( int $lead_id, int $seconds ): void {
		global $wpdb;

		$then = gmdate( 'Y-m-d H:i:s', time() - $seconds );
		$wpdb->update( \AlderFinch\Estimates\Data\Schema::leads_table(), array( 'created_at' => $then ), array( 'id' => $lead_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test setup.
		$wpdb->update( \AlderFinch\Estimates\Data\Schema::events_table(), array( 'created_at' => $then ), array( 'lead_id' => $lead_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test setup.
	}

	/**
	 * A recorded Messages API answer as an HTTP response.
	 *
	 * @param string $fixture Fixture name, such as kitchen-galley.
	 * @return array<string, mixed>
	 */
	protected function claude_answer( string $fixture ): array {
		return self::http_answer( 200, 'OK', (string) wp_json_encode( self::fixture( $fixture ) ), array( 'request-id' => 'req_test_' . str_replace( '-', '_', $fixture ) ) );
	}

	/**
	 * A recorded Messages API answer, decoded.
	 *
	 * @param string $fixture Fixture name.
	 * @return array<string, mixed>
	 */
	public static function fixture( string $fixture ): array {
		$json = (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/claude/' . $fixture . '.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.

		return (array) json_decode( $json, true );
	}

	/**
	 * The model's JSON output from a fixture, decoded.
	 *
	 * @param string $fixture Fixture name.
	 * @return array<string, mixed>
	 */
	public static function fixture_output( string $fixture ): array {
		foreach ( self::fixture( $fixture )['content'] as $block ) {
			if ( 'text' === $block['type'] ) {
				return (array) json_decode( $block['text'], true );
			}
		}

		return array();
	}

	/**
	 * A fixture whose text block is replaced.
	 *
	 * @param string               $text    New text.
	 * @param array<string, mixed> $changes Other top-level changes, such as stop_reason.
	 * @return array<string, mixed>
	 */
	protected function claude_answer_with_text( string $text, array $changes = array() ): array {
		$message = self::fixture( 'kitchen-galley' );

		foreach ( $message['content'] as $index => $block ) {
			if ( 'text' === $block['type'] ) {
				$message['content'][ $index ]['text'] = $text;
			}
		}

		return self::http_answer( 200, 'OK', (string) wp_json_encode( array_merge( $message, $changes ) ), array( 'request-id' => 'req_test_custom' ) );
	}

	/**
	 * An HTTP response in the shape wp_remote_post() returns.
	 *
	 * @param int                   $code    Status code.
	 * @param string                $message Reason phrase.
	 * @param string                $body    Body.
	 * @param array<string, string> $headers Headers, lower-case names.
	 * @return array<string, mixed>
	 */
	public static function http_answer( int $code, string $message, string $body = '', array $headers = array() ): array {
		return array(
			'headers'  => $headers,
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => $message,
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * A valid kitchen request, with changes.
	 *
	 * @param array<string, mixed> $changes Fields to change.
	 * @return array<string, mixed>
	 */
	protected function kitchen_request( array $changes = array() ): array {
		return array_merge(
			array(
				'project_type' => 'kitchen',
				'description'  => 'Galley kitchen, about 12 by 10 feet. New cabinets, quartz counters, LVP floor. We want to move the fridge to the other wall.',
				'home_built'   => '1960-1990',
				'start'        => '3-months',
				'zip'          => '98406',
				'finish'       => 'mid',
				'name'         => 'Jordan Reyes',
				'email'        => 'jordan@example.com',
				'phone'        => '(253) 555-0199',
				'consent'      => true,
				'website'      => '',
			),
			$changes
		);
	}

	/**
	 * Saves a lead directly, for admin and privacy tests.
	 *
	 * @param array<string, mixed> $columns Column values.
	 * @return array<string, mixed>
	 */
	protected function make_lead( array $columns = array() ): array {
		return ( new Lead_Repository() )->create(
			array_merge(
				array(
					'token_hash'     => 'hash',
					'project_type'   => 'kitchen',
					'description'    => 'Galley kitchen, about 12 by 10 feet, new cabinets and counters.',
					'home_built'     => '1960-1990',
					'start_window'   => '3-months',
					'zip'            => '98406',
					'finish'         => 'mid',
					'name'           => 'Jordan Reyes',
					'email'          => 'jordan@example.com',
					'phone'          => '',
					'pricing'        => 'ai',
					'estimate_low'   => 30300,
					'estimate_high'  => 42700,
					'webhook_status' => 'delivered',
					'consent_at'     => gmdate( 'Y-m-d H:i:s' ),
				),
				$columns
			)
		);
	}

	/**
	 * Logs in a new user with a role.
	 *
	 * @param string $role Role.
	 */
	protected function log_in( string $role = 'administrator' ): int {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Makes redirects throw instead of exiting, so a handler can be run to its end.
	 */
	protected function catch_redirects(): void {
		add_filter(
			'wp_redirect',
			static function ( string $location ): string {
				throw new Redirect_Exception( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test exception.
			}
		);
	}

	/**
	 * Runs an admin handler and returns where it redirected.
	 *
	 * @param callable $handler Handler.
	 */
	protected function run_handler( callable $handler ): string {
		$this->catch_redirects();

		try {
			$handler();
		} catch ( Redirect_Exception $redirect ) {
			return $redirect->getMessage();
		}

		$this->fail( 'The handler did not redirect.' );
	}

	/**
	 * Makes the request a POST, and fills $_POST and $_REQUEST with a nonce for an action.
	 *
	 * @param string               $action Nonce action.
	 * @param array<string, mixed> $fields Other fields.
	 */
	protected function post( string $action, array $fields = array() ): void {
		$_POST                     = array_merge( array( '_wpnonce' => wp_create_nonce( $action ) ), $fields );
		$_REQUEST                  = $_POST;
		$_SERVER['REQUEST_METHOD'] = 'POST';
	}
}

/**
 * Thrown instead of a redirect in tests.
 */
final class Redirect_Exception extends \RuntimeException {
}
