<?php
/**
 * Sending leads to the webhook.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Data\Event_Repository;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Http\Webhook_Dispatcher;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Settings;

/**
 * The n8n lead qualifier payload, its signature, and the retry schedule.
 */
final class WebhookTest extends Test_Case {

	/**
	 * The dispatcher.
	 */
	private function webhooks(): Webhook_Dispatcher {
		return Plugin::instance()->webhooks();
	}

	/**
	 * A lead as stored.
	 *
	 * @param int $id Lead id.
	 * @return array<string, mixed>
	 */
	private function lead( int $id ): array {
		$lead = ( new Lead_Repository() )->find( $id );
		$this->assertNotNull( $lead );

		return $lead;
	}

	/**
	 * Runs the attempt WP-Cron has scheduled for a lead and returns the attempt number it ran.
	 *
	 * @param int $id Lead id.
	 */
	private function run_scheduled_attempt( int $id ): int {
		for ( $attempt = 1; $attempt <= Webhook_Dispatcher::max_attempts(); $attempt++ ) {
			if ( false !== wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $id, $attempt ) ) ) {
				wp_unschedule_event( (int) wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $id, $attempt ) ), Webhook_Dispatcher::HOOK, array( $id, $attempt ) );
				do_action( Webhook_Dispatcher::HOOK, $id, $attempt );

				return $attempt;
			}
		}

		$this->fail( 'No attempt is scheduled.' );
	}

	public function test_payload_is_the_n8n_lead_qualifier_shape(): void {
		$lead = $this->make_lead( array( 'phone' => '(253) 555-0199' ) );

		$this->assertSame(
			array(
				'name'        => 'Jordan Reyes',
				'email'       => 'jordan@example.com',
				'company'     => '',
				'phone'       => '(253) 555-0199',
				'budget'      => '30300',
				'message'     => 'Kitchen: Galley kitchen, about 12 by 10 feet, new cabinets and counters.',
				'source'      => 'alder-finch-estimate',
				'estimate_id' => $lead['reference'],
				'estimate'    => array(
					'low'      => 30300,
					'high'     => 42700,
					'currency' => 'USD',
					'pricing'  => 'ai',
				),
			),
			$this->webhooks()->payload( $lead )
		);
	}

	public function test_a_lead_priced_by_hand_has_no_budget(): void {
		$payload = $this->webhooks()->payload(
			$this->make_lead(
				array(
					'pricing'        => 'by_hand',
					'pricing_reason' => 'outside_area',
					'estimate_low'   => null,
					'estimate_high'  => null,
				)
			)
		);

		$this->assertSame( '', $payload['budget'] );
		$this->assertNull( $payload['estimate']['low'] );
		$this->assertSame( 'by_hand', $payload['estimate']['pricing'] );
	}

	public function test_the_timestamp_and_body_are_signed_and_the_secret_never_sent(): void {
		$lead   = $this->make_lead( array( 'webhook_status' => 'pending' ) );
		$before = time();

		$this->webhooks()->attempt( $lead['id'], 1 );

		$this->assertCount( 1, $this->webhook_calls );
		$call      = $this->webhook_calls[0];
		$headers   = $call['args']['headers'];
		$timestamp = (int) $headers['X-Webhook-Timestamp'];

		$this->assertSame( self::WEBHOOK_URL, $call['url'] );
		$this->assertSame( 'application/json', $headers['Content-Type'] );
		$this->assertEqualsWithDelta( $before, $timestamp, 2 );
		$this->assertSame( 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $call['args']['body'], self::SECRET ), $headers['X-Signature'] );
		$this->assertArrayNotHasKey( 'X-Webhook-Secret', $headers );
		$this->assertStringNotContainsString( self::SECRET, (string) wp_json_encode( $call['args'] ) );
		$this->assertSame( $this->webhooks()->payload( $lead ), json_decode( $call['args']['body'], true ) );
		$this->assertStringContainsString( '"source":"alder-finch-estimate"', $call['args']['body'], 'Slashes and Unicode are not escaped.' );
		$this->assertTrue( $call['args']['reject_unsafe_urls'], 'Sent with wp_safe_remote_post().' );
	}

	public function test_header_mode_sends_the_secret_for_n8n_header_auth(): void {
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), array( 'webhook_auth' => Settings::WEBHOOK_AUTH_HEADER ) ) );
		$lead = $this->make_lead( array( 'webhook_status' => 'pending' ) );

		$this->webhooks()->attempt( $lead['id'], 1 );

		$headers = $this->webhook_calls[0]['args']['headers'];
		$this->assertSame( self::SECRET, $headers['X-Webhook-Secret'] );
		$this->assertArrayNotHasKey( 'X-Signature', $headers );
		$this->assertArrayNotHasKey( 'X-Webhook-Timestamp', $headers );
		$this->assertSame( 'header', ( new Event_Repository() )->for_lead( $lead['id'], 'webhook_attempt' )[0]['data']['auth'] );
	}

	public function test_header_mode_reaches_a_local_receiver_over_http_only_when_allowed(): void {
		update_option(
			Settings::OPTION,
			array_merge(
				(array) get_option( Settings::OPTION ),
				array(
					'webhook_url'  => 'http://n8n:5678/webhook/lead',
					'webhook_auth' => Settings::WEBHOOK_AUTH_HEADER,
				)
			)
		);
		$lead = $this->make_lead( array( 'webhook_status' => 'pending' ) );

		$refused = $this->webhooks()->attempt( $lead['id'], 1 );
		$this->assertNotNull( $refused );
		$this->assertFalse( $refused['ok'] );
		$this->assertCount( 0, $this->webhook_calls, 'Plain http to a private host is refused outside local development.' );

		add_filter( 'af_estimates_allow_local_webhooks', '__return_true' );
		$this->webhooks()->resend_now( $lead['id'] );

		$this->assertCount( 1, $this->webhook_calls );
		$this->assertSame( self::SECRET, $this->webhook_calls[0]['args']['headers']['X-Webhook-Secret'] );
		$this->assertFalse( $this->webhook_calls[0]['args']['reject_unsafe_urls'], 'Local development uses wp_remote_post().' );
	}

	/**
	 * Addresses a public-looking host may resolve to that must not be reached.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function blocked_target_provider(): array {
		return array(
			'cloud metadata'                => array( '169.254.169.254', false ),
			'cloud metadata, local allowed' => array( '169.254.169.254', true ),
			'private network'               => array( '10.0.0.5', false ),
			'loopback'                      => array( '127.0.0.1', false ),
		);
	}

	/**
	 * A host that resolves to a private or metadata address is not sent to.
	 *
	 * @dataProvider blocked_target_provider
	 *
	 * @param string $ip            Where the host resolves.
	 * @param bool   $local_allowed Whether local webhooks are allowed.
	 */
	public function test_a_host_resolving_to_a_blocked_address_is_not_sent_to( string $ip, bool $local_allowed ): void {
		remove_all_filters( 'af_estimates_webhook_host_ips' );
		add_filter( 'af_estimates_webhook_host_ips', static fn(): array => array( $ip ) );
		add_filter( 'af_estimates_allow_local_webhooks', static fn(): bool => $local_allowed );
		$lead = $this->make_lead( array( 'webhook_status' => 'pending' ) );

		$result = $this->webhooks()->attempt( $lead['id'], 1 );

		$this->assertNotNull( $result );
		$this->assertFalse( $result['ok'] );
		$this->assertStringContainsString( 'private or reserved', $result['error'] );
		$this->assertCount( 0, $this->webhook_calls );
		$this->assertSame( 'retrying', $this->lead( $lead['id'] )['webhook_status'] );
	}

	public function test_without_a_secret_no_signature_headers_are_sent(): void {
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), array( 'webhook_secret' => '' ) ) );
		$lead = $this->make_lead( array( 'webhook_status' => 'pending' ) );

		$this->webhooks()->attempt( $lead['id'], 1 );

		$this->assertArrayNotHasKey( 'X-Webhook-Secret', $this->webhook_calls[0]['args']['headers'] );
		$this->assertArrayNotHasKey( 'X-Signature', $this->webhook_calls[0]['args']['headers'] );
		$this->assertArrayNotHasKey( 'X-Webhook-Timestamp', $this->webhook_calls[0]['args']['headers'] );
	}

	public function test_any_2xx_is_delivered_and_logged(): void {
		$this->webhook_answer = self::http_answer( 204, 'No Content' );
		$lead                 = $this->make_lead( array( 'webhook_status' => 'pending' ) );

		$this->webhooks()->queue( $lead['id'] );
		$this->assertSame( 1, $this->run_scheduled_attempt( $lead['id'] ) );

		$saved  = $this->lead( $lead['id'] );
		$events = ( new Event_Repository() )->for_lead( $lead['id'], 'webhook_attempt' );

		$this->assertSame( 'delivered', $saved['webhook_status'] );
		$this->assertSame( 1, $saved['webhook_attempts'] );
		$this->assertCount( 1, $events );
		$this->assertSame( 204, $events[0]['data']['status'] );
		$this->assertSame( self::WEBHOOK_URL, $events[0]['data']['url'] );
		$this->assertSame( hash( 'sha256', $this->webhook_calls[0]['args']['body'] ), $events[0]['data']['body_sha256'] );
		$this->assertSame( 'signed', $events[0]['data']['auth'] );
		$this->assertArrayNotHasKey( 'body', $events[0]['data'], 'The history keeps a hash, not a second copy of the visitor\'s details.' );
		$this->assertStringNotContainsString( 'jordan@example.com', (string) wp_json_encode( $events[0]['data'] ) );
	}

	public function test_failed_sends_retry_after_1_5_15_30_and_70_minutes_then_give_up(): void {
		$this->webhook_answer = self::http_answer( 502, 'Bad Gateway' );
		$lead                 = $this->make_lead( array( 'webhook_status' => 'pending' ) );
		$this->webhooks()->queue( $lead['id'] );

		foreach ( array( 1, 5, 15, 30, 70 ) as $index => $minutes ) {
			$before = time();
			$this->assertSame( $index + 1, $this->run_scheduled_attempt( $lead['id'] ) );

			$next = wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $lead['id'], $index + 2 ) );
			$this->assertNotFalse( $next );
			$this->assertEqualsWithDelta( $before + $minutes * MINUTE_IN_SECONDS, $next, 2 );
			$this->assertSame( 'retrying', $this->lead( $lead['id'] )['webhook_status'] );
		}

		$this->assertSame( 6, $this->run_scheduled_attempt( $lead['id'] ) );

		$saved = $this->lead( $lead['id'] );
		$this->assertSame( 'failed', $saved['webhook_status'] );
		$this->assertSame( 6, $saved['webhook_attempts'] );
		$this->assertCount( 6, $this->webhook_calls );
		$this->assertCount( 6, ( new Event_Repository() )->for_lead( $lead['id'], 'webhook_attempt' ) );
		$this->assertFalse( wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $lead['id'], 7 ) ) );
	}

	public function test_a_connection_error_is_retried(): void {
		$this->webhook_answer = new \WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect' );
		$lead                 = $this->make_lead( array( 'webhook_status' => 'pending' ) );

		$result = $this->webhooks()->attempt( $lead['id'], 1 );

		$this->assertNotNull( $result );
		$this->assertSame( 0, $result['status'] );
		$this->assertStringContainsString( 'Failed to connect', $result['error'] );
		$this->assertSame( 'retrying', $this->lead( $lead['id'] )['webhook_status'] );
	}

	public function test_a_retry_after_recovery_is_delivered(): void {
		$this->webhook_answer = self::http_answer( 500, 'Internal Server Error' );
		$lead                 = $this->make_lead( array( 'webhook_status' => 'pending' ) );
		$this->webhooks()->queue( $lead['id'] );
		$this->run_scheduled_attempt( $lead['id'] );

		$this->webhook_answer = self::http_answer( 200, 'OK' );
		$this->assertSame( 2, $this->run_scheduled_attempt( $lead['id'] ) );

		$this->assertSame( 'delivered', $this->lead( $lead['id'] )['webhook_status'] );
		$this->assertSame( 2, $this->lead( $lead['id'] )['webhook_attempts'] );
	}

	public function test_a_late_event_for_a_delivered_lead_sends_nothing(): void {
		$lead = $this->make_lead( array( 'webhook_status' => 'delivered' ) );

		$this->assertNull( $this->webhooks()->attempt( $lead['id'], 3 ) );
		$this->assertCount( 0, $this->webhook_calls );
	}

	public function test_only_one_runner_can_claim_an_attempt(): void {
		$lead  = $this->make_lead( array( 'webhook_status' => 'pending' ) );
		$leads = new Lead_Repository();

		// Two cron runners that both read the lead with no attempts yet.
		$this->assertTrue( $leads->claim_webhook_attempt( $lead['id'], 0 ) );
		$this->assertFalse( $leads->claim_webhook_attempt( $lead['id'], 0 ) );
		$this->assertSame( 1, $this->lead( $lead['id'] )['webhook_attempts'] );
	}

	public function test_without_a_url_the_lead_is_not_sent(): void {
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), array( 'webhook_url' => '' ) ) );
		$lead = $this->make_lead( array( 'webhook_status' => 'pending' ) );

		$this->webhooks()->queue( $lead['id'] );

		$this->assertSame( 'not_sent', $this->lead( $lead['id'] )['webhook_status'] );
		$this->assertFalse( wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $lead['id'], 1 ) ) );
		$this->assertNull( $this->webhooks()->send_test() );
	}

	public function test_not_a_job_is_never_sent(): void {
		$lead = $this->make_lead( array( 'status' => 'not_a_job' ) );

		$this->assertNull( $this->webhooks()->attempt( $lead['id'], 1 ) );
		$this->assertCount( 0, $this->webhook_calls );
	}

	public function test_resend_now_sends_at_once_and_starts_the_retries_over(): void {
		$this->webhook_answer = self::http_answer( 503, 'Service Unavailable' );
		$lead                 = $this->make_lead(
			array(
				'webhook_status'   => 'failed',
				'webhook_attempts' => 6,
			)
		);

		$result = $this->webhooks()->resend_now( $lead['id'] );

		$this->assertNotNull( $result );
		$this->assertFalse( $result['ok'] );
		$this->assertSame( 503, $result['status'] );
		$this->assertSame( 'retrying', $this->lead( $lead['id'] )['webhook_status'] );
		$this->assertSame( 1, $this->lead( $lead['id'] )['webhook_attempts'] );
		$this->assertNotFalse( wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $lead['id'], 2 ) ) );
	}

	public function test_queue_replaces_waiting_retries(): void {
		$this->webhook_answer = self::http_answer( 500, 'Internal Server Error' );
		$lead                 = $this->make_lead( array( 'webhook_status' => 'pending' ) );
		$this->webhooks()->attempt( $lead['id'], 1 );

		$this->webhooks()->queue( $lead['id'] );

		$this->assertFalse( wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $lead['id'], 2 ) ) );
		$this->assertNotFalse( wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $lead['id'], 1 ) ) );
		$this->assertSame( 0, $this->lead( $lead['id'] )['webhook_attempts'] );
	}

	public function test_a_test_lead_reports_status_and_time_and_saves_nothing(): void {
		$result = $this->webhooks()->send_test();

		$this->assertNotNull( $result );
		$this->assertTrue( $result['ok'] );
		$this->assertSame( 202, $result['status'] );
		$this->assertSame( 'Accepted', $result['reason'] );
		$this->assertGreaterThanOrEqual( 0, $result['duration_ms'] );
		$this->assertSame( 'AF-TEST', json_decode( $this->webhook_calls[0]['args']['body'], true )['estimate_id'] );
		$this->assertSame( 0, ( new Lead_Repository() )->search( array() )['total'] );
	}

	public function test_a_failed_test_lead_reports_the_status(): void {
		$this->webhook_answer = self::http_answer( 401, 'Unauthorized' );

		$result = $this->webhooks()->send_test();

		$this->assertNotNull( $result );
		$this->assertFalse( $result['ok'] );
		$this->assertSame( 401, $result['status'] );
	}
}
