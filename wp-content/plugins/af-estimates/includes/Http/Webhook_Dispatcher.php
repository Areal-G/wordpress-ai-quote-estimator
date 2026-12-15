<?php
/**
 * Sends leads to the owner's webhook.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Http;

use AlderFinch\Estimates\Data\Event_Repository;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Pricing\Price_Book;
use AlderFinch\Estimates\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Posts each saved lead (except not_a_job) as JSON in the n8n AI lead qualifier's intake format. With a shared
 * secret saved, each send proves where it comes from in one of two ways (Settings::webhook_auth()):
 *
 * - Signed (the default): X-Webhook-Timestamp and X-Signature: sha256=HMAC-SHA256(secret, "<timestamp>.<body>").
 *   The secret never travels, and the receiver can refuse old timestamps, so a captured request cannot be replayed.
 * - Shared secret header: X-Webhook-Secret carries the secret itself, for receivers that can only compare a header
 *   (n8n's Header Auth). Webhook_Url only allows plain http to a local host, and only when local webhooks are
 *   allowed, so outside local development the header always travels over https.
 *
 * The first send is a WP-Cron event scheduled right after the lead is saved, so the visitor
 * never waits on the webhook; a failed send is retried after 1, 5, 15, 30 and 70 minutes, and every attempt is
 * logged on the lead.
 *
 * @phpstan-import-type Lead from Lead_Repository
 * @phpstan-type Result array{ok: bool, status: int, reason: string, duration_ms: int, error: string}
 */
final class Webhook_Dispatcher {

	public const HOOK          = 'af_estimates_webhook_retry';
	public const SOURCE        = 'alder-finch-estimate';
	public const RETRY_MINUTES = array( 1, 5, 15, 30, 70 );
	public const TIMEOUT       = 10;

	/**
	 * The owner's settings: URL and secret.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Stores leads.
	 *
	 * @var Lead_Repository
	 */
	private Lead_Repository $leads;

	/**
	 * Where attempts are logged.
	 *
	 * @var Event_Repository
	 */
	private Event_Repository $events;

	/**
	 * Project type names for the message.
	 *
	 * @var Price_Book
	 */
	private Price_Book $book;

	/**
	 * Creates the dispatcher.
	 *
	 * @param Settings         $settings The owner's settings.
	 * @param Lead_Repository  $leads    Stores leads.
	 * @param Event_Repository $events   Where attempts are logged.
	 * @param Price_Book       $book     Project type names for the message.
	 */
	public function __construct( Settings $settings, Lead_Repository $leads, Event_Repository $events, Price_Book $book ) {
		$this->settings = $settings;
		$this->leads    = $leads;
		$this->events   = $events;
		$this->book     = $book;
	}

	/**
	 * Most attempts per lead: the first send and its retries.
	 */
	public static function max_attempts(): int {
		return count( self::RETRY_MINUTES ) + 1;
	}

	/**
	 * Schedules the first send of a lead, starting over if it was sent before. Without a webhook URL the lead is
	 * marked not_sent.
	 *
	 * @param int $lead_id Lead id.
	 */
	public function queue( int $lead_id ): void {
		$this->unschedule( $lead_id );

		if ( '' === $this->settings->webhook_url() ) {
			$this->leads->update(
				$lead_id,
				array(
					'webhook_status'   => 'not_sent',
					'webhook_attempts' => 0,
				)
			);
			return;
		}

		$this->leads->update(
			$lead_id,
			array(
				'webhook_status'   => 'pending',
				'webhook_attempts' => 0,
			)
		);

		wp_schedule_single_event( time(), self::HOOK, array( $lead_id, 1 ) );

		// Start the cron run now rather than on the next page view. Sites that run WP-Cron from a system cron
		// job set DISABLE_WP_CRON and pick the event up on their own schedule.
		if ( ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			spawn_cron();
		}
	}

	/**
	 * Sends now and waits for the answer: the "Resend now" button. On failure, retries start over.
	 *
	 * @param int $lead_id Lead id.
	 * @return Result|null Null when the lead does not exist or no webhook URL is set.
	 */
	public function resend_now( int $lead_id ): ?array {
		$this->unschedule( $lead_id );
		$this->leads->update( $lead_id, array( 'webhook_attempts' => 0 ) );

		return $this->attempt( $lead_id, 1 );
	}

