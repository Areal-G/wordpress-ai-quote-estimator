<?php
/**
 * The estimate REST API.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Data\Event_Repository;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Data\Schema;
use AlderFinch\Estimates\Http\Webhook_Dispatcher;
use AlderFinch\Estimates\Mailer;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Settings;
use AlderFinch\Estimates\Visitor_Token;

/**
 * Every answer of /af-estimates/v1/estimates and its two sub-routes, as the contract describes them.
 */
final class RestApiTest extends Test_Case {

	/**
	 * Sends a POST to a route.
	 *
	 * @param string                $route  Route under the namespace.
	 * @param array<string, mixed>  $body   JSON body.
	 * @param string|null           $nonce  X-WP-Nonce; none when null, as a visitor sends.
	 * @param array<string, string> $headers Other headers, such as Origin.
	 */
	private function post_json( string $route, array $body, ?string $nonce = null, array $headers = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/af-estimates/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );

		if ( null !== $nonce ) {
			$request->set_header( 'X-WP-Nonce', $nonce );
		}

		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}

		$request->set_body( (string) wp_json_encode( $body ) );

		return rest_do_request( $request );
	}

	/**
	 * Data of a response.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @return array<string, mixed>
	 */
	private static function data( \WP_REST_Response $response ): array {
		return (array) json_decode( (string) wp_json_encode( $response->get_data() ), true );
	}

	/**
	 * How many leads are saved.
	 */
	private static function lead_count(): int {
		return ( new Lead_Repository() )->search( array() )['total'];
	}

	/**
	 * Changes settings.
	 *
	 * @param array<string, mixed> $changes Values to change.
	 */
	private static function set_settings( array $changes ): void {
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), $changes ) );
	}

	/**
	 * Posts the kitchen request and returns the data.
	 *
	 * @return array<string, mixed>
	 */
	private function kitchen_estimate(): array {
		$response = $this->post_json( '/estimates', $this->kitchen_request() );
		$this->assertSame( 200, $response->get_status() );

		return self::data( $response );
	}

	public function test_routes_are_registered(): void {
		$routes = rest_get_server()->get_routes( 'af-estimates/v1' );

		$this->assertArrayHasKey( '/af-estimates/v1/estimates', $routes );
		$this->assertArrayHasKey( '/af-estimates/v1/estimates/(?P<reference>AF-\d{4}-\d{4,6})/answers', $routes );
		$this->assertArrayHasKey( '/af-estimates/v1/estimates/(?P<reference>AF-\d{4}-\d{4,6})/email', $routes );
	}

	public function test_kitchen_estimate(): void {
		$data = $this->kitchen_estimate();

		$this->assertSame( 'estimate', $data['status'] );
		$this->assertMatchesRegularExpression( '/^AF-\d{4}-0001$/', $data['reference'] );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', $data['token'] );
		$this->assertSame( 30300, $data['low'] );
		$this->assertSame( 42700, $data['high'] );
		$this->assertSame( 'USD', $data['currency'] );
		$this->assertCount( 11, $data['items'] );
		$this->assertSame( 'demolition.kitchen', $data['items'][0]['key'] );
		$this->assertSame(
			array(
				'percent' => 12,
				'low'     => 3250,
				'high'    => 4572,
			),
			$data['management']
		);
		$this->assertCount( 3, $data['questions'] );
		$this->assertSame( 30, $data['valid_days'] );
		$this->assertTrue( $data['email_sent'] );
		$this->assertStringContainsString( 'Claude', $data['disclosure'] );
		$this->assertSame( 'Jordan Reyes', $data['name'] );
	}

	public function test_an_estimate_saves_the_lead_with_only_the_token_hash(): void {
		$data = $this->kitchen_estimate();
		$lead = ( new Lead_Repository() )->find_by_reference( $data['reference'] );

		$this->assertNotNull( $lead );
		$this->assertSame( 'new', $lead['status'] );
		$this->assertSame( 'ai', $lead['pricing'] );
		$this->assertSame( 30300, $lead['estimate_low'] );
		$this->assertNotSame( $data['token'], $lead['token_hash'] );
		$this->assertSame( Visitor_Token::hash( $data['token'] ), $lead['token_hash'] );
		$this->assertNotSame( '203.0.113.7', $lead['visitor_hash'] );
		$this->assertStringNotContainsString( '203.0.113.7', (string) wp_json_encode( $lead ) );
		$this->assertSame( 'req_test_kitchen_galley', Lead_Repository::decode( $lead['ai_meta'] )['request_id'] );
	}

	public function test_an_estimate_schedules_the_webhook_and_emails_owner_and_visitor(): void {
		$data = $this->kitchen_estimate();
		$lead = ( new Lead_Repository() )->find_by_reference( $data['reference'] );
		$this->assertNotNull( $lead );

		$this->assertSame( 'pending', $lead['webhook_status'] );
		$this->assertNotFalse( wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $lead['id'], 1 ) ) );
		$this->assertCount( 0, $this->webhook_calls, 'The visitor never waits on the webhook.' );

		$this->assertCount( 0, $this->mails, 'The visitor never waits on the mail server either.' );
		$this->assertNotFalse( wp_next_scheduled( Mailer::HOOK, array( $lead['id'], true ) ) );

		$this->run_email_jobs();

		$this->assertCount( 2, $this->mails );
		$this->assertSame( get_option( 'admin_email' ), $this->mails[0]['to'] );
		$this->assertStringContainsString( 'Jordan Reyes', $this->mails[0]['subject'] );
		$this->assertSame( 'jordan@example.com', $this->mails[1]['to'] );
		$this->assertStringContainsString( '$30,300', $this->mails[1]['message'] );
	}

	public function test_references_count_up(): void {
		$first  = $this->kitchen_estimate();
		$second = $this->kitchen_estimate();

		$this->assertSame( substr( $first['reference'], 0, 8 ) . '0002', $second['reference'] );
	}

	public function test_needs_detail_saves_nothing(): void {
		$this->api_answers = array( $this->claude_answer( 'needs-detail' ) );

		$data = self::data( $this->post_json( '/estimates', $this->kitchen_request() ) );

		$this->assertSame( 'needs_detail', $data['status'] );
		$this->assertCount( 1, $data['questions'] );
		$this->assertSame( 0, self::lead_count() );
		$this->assertCount( 0, $this->mails );
	}

	public function test_not_a_job_is_kept_but_not_sent_or_emailed(): void {
		$this->api_answers = array( $this->claude_answer( 'not-a-job' ) );

		$data  = self::data( $this->post_json( '/estimates', $this->kitchen_request() ) );
		$leads = ( new Lead_Repository() )->search( array() )['rows'];

		$this->assertSame( 'not_a_job', $data['status'] );
		$this->assertNotEmpty( $data['message'] );
		$this->assertCount( 1, $leads );
		$this->assertSame( 'not_a_job', $leads[0]['status'] );
		$this->assertSame( 'none', $leads[0]['pricing'] );
		$this->assertSame( 'not_sent', $leads[0]['webhook_status'] );
		$this->assertFalse( wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $leads[0]['id'], 1 ) ) );
		$this->assertCount( 0, $this->mails );
	}

	/**
	 * Failures that leave the lead to be priced by hand.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function by_hand_provider(): array {
		return array(
			'refusal'    => array( 'refusal' ),
			'timeout'    => array( 'timeout' ),
			'server 500' => array( '500' ),
			'no items'   => array( 'no_items' ),
		);
	}

	/**
	 * The visitor is told a person will price it, and the lead is kept.
	 *
	 * @dataProvider by_hand_provider
	 *
	 * @param string $kind Failure.
	 */
	public function test_failures_are_priced_by_hand( string $kind ): void {
		$answers           = array(
			'refusal'  => $this->claude_answer( 'refusal' ),
			'timeout'  => new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
			'500'      => self::http_answer( 500, 'Internal Server Error', '{}' ),
			'no_items' => $this->claude_answer_with_text( (string) wp_json_encode( array_merge( self::fixture_output( 'kitchen-galley' ), array( 'items' => array() ) ) ) ),
		);
		$this->api_answers = array( $answers[ $kind ] );

		$data = self::data( $this->post_json( '/estimates', $this->kitchen_request() ) );
		$lead = ( new Lead_Repository() )->find_by_reference( (string) $data['reference'] );

		$this->assertSame( 'price_by_hand', $data['status'] );
		$this->assertSame( 'unavailable', $data['reason'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\dT12:00:00[+-]\d\d:\d\d$/', $data['reply_by'] );
		$this->assertTrue( $data['email_sent'] );
		$this->assertNotNull( $lead );
		$this->assertSame( 'by_hand', $lead['pricing'] );
		$this->assertNull( $lead['estimate_low'] );
		$this->assertNotFalse( wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $lead['id'], 1 ) ) );
	}

	public function test_no_api_key_is_priced_by_hand_without_a_request(): void {
		delete_option( Settings::API_KEY_OPTION );

		$data = self::data( $this->post_json( '/estimates', $this->kitchen_request() ) );

		$this->assertSame( 'price_by_hand', $data['status'] );
		$this->assertCount( 0, $this->api_calls );
	}

	public function test_outside_the_service_area_is_saved_but_not_priced(): void {
		self::set_settings( array( 'service_area' => array( '984' ) ) );
		$data = self::data( $this->post_json( '/estimates', $this->kitchen_request( array( 'zip' => '10001' ) ) ) );

		$this->assertSame( 'price_by_hand', $data['status'] );
		$this->assertSame( 'outside_area', $data['reason'] );
		$this->assertCount( 0, $this->api_calls );
		$this->assertSame( 1, self::lead_count() );
	}

	public function test_an_empty_service_area_prices_every_zip(): void {
		self::set_settings( array( 'service_area' => array() ) );

		$this->assertSame( 'estimate', self::data( $this->post_json( '/estimates', $this->kitchen_request( array( 'zip' => '10001' ) ) ) )['status'] );
	}

	public function test_invalid_fields_get_one_message_each(): void {
		$response = $this->post_json(
			'/estimates',
			$this->kitchen_request(
				array(
					'description'  => 'Too short',
					'email'        => 'not-an-email',
					'zip'          => '9840',
					'project_type' => 'roof',
					'consent'      => false,
				)
			)
		);
		$data     = self::data( $response );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'af_invalid_request', $data['code'] );
		$this->assertSame( 400, $data['data']['status'] );
		$this->assertSame( array( 'project_type', 'description', 'zip', 'email', 'consent' ), array_keys( $data['data']['params'] ) );
		$this->assertSame( "Add a little more: what's changing and roughly how big the room is.", $data['data']['params']['description'] );
		$this->assertSame( 'Enter an email address like name@example.com.', $data['data']['params']['email'] );
		$this->assertSame( 'Check the box so we can send your description to our estimating assistant.', $data['data']['params']['consent'], 'Matches the form\'s own message.' );
		$this->assertSame( 0, self::lead_count() );
		$this->assertCount( 0, $this->api_calls );
	}

	public function test_missing_fields_are_reported(): void {
		$data = self::data( $this->post_json( '/estimates', array( 'description' => str_repeat( 'kitchen ', 10 ) ) ) );

		$this->assertSame( 'af_invalid_request', $data['code'] );
		$this->assertArrayHasKey( 'name', $data['data']['params'] );
		$this->assertArrayHasKey( 'home_built', $data['data']['params'] );
		$this->assertArrayHasKey( 'consent', $data['data']['params'] );
	}

	public function test_a_long_description_is_refused(): void {
		$data = self::data( $this->post_json( '/estimates', $this->kitchen_request( array( 'description' => str_repeat( 'a', 2001 ) ) ) ) );

		$this->assertSame( array( 'description' ), array_keys( $data['data']['params'] ) );
	}

	public function test_a_visitor_needs_no_nonce(): void {
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( 200, $this->post_json( '/estimates', $this->kitchen_request() )->get_status() );
	}

	public function test_a_bad_nonce_is_refused(): void {
		$response = $this->post_json( '/estimates', $this->kitchen_request(), 'not-a-nonce' );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'af_bad_nonce', self::data( $response )['code'] );
		$this->assertSame( 0, self::lead_count() );
	}

	public function test_a_logged_in_user_sends_a_valid_nonce(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( 200, $this->post_json( '/estimates', $this->kitchen_request(), wp_create_nonce( 'wp_rest' ) )->get_status() );
	}

	/**
	 * Origin and Referer headers, and whether they pass.
	 *
	 * @return array<string, array{0: array<string, string>, 1: bool}>
	 */
	public function origin_provider(): array {
		return array(
			'this site'             => array( array( 'Origin' => 'http://example.org' ), true ),
			'this site, https'      => array( array( 'Origin' => 'https://EXAMPLE.org' ), true ),
			'another site'          => array( array( 'Origin' => 'https://attacker.example' ), false ),
			'a lookalike subdomain' => array( array( 'Origin' => 'https://example.org.attacker.example' ), false ),
			'opaque origin'         => array( array( 'Origin' => 'null' ), false ),
			'referer from here'     => array( array( 'Referer' => 'http://example.org/estimate/' ), true ),
			'referer from away'     => array( array( 'Referer' => 'https://attacker.example/form' ), false ),
			'origin wins'           => array(
				array(
					'Origin'  => 'https://attacker.example',
					'Referer' => 'http://example.org/estimate/',
				),
				false,
			),
			'no header'             => array( array(), true ),
		);
	}

	/**
	 * Requests from another site are refused before anything is saved or priced.
	 *
	 * @dataProvider origin_provider
	 *
	 * @param array<string, string> $headers Headers.
	 * @param bool                  $allowed Whether the request goes through.
	 */
	public function test_requests_from_another_site_are_refused( array $headers, bool $allowed ): void {
		$response = $this->post_json( '/estimates', $this->kitchen_request(), null, $headers );

		if ( $allowed ) {
			$this->assertSame( 200, $response->get_status() );
			return;
		}

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'af_bad_origin', self::data( $response )['code'] );
		$this->assertSame( 0, self::lead_count() );
		$this->assertCount( 0, $this->api_calls );
	}

	public function test_block_config_has_a_nonce_only_for_logged_in_users(): void {
		$this->assertArrayNotHasKey( 'nonce', \AlderFinch\Estimates\block_config(), 'A cached page must not carry a nonce.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$config = \AlderFinch\Estimates\block_config();

		$this->assertArrayHasKey( 'nonce', $config );
		$this->assertNotFalse( wp_verify_nonce( $config['nonce'], 'wp_rest' ) );
	}

	public function test_the_honeypot_saves_and_sends_nothing(): void {
		$data = self::data( $this->post_json( '/estimates', $this->kitchen_request( array( 'website' => 'https://spam.example' ) ) ) );

		$this->assertSame( 'not_a_job', $data['status'] );
		$this->assertSame( 0, self::lead_count() );
		$this->assertCount( 0, $this->api_calls );
		$this->assertCount( 0, $this->mails );
	}

	public function test_the_visitor_limit_answers_429_with_retry_after(): void {
		self::set_settings( array( 'visitor_limit' => 1 ) );
		$this->kitchen_estimate();

		$response = $this->post_json( '/estimates', $this->kitchen_request() );
		$data     = self::data( $response );

		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( 'af_rate_limited', $data['code'] );
		$this->assertSame( "That's 1 estimate in an hour.", $data['message'] );
		$this->assertSame( 1, $data['data']['limit'] );
		$this->assertGreaterThan( 3500, $data['data']['retry_after'] );
		$this->assertLessThanOrEqual( 3600, $data['data']['retry_after'] );
		$this->assertCount( 1, $this->api_calls );
	}

	public function test_the_visitor_limit_message_is_plural(): void {
		self::set_settings( array( 'visitor_limit' => 2 ) );
		$this->kitchen_estimate();
		$this->kitchen_estimate();

		$this->assertSame( "That's 2 estimates in an hour.", self::data( $this->post_json( '/estimates', $this->kitchen_request() ) )['message'] );
	}

	public function test_another_visitor_has_their_own_limit(): void {
		self::set_settings( array( 'visitor_limit' => 1 ) );
		$this->kitchen_estimate();

		$_SERVER['REMOTE_ADDR'] = '198.51.100.20';

		$this->assertSame( 200, $this->post_json( '/estimates', $this->kitchen_request() )->get_status() );
	}

	public function test_one_ipv6_slash_64_shares_one_visitor_limit(): void {
		self::set_settings( array( 'visitor_limit' => 1 ) );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:5:6::10';
		$this->kitchen_estimate();

		$_SERVER['REMOTE_ADDR'] = '2001:db8:5:6:dead:beef:0:1';
		$this->assertSame( 429, $this->post_json( '/estimates', $this->kitchen_request() )->get_status() );

		$_SERVER['REMOTE_ADDR'] = '2001:db8:5:7::10';
		$this->assertSame( 200, $this->post_json( '/estimates', $this->kitchen_request() )->get_status() );
	}

	public function test_forwarded_headers_do_not_change_the_visitor(): void {
		self::set_settings( array( 'visitor_limit' => 1 ) );
		$this->kitchen_estimate();

		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.99';

		$this->assertSame( 429, $this->post_json( '/estimates', $this->kitchen_request() )->get_status() );

		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
	}

	public function test_the_site_limit_prices_by_hand_without_a_request(): void {
		self::set_settings( array( 'site_limit' => 1 ) );
		$this->kitchen_estimate();

		$_SERVER['REMOTE_ADDR'] = '198.51.100.20';
		$data                   = self::data( $this->post_json( '/estimates', $this->kitchen_request() ) );

		$this->assertSame( 'price_by_hand', $data['status'] );
		$this->assertSame( 'site_limit', $data['reason'] );
		$this->assertCount( 1, $this->api_calls );
		$this->assertSame( 2, self::lead_count() );
	}

	public function test_answers_reprice_the_estimate(): void {
		$estimate = $this->kitchen_estimate();
		$question = $estimate['questions'][0]['question'];

		$response = $this->post_json(
			'/estimates/' . $estimate['reference'] . '/answers',
			array(
				'token'   => $estimate['token'],
				'answers' => array( $question => 'Inside wall' ),
			)
		);
		$data     = self::data( $response );
		$lead     = ( new Lead_Repository() )->find_by_reference( $estimate['reference'] );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'estimate', $data['status'] );
		$this->assertSame( array( $question => 'Inside wall' ), $data['answers'] );
		$this->assertSame( $estimate['token'], $data['token'] );
		$this->assertCount( 2, $this->api_calls );
		$this->assertStringContainsString( 'Inside wall', json_decode( $this->api_calls[1]['args']['body'], true )['messages'][0]['content'] );
		$this->assertNotNull( $lead );
		$this->assertSame( array( $question => 'Inside wall' ), Lead_Repository::decode( $lead['answers'] ) );
	}

	public function test_answers_with_a_wrong_token_are_not_found(): void {
		$estimate = $this->kitchen_estimate();

		$response = $this->post_json(
			'/estimates/' . $estimate['reference'] . '/answers',
			array(
				'token'   => str_repeat( '0', 32 ),
				'answers' => array( $estimate['questions'][0]['question'] => 'Inside wall' ),
			)
		);

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'af_not_found', self::data( $response )['code'] );
		$this->assertCount( 1, $this->api_calls );
	}

	public function test_answers_for_an_unknown_reference_are_not_found(): void {
		$response = $this->post_json(
			'/estimates/AF-2026-9999/answers',
			array(
				'token'   => str_repeat( 'a', 32 ),
				'answers' => array( 'Which wall?' => 'Inside wall' ),
			)
		);

		$this->assertSame( 404, $response->get_status() );
	}

	public function test_answers_must_be_listed_options(): void {
		$estimate = $this->kitchen_estimate();

		$response = $this->post_json(
			'/estimates/' . $estimate['reference'] . '/answers',
			array(
				'token'   => $estimate['token'],
				'answers' => array( $estimate['questions'][0]['question'] => 'On the roof' ),
			)
		);
		$data     = self::data( $response );

		$this->assertSame( 400, $response->get_status() );
		$this->assertArrayHasKey( 'answers', $data['data']['params'] );
	}

	public function test_answers_that_fail_keep_the_earlier_estimate(): void {
		$estimate          = $this->kitchen_estimate();
		$this->api_answers = array( $this->claude_answer( 'refusal' ) );

		$data = self::data(
			$this->post_json(
				'/estimates/' . $estimate['reference'] . '/answers',
				array(
					'token'   => $estimate['token'],
					'answers' => array( $estimate['questions'][0]['question'] => 'Inside wall' ),
				)
			)
		);
		$lead = ( new Lead_Repository() )->find_by_reference( $estimate['reference'] );

		$this->assertSame( 'price_by_hand', $data['status'] );
		$this->assertNotNull( $lead );
		$this->assertSame( 30300, $lead['estimate_low'] );
	}

	public function test_email_resend_is_limited_to_one_per_ten_minutes(): void {
		$estimate = $this->kitchen_estimate();
		$route    = '/estimates/' . $estimate['reference'] . '/email';
		$lead     = ( new Lead_Repository() )->find_by_reference( $estimate['reference'] );
		$this->assertNotNull( $lead );
		$this->run_email_jobs();

		$response = $this->post_json( $route, array( 'token' => $estimate['token'] ) );
		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( 'af_rate_limited', self::data( $response )['code'] );
		$this->assertLessThanOrEqual( 600, self::data( $response )['data']['retry_after'] );

		self::backdate_lead( $lead['id'], 11 * MINUTE_IN_SECONDS );

		$response = $this->post_json( $route, array( 'token' => $estimate['token'] ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'sent'  => true,
				'email' => 'jordan@example.com',
			),
			self::data( $response )
		);
		$this->assertCount( 3, $this->mails );
	}

	public function test_email_resend_with_a_wrong_token_is_not_found(): void {
		$estimate = $this->kitchen_estimate();

		$this->assertSame( 404, $this->post_json( '/estimates/' . $estimate['reference'] . '/email', array( 'token' => str_repeat( 'f', 32 ) ) )->get_status() );
	}

	public function test_email_resend_reports_a_failed_send(): void {
		$this->mail_fails = true;
		$estimate         = $this->kitchen_estimate();
		$lead             = ( new Lead_Repository() )->find_by_reference( $estimate['reference'] );
		$this->assertNotNull( $lead );

		$this->assertTrue( $estimate['email_sent'], 'The copy is on its way; the cron run finds out if it fails.' );
		$this->run_email_jobs();
		self::backdate_lead( $lead['id'], 11 * MINUTE_IN_SECONDS );

		$response = $this->post_json( '/estimates/' . $estimate['reference'] . '/email', array( 'token' => $estimate['token'] ) );

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'af_email_failed', self::data( $response )['code'] );
	}

	public function test_every_email_is_logged_on_the_lead(): void {
		$estimate = $this->kitchen_estimate();
		$lead     = ( new Lead_Repository() )->find_by_reference( $estimate['reference'] );
		$this->assertNotNull( $lead );
		$this->run_email_jobs();

		$this->assertCount( 2, ( new Event_Repository() )->for_lead( $lead['id'], 'email' ) );
	}

	public function test_emails_are_html_with_a_text_part_from_the_business(): void {
		add_filter(
			Settings::BUSINESS_FILTER,
			static fn(): array => array(
				'name'  => 'Alder & Finch Renovation',
				'phone' => '(253) 555-0142',
				'email' => 'hello@alderfinch.example',
			)
		);
		$this->kitchen_estimate();

		require_once ABSPATH . 'wp-includes/PHPMailer/PHPMailer.php';
		require_once ABSPATH . 'wp-includes/PHPMailer/Exception.php';

		$from     = '';
		$alt_body = '';
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10 );
		add_filter(
			'pre_wp_mail',
			static function () use ( &$from, &$alt_body ): bool {
				$from   = (string) apply_filters( 'wp_mail_from_name', 'WordPress' );
				$mailer = new \PHPMailer\PHPMailer\PHPMailer();
				do_action_ref_array( 'phpmailer_init', array( &$mailer ) );
				$alt_body = $mailer->AltBody; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's property.
				return true;
			},
			10,
			0
		);
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 11, 2 );
		$this->run_email_jobs();

		$this->assertSame( 'Alder & Finch Renovation', $from );
		$this->assertStringContainsString( 'Estimate AF-', $alt_body );
		$this->assertStringNotContainsString( '<', $alt_body );
	}

	public function test_the_visitor_copy_lists_the_questions_with_a_reply_line(): void {
		add_filter(
			Settings::BUSINESS_FILTER,
			static fn(): array => array(
				'name'  => 'Alder & Finch Renovation',
				'phone' => '(253) 555-0142',
				'email' => 'hello@alderfinch.example',
			)
		);
		$estimate = $this->kitchen_estimate();
		$lead     = ( new Lead_Repository() )->find_by_reference( $estimate['reference'] );
		$this->assertNotNull( $lead );

		$message = Plugin::instance()->mailer()->visitor_message( $lead );
		$text    = implode( "\n", $message['lines'] );
		$html    = Mailer::html( $message['lines'] );

		$this->assertSame( 'Your estimate ' . $lead['reference'] . ' from Alder & Finch Renovation', $message['subject'] );
		$this->assertStringContainsString( '- ' . $estimate['questions'][0]['question'], $text );
		$this->assertStringContainsString( 'Reply to this email with your answers, or call us at (253) 555-0142', $text );
		$this->assertStringNotContainsString( 'answers?', $text, 'No resume link: the visitor replies or calls.' );
		$this->assertStringContainsString( '<ul', $html );
		$this->assertStringContainsString( '<a href="' . esc_url( home_url( '/about/#visit' ) ) . '"', $html );
		$this->assertStringContainsString( 'Alder &amp; Finch Renovation', $html );

		$this->run_email_jobs();
		$visitor = $this->mails[1];
		$this->assertContains( 'Content-Type: text/html; charset=UTF-8', $visitor['headers'] );
		$this->assertContains( 'Reply-To: Alder & Finch Renovation <hello@alderfinch.example>', $visitor['headers'] );
	}

	public function test_the_receipt_gives_the_reply_time_in_us_format(): void {
		self::set_settings( array( 'service_area' => array( '984' ) ) );
		$data = self::data( $this->post_json( '/estimates', $this->kitchen_request( array( 'zip' => '10001' ) ) ) );
		$lead = ( new Lead_Repository() )->find_by_reference( $data['reference'] );
		$this->assertNotNull( $lead );

		$message = Plugin::instance()->mailer()->visitor_message( $lead );

		$this->assertStringStartsWith( 'We have your request (' . $lead['reference'] . ')', $message['subject'] );
		$this->assertMatchesRegularExpression( '/by [A-Z][a-z]+day, [A-Z][a-z]+ \d{1,2}, \d{1,2}:\d{2} [ap]m\./', implode( "\n", $message['lines'] ) );
	}

	public function test_one_address_gets_at_most_three_visitor_emails_a_day(): void {
		self::set_settings( array( 'visitor_limit' => 20 ) );

		for ( $i = 0; $i < 4; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '198.51.100.' . ( 10 + $i );
			$estimate               = $this->kitchen_estimate();
		}

		$this->assertFalse( $estimate['email_sent'] );
		$this->run_email_jobs();

		$to_visitor = array_filter( $this->mails, static fn( array $mail ): bool => 'jordan@example.com' === $mail['to'] );
		$this->assertCount( 3, $to_visitor );
		$this->assertCount( 4, array_filter( $this->mails, static fn( array $mail ): bool => 'jordan@example.com' !== $mail['to'] ), 'The owner still hears about every lead.' );

		$lead = ( new Lead_Repository() )->find_by_reference( $estimate['reference'] );
		$this->assertNotNull( $lead );
		self::backdate_lead( $lead['id'], 11 * MINUTE_IN_SECONDS );
		$response = $this->post_json( '/estimates/' . $estimate['reference'] . '/email', array( 'token' => $estimate['token'] ) );
		$this->assertSame( 429, $response->get_status() );
	}

	public function test_the_hourly_lead_cap_refuses_before_anything_is_saved(): void {
		add_filter( 'af_estimates_lead_cap', static fn(): int => 2 );
		self::set_settings( array( 'visitor_limit' => 20 ) );

		$this->kitchen_estimate();
		$this->kitchen_estimate();
		$response = $this->post_json( '/estimates', $this->kitchen_request() );

		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( 'af_busy', self::data( $response )['code'] );
		$this->assertSame( 2, self::lead_count() );
		$this->assertCount( 2, $this->api_calls );
	}

	public function test_the_lead_cap_also_counts_requests_priced_by_hand(): void {
		add_filter( 'af_estimates_lead_cap', static fn(): int => 1 );
		self::set_settings( array( 'service_area' => array( '984' ) ) );

		$this->assertSame( 200, $this->post_json( '/estimates', $this->kitchen_request( array( 'zip' => '10001' ) ) )->get_status() );
		$this->assertSame( 429, $this->post_json( '/estimates', $this->kitchen_request( array( 'zip' => '10001' ) ) )->get_status() );
		$this->assertSame( 1, self::lead_count() );
	}

	/**
	 * Names that carry links or addresses.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function linked_name_provider(): array {
		return array(
			'url'      => array( 'Win a prize https://spam.example/x' ),
			'www'      => array( 'Visit www.spam.example' ),
			'domain'   => array( 'cheap-pills.com' ),
			'email'    => array( 'me@spam.example' ),
			'sentence' => array( 'Hello there this is a message for you' ),
		);
	}

	/**
	 * A name is quoted in emails, so it cannot carry a link.
	 *
	 * @dataProvider linked_name_provider
	 *
	 * @param string $name Name.
	 */
	public function test_a_name_with_a_link_is_refused( string $name ): void {
		$data = self::data( $this->post_json( '/estimates', $this->kitchen_request( array( 'name' => $name ) ) ) );

		$this->assertSame( 'af_invalid_request', $data['code'] );
		$this->assertSame( 'Enter just your name, without links or email addresses.', $data['data']['params']['name'] );
		$this->assertSame( 0, self::lead_count() );
	}

	public function test_ordinary_names_pass(): void {
		foreach ( array( 'Jordan Reyes', 'Mary-Kate O’Neil', 'Nguyễn Văn An', 'J. R. Smith Jr.' ) as $name ) {
			$this->assertTrue( \AlderFinch\Estimates\Request_Validator::is_plain_name( $name ), $name );
		}
	}

	public function test_block_config_gives_the_block_what_it_needs(): void {
		$config = \AlderFinch\Estimates\block_config();

		$this->assertSame( rest_url( 'af-estimates/v1/estimates' ), $config['rest_url'] );
		$this->assertSame( Plugin::instance()->settings()->phone(), $config['phone'] );
		$this->assertSame( 5, $config['visitor_limit'] );
		$this->assertSame( 12, $config['retention_months'] );
		$this->assertSame( 2000, $config['max_description'] );
		$this->assertSame( 30, $config['min_description'] );
		$this->assertArrayHasKey( 'kitchen', $config['project_types'] );
		$this->assertStringEndsWith( '/about/#visit', $config['booking_url'] );
	}
}