	/**
	 * One attempt, from WP-Cron or resend_now(). Schedules the next retry when it fails and retries are left.
	 *
	 * @param int $lead_id Lead id.
	 * @param int $attempt Attempt number, 1 for the first send.
	 * @return Result|null Null when the lead does not exist, was already delivered, no webhook URL is set, or another
	 *                     cron runner took this attempt.
	 */
	public function attempt( int $lead_id, int $attempt ): ?array {
		$lead = $this->leads->find( $lead_id );

		if ( null === $lead || 'not_a_job' === $lead['status'] || ( 'delivered' === $lead['webhook_status'] && $attempt > 1 ) ) {
			return null;
		}

		$url = $this->settings->webhook_url();

		if ( '' === $url ) {
			$this->leads->update( $lead_id, array( 'webhook_status' => 'not_sent' ) );
			return null;
		}

		// Another runner is already sending this attempt.
		if ( ! $this->leads->claim_webhook_attempt( $lead_id, $lead['webhook_attempts'] ) ) {
			return null;
		}

		$body    = $this->body( $this->payload( $lead ) );
		$headers = $this->headers( $body, time() );
		$result  = $this->post( $url, $body, $headers );
		$next_at = 0;

		if ( $result['ok'] ) {
			$status = 'delivered';
		} elseif ( $attempt < self::max_attempts() ) {
			$status  = 'retrying';
			$next_at = time() + self::RETRY_MINUTES[ $attempt - 1 ] * MINUTE_IN_SECONDS;
			wp_schedule_single_event( $next_at, self::HOOK, array( $lead_id, $attempt + 1 ) );
		} else {
			$status = 'failed';
		}

		$this->events->add(
			$lead_id,
			'webhook_attempt',
			array(
				'attempt'       => $attempt,
				'url'           => $url,
				'status'        => $result['status'],
				'reason'        => $result['reason'],
				'duration_ms'   => $result['duration_ms'],
				'error'         => $result['error'],
				'body_sha256'   => hash( 'sha256', $body ),
				'auth'          => $this->auth_label( $headers ),
				'timestamp'     => $headers['X-Webhook-Timestamp'] ?? '',
				'signature'     => $headers['X-Signature'] ?? '',
				'next_retry_at' => $next_at > 0 ? gmdate( 'Y-m-d H:i:s', $next_at ) : '',
			)
		);

		$this->leads->update( $lead_id, array( 'webhook_status' => $status ) );

		return $result;
	}

	/**
	 * Sends a made-up lead to the saved webhook URL, for "Send a test lead". Nothing is saved.
	 *
	 * @return Result|null Null when no webhook URL is set.
	 */
	public function send_test(): ?array {
		$url = $this->settings->webhook_url();

		if ( '' === $url ) {
			return null;
		}

		$body = $this->body(
			array(
				'name'        => __( 'Test lead', 'af-estimates' ),
				'email'       => 'test@example.com',
				'company'     => '',
				'phone'       => '',
				'budget'      => '30300',
				'message'     => __( 'Kitchen: This is a test lead from the estimate settings page.', 'af-estimates' ),
				'source'      => self::SOURCE,
				'estimate_id' => 'AF-TEST',
				'estimate'    => array(
					'low'      => 30300,
					'high'     => 42700,
					'currency' => Price_Book::CURRENCY,
					'pricing'  => 'ai',
				),
			)
		);

		return $this->post( $url, $body, $this->headers( $body, time() ) );
	}

	/**
	 * The JSON payload for a lead, in the n8n lead qualifier's format. The budget is the low end as plain digits,
	 * because the qualifier reads every digit in that field as one number.
	 *
	 * @param Lead $lead The lead.
	 * @return array<string, mixed>
	 */
	public function payload( array $lead ): array {
		$priced = 'ai' === $lead['pricing'] && null !== $lead['estimate_low'] && null !== $lead['estimate_high'];

		return array(
			'name'        => $lead['name'],
			'email'       => $lead['email'],
			'company'     => '',
			'phone'       => $lead['phone'],
			'budget'      => $priced ? (string) $lead['estimate_low'] : '',
			'message'     => $this->book->project_type_label( $lead['project_type'] ) . ': ' . $lead['description'],
			'source'      => self::SOURCE,
			'estimate_id' => $lead['reference'],
			'estimate'    => array(
				'low'      => $priced ? $lead['estimate_low'] : null,
				'high'     => $priced ? $lead['estimate_high'] : null,
				'currency' => $this->book->currency(),
				'pricing'  => $lead['pricing'],
			),
		);
	}

	/**
	 * The exact bytes sent (and signed).
	 *
	 * @param array<string, mixed> $payload Payload.
	 */
	public function body( array $payload ): string {
		return (string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * The X-Signature value: "sha256=" and the HMAC-SHA256 of "<timestamp>.<body>" with the shared secret. Empty
	 * without a secret.
	 *
	 * @param string $body      Body bytes.
	 * @param int    $timestamp Unix time sent in X-Webhook-Timestamp.
	 */
	public function signature( string $body, int $timestamp ): string {
		$secret = $this->settings->webhook_secret();

		return '' === $secret ? '' : 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );
	}

	/**
	 * The request headers for one send, in the saved authentication mode.
	 *
	 * @param string $body      Body bytes.
	 * @param int    $timestamp Unix time of the send.
	 * @return array<string, string>
	 */
	public function headers( string $body, int $timestamp ): array {
		$headers = array( 'Content-Type' => 'application/json' );
		$secret  = $this->settings->webhook_secret();

		if ( '' === $secret ) {
			return $headers;
		}

		if ( Settings::WEBHOOK_AUTH_HEADER === $this->settings->webhook_auth() ) {
			$headers['X-Webhook-Secret'] = $secret;
			return $headers;
		}

		$headers['X-Webhook-Timestamp'] = (string) $timestamp;
		$headers['X-Signature']         = $this->signature( $body, $timestamp );

		return $headers;
	}

	/**
	 * How a send proved itself, for the lead's history: signed, header or none. The secret itself is never logged.
	 *
	 * @param array<string, string> $headers Headers sent.
	 */
	private function auth_label( array $headers ): string {
		if ( isset( $headers['X-Signature'] ) ) {
			return 'signed';
		}

		return isset( $headers['X-Webhook-Secret'] ) ? 'header' : 'none';
	}

	/**
	 * Posts the body and reports how it went. Any 2xx answer counts as delivered. The address is checked again
	 * first, after DNS, and a private host is only reached when local webhooks are allowed.
	 *
	 * @param string                $url     Webhook URL.
	 * @param string                $body    Body bytes.
	 * @param array<string, string> $headers Request headers.
	 * @return Result
	 */
	private function post( string $url, string $body, array $headers ): array {
		if ( ! Webhook_Url::resolves_safely( $url ) ) {
			return self::refused( __( 'The webhook address is not allowed: it points to a private or reserved network address.', 'af-estimates' ) );
		}

		$args = array(
			'timeout'     => self::TIMEOUT,
			'redirection' => 0,
			'headers'     => $headers,
			'body'        => $body,
		);

		$started  = microtime( true );
		$response = Webhook_Url::local_allowed() ? wp_remote_post( $url, $args ) : wp_safe_remote_post( $url, $args );
		$duration = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'          => false,
				'status'      => 0,
				'reason'      => '',
				'duration_ms' => $duration,
				'error'       => $response->get_error_message(),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$reason = (string) wp_remote_retrieve_response_message( $response );

		return array(
			'ok'          => $status >= 200 && $status < 300,
			'status'      => $status,
			'reason'      => '' !== $reason ? $reason : get_status_header_desc( $status ),
			'duration_ms' => $duration,
			'error'       => '',
		);
	}

	/**
	 * A failed result for a send that was never made.
	 *
	 * @param string $error Why.
	 * @return Result
	 */
	private static function refused( string $error ): array {
		return array(
			'ok'          => false,
			'status'      => 0,
			'reason'      => '',
			'duration_ms' => 0,
			'error'       => $error,
		);
	}

	/**
	 * Removes any scheduled attempt for a lead.
	 *
	 * @param int $lead_id Lead id.
	 */
	private function unschedule( int $lead_id ): void {
		$most = self::max_attempts();

		for ( $attempt = 1; $attempt <= $most; $attempt++ ) {
			wp_clear_scheduled_hook( self::HOOK, array( $lead_id, $attempt ) );
		}
	}
}
