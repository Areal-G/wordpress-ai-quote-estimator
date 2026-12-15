<?php
/**
 * The eight leads on the owner's board, shared by the Docker seed and the WordPress Playground demo.
 *
 * @package AlderFinch\Seed
 */

declare( strict_types=1 );

namespace AlderFinch\Seed;

use AlderFinch\Estimates\Http\Webhook_Dispatcher;
use AlderFinch\Estimates\Mailer;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Settings;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Sends each sample request through the plugin, exactly as a visitor's request goes, then gives the lead its date,
 * status, notes and webhook history.
 *
 * The dates below are the board as it stood on 14 Dec 2026. A caller can move them all by the same amount, so the
 * newest lead is "today" wherever the site is built.
 *
 * Every lead's reference is remembered in an option, so running the seed again adds nothing.
 *
 * @phpstan-type Lead array{
 *     request: array<string, string>,
 *     expect: string,
 *     received: string,
 *     status: string,
 *     history?: list<array{0: string, 1: string}>,
 *     notes?: string,
 *     webhook: list<array{0: int, 1: int}>|null,
 *     unavailable?: bool
 * }
 */
final class Sample_Leads {

	/**
	 * The newest lead's arrival, in the site's time zone.
	 */
	public const NEWEST = '2026-12-14 16:52';

	/**
	 * Remembers the reference given to each sample lead.
	 */
	public const DONE_OPTION = 'alder_finch_seeded_leads';

	/**
	 * The board. `webhook` lists [HTTP status, milliseconds] per send, spaced as the plugin retries.
	 *
	 * @var array<string, Lead>
	 */
	private const LEADS = array(
		'jordan-reyes'    => array(
			'request'  => array(
				'project_type' => 'kitchen',
				'description'  => 'Galley kitchen, about 12 x 10 ft, house built in 1978. We want new cabinets and quartz counters and to keep the layout, but move the fridge to the other wall. Probably a tile backsplash and new LVP floor. Gas range stays where it is.',
				'home_built'   => '1960-1990',
				'start'        => '3-months',
				'zip'          => '98406',
				'finish'       => 'mid',
				'name'         => 'Jordan Reyes',
				'email'        => 'jordan@example.com',
				'phone'        => '',
			),
			'expect'   => 'estimate',
			'received' => '2026-12-14 16:52',
			'status'   => 'new',
			'notes'    => 'Called, left a voicemail. Try again Tue.',
			'webhook'  => array( array( 202, 74 ) ),
		),
		'priya-natarajan' => array(
			'request'  => array(
				'project_type' => 'bathroom',
				'description'  => 'Upstairs bathroom, about 5 x 9 ft. We would like to take out the tub and put in a walk-in shower with a glass panel, new floor tile and a new vanity in the same spot.',
				'home_built'   => 'after-1990',
				'start'        => '6-months',
				'zip'          => '98407',
				'finish'       => 'mid',
				'name'         => 'Priya Natarajan',
				'email'        => 'priya.natarajan@example.com',
				'phone'        => '(253) 555-0187',
			),
			'expect'   => 'estimate',
			'received' => '2026-12-14 11:08',
			'status'   => 'new',
			'webhook'  => array( array( 202, 81 ) ),
		),
		'elena-sokolova'  => array(
			'request'     => array(
				'project_type' => 'basement',
				'description'  => 'Unfinished basement, about 600 sq ft, bare concrete walls and one small window. We want a family room and a small bathroom with a shower down there.',
				'home_built'   => 'before-1960',
				'start'        => 'asap',
				'zip'          => '98405',
				'finish'       => 'mid',
				'name'         => 'Elena Sokolova',
				'email'        => 'elena.sokolova@example.com',
				'phone'        => '(253) 555-0119',
			),
			'expect'      => 'price_by_hand',
			'unavailable' => true,
			'received'    => '2026-12-13 21:41',
			'status'      => 'new',
			'webhook'     => array( array( 502, 1210 ), array( 502, 1180 ) ),
		),
		'marcus-hill'     => array(
			'request'  => array(
				'project_type' => 'kitchen',
				'description'  => 'Closed-off kitchen, about 14 x 12 ft, in a 1952 house. We want to open the wall to the dining room, add an island, run new cabinets to the ceiling and put in quartz counters.',
				'home_built'   => 'before-1960',
				'start'        => '3-months',
				'zip'          => '98403',
				'finish'       => 'premium',
				'name'         => 'Marcus Hill',
				'email'        => 'marcus.hill@example.com',
				'phone'        => '(253) 555-0163',
			),
			'expect'   => 'estimate',
			'received' => '2026-12-12 14:15',
			'status'   => 'visit_booked',
			'history'  => array(
				array( 'contacted', '2026-12-12 16:30' ),
				array( 'visit_booked', '2026-12-13 10:05' ),
			),
			'notes'    => 'Visit booked for Thu 18 Dec, 9 am. Check whether the dining room wall is load-bearing.',
			'webhook'  => array( array( 202, 69 ) ),
		),
		'tom-ana-becker'  => array(
			'request'  => array(
				'project_type' => 'bathroom',
				'description'  => 'Guest bathroom refresh, about 5 x 8 ft. New vanity, toilet and floor tile, and a walk-in shower instead of the old fibreglass tub.',
				'home_built'   => '1960-1990',
				'start'        => '6-months',
				'zip'          => '98422',
				'finish'       => 'budget',
				'name'         => 'Tom and Ana Becker',
				'email'        => 'beckers@example.com',
				'phone'        => '',
			),
			'expect'   => 'estimate',
			'received' => '2026-12-11 08:30',
			'status'   => 'contacted',
			'history'  => array(
				array( 'contacted', '2026-12-11 13:20' ),
			),
			'notes'    => 'Sent tile samples by email. They would like to start after the holidays.',
			'webhook'  => array( array( 202, 77 ) ),
		),
		'wei-zhang'       => array(
			'request'  => array(
				'project_type' => 'several',
				'description'  => 'Whole first floor: the kitchen, about 160 sq ft, two bathrooms and new oak floors through the living areas. Roughly 1,400 sq ft in all.',
				'home_built'   => '1960-1990',
				'start'        => 'asap',
				'zip'          => '98466',
				'finish'       => 'premium',
				'name'         => 'Wei Zhang',
				'email'        => 'wei.zhang@example.com',
				'phone'        => '(253) 555-0128',
			),
			'expect'   => 'estimate',
			'received' => '2026-12-09 18:02',
			'status'   => 'won',
			'history'  => array(
				array( 'contacted', '2026-12-10 09:15' ),
				array( 'visit_booked', '2026-12-10 09:40' ),
				array( 'won', '2026-12-12 17:05' ),
			),
			'notes'    => 'Signed on 12 Dec. Work starts 12 Jan.',
			'webhook'  => array( array( 202, 72 ) ),
		),
		'k-brandt'        => array(
			'request'  => array(
				'project_type' => 'other',
				'description'  => 'We offer SEO and backlinks for contractors. Page one on Google in 30 days, guaranteed, or your money back.',
				'home_built'   => 'unknown',
				'start'        => 'planning',
				'zip'          => '98402',
				'finish'       => 'budget',
				'name'         => 'K. Brandt',
				'email'        => 'k.brandt@example.net',
				'phone'        => '',
			),
			'expect'   => 'not_a_job',
			'received' => '2026-12-09 03:47',
			'status'   => 'not_a_job',
			'webhook'  => null,
		),
		'grace-oneil'     => array(
			'request'  => array(
				'project_type' => 'kitchen',
				'description'  => 'Our kitchen cabinets are solid but dated. We would like new doors and drawer fronts, quartz counters and a tile backsplash. The room is about 10 x 11 ft.',
				'home_built'   => 'after-1990',
				'start'        => '3-months',
				'zip'          => '98444',
				'finish'       => 'mid',
				'name'         => "Grace O'Neil",
				'email'        => 'grace.oneil@example.com',
				'phone'        => '(253) 555-0154',
			),
			'expect'   => 'estimate',
			'received' => '2026-12-08 10:20',
			'status'   => 'lost',
			'history'  => array(
				array( 'contacted', '2026-12-08 15:10' ),
				array( 'lost', '2026-12-11 11:30' ),
			),
			'notes'    => 'Went with a cabinet refacing company. Asked us to keep her in mind for the bathroom next year.',
			'webhook'  => array( array( 202, 80 ) ),
		),
	);

	/**
	 * The estimate plugin.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * The webhook URL the history shows: the one the site sends leads to.
	 *
	 * @var string
	 */
	private string $webhook_url;

	/**
	 * Seconds added to every sample date.
	 *
	 * @var int
	 */
	private int $shift;

	/**
	 * Prepares the samples.
	 *
	 * @param Plugin                 $plugin      The estimate plugin.
	 * @param string                 $webhook_url The webhook URL the history shows.
	 * @param DateTimeImmutable|null $newest      When the newest lead should have arrived; null keeps the dates as written.
	 */
	public function __construct( Plugin $plugin, string $webhook_url, ?DateTimeImmutable $newest = null ) {
		$this->plugin      = $plugin;
		$this->webhook_url = $webhook_url;
		$this->shift       = 0;
		if ( null !== $newest ) {
			$this->shift = $newest->getTimestamp() - $this->local( self::NEWEST )->getTimestamp();
		}
	}

	/**
	 * Adds every sample lead that is not there yet.
	 *
	 * The plugin's own webhook sends and emails are held back while seeding, because they would carry today's date;
	 * each lead gets its dated webhook history instead.
	 *
	 * @return list<string> What was done, one line per lead.
	 */
	public function seed(): array {
		$hold_webhook = static fn( mixed $settings ): mixed => is_array( $settings ) ? array_merge( $settings, array( 'webhook_url' => '' ) ) : $settings;

		add_filter( 'option_' . Settings::OPTION, $hold_webhook );
		add_filter( 'pre_wp_mail', '__return_true' );

		try {
			$report = array();
			$done   = get_option( self::DONE_OPTION, array() );
			$done   = is_array( $done ) ? $done : array();

			foreach ( self::LEADS as $key => $lead ) {
				if ( isset( $done[ $key ] ) && null !== $this->plugin->leads()->find_by_reference( (string) $done[ $key ] ) ) {
					$report[] = sprintf( '%s: already there as %s', $lead['request']['name'], $done[ $key ] );
					continue;
				}

				$reference    = $this->add( $key, $lead );
				$done[ $key ] = $reference;
				update_option( self::DONE_OPTION, $done, false );
				$report[] = sprintf( '%s: added as %s (%s)', $lead['request']['name'], $reference, $lead['status'] );
			}

			return $report;
		} finally {
			remove_filter( 'option_' . Settings::OPTION, $hold_webhook );
			remove_filter( 'pre_wp_mail', '__return_true' );
		}
	}

	/**
	 * Sends one request through the plugin and dates the lead.
	 *
	 * @param string $key  Sample key, used as the visitor key so the per-visitor limit never stops the seed.
	 * @param array  $lead The sample.
	 * @phpstan-param Lead $lead
	 * @return string The lead's reference.
	 * @throws RuntimeException When the plugin answers differently from what the sample expects.
	 */
	private function add( string $key, array $lead ): string {
		$params = array_merge(
			$lead['request'],
			array(
				'consent' => true,
				'website' => '',
			)
		);

		$answer = $this->submit( $params, 'seed-' . $key, ! empty( $lead['unavailable'] ) );

		if ( ( $answer['status'] ?? '' ) !== $lead['expect'] ) {
			throw new RuntimeException(
				sprintf(
					'%s should come back as "%s" but the plugin answered: %s',
					esc_html( $lead['request']['name'] ),
					esc_html( $lead['expect'] ),
					esc_html( (string) wp_json_encode( $answer ) )
				)
			);
		}

		$row = isset( $answer['reference'] )
			? $this->plugin->leads()->find_by_reference( (string) $answer['reference'] )
			: $this->latest_lead_from( $lead['request']['email'] );

		if ( null === $row ) {
			throw new RuntimeException( sprintf( 'The plugin did not save a lead for %s.', esc_html( $lead['request']['name'] ) ) );
		}

		// The plugin sends a new lead's emails from WP-Cron; send them now, while mail is held, so they are logged and
		// then dated with the lead.
		wp_unschedule_hook( Mailer::HOOK );
		$this->plugin->run_email_job( (int) $row['id'] );

		$this->date( (int) $row['id'], $lead );

		return (string) $row['reference'];
	}

	/**
	 * Submits a request, optionally as if the estimating assistant had timed out.
	 *
	 * @param array<string, mixed> $params      The form fields.
	 * @param string               $visitor_key Who is asking.
	 * @param bool                 $time_out    Whether the Messages API call should time out.
	 * @return array<string, mixed> The plugin's answer.
	 */
	private function submit( array $params, string $visitor_key, bool $time_out ): array {
		$timeout = static function ( mixed $preempt, array $args, string $url ): mixed {
			if ( str_ends_with( (string) wp_parse_url( $url, PHP_URL_PATH ), '/v1/messages' ) ) {
				return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 60000 milliseconds with 0 bytes received' );
			}
			return $preempt;
		};

		// Runs before any other handler, so it wins over the demo's recorded answers too.
		if ( $time_out ) {
			add_filter( 'pre_http_request', $timeout, 1, 3 );
		}

		try {
			return $this->plugin->estimate_service()->submit( $params, $visitor_key );
		} finally {
			remove_filter( 'pre_http_request', $timeout, 1 );
		}
	}

	/**
	 * Gives a lead its arrival time, status, notes and webhook history.
	 *
	 * @param int   $lead_id The lead.
	 * @param array $lead    The sample.
	 * @phpstan-param Lead $lead
	 */
	private function date( int $lead_id, array $lead ): void {
		$received = $this->local( $lead['received'] );
		$updated  = $received;
		$columns  = array(
			'created_at' => $this->utc( $received ),
			'status'     => $lead['status'],
			'notes'      => $lead['notes'] ?? '',
		);

		$status = 'new';
		foreach ( $lead['history'] ?? array() as list( $next, $when ) ) {
			$changed = $this->local( $when );
			$this->plugin->events()->add(
				$lead_id,
				'status_change',
				array(
					'from' => $status,
					'to'   => $next,
					'by'   => 'Sam Ortega',
				),
				$this->utc( $changed )
			);
			$status  = $next;
			$updated = max( $updated, $changed );
		}

		if ( null !== $lead['webhook'] ) {
			$delivered = $this->webhook_history( $lead_id, $received, $lead['webhook'] );

			$columns['webhook_status']   = $delivered ? 'delivered' : 'retrying';
			$columns['webhook_attempts'] = count( $lead['webhook'] );
		}

		$columns['updated_at'] = $this->utc( $updated );
		$this->plugin->leads()->update( $lead_id, $columns );
		$this->date_emails( $lead_id, $received->modify( '+3 seconds' ) );
	}

	/**
	 * Moves the plugin's own email log lines for a lead to the time the lead arrived; it wrote them with today's date.
	 *
	 * @param int               $lead_id The lead.
	 * @param DateTimeImmutable $sent_at When the emails went out.
	 */
	private function date_emails( int $lead_id, DateTimeImmutable $sent_at ): void {
		global $wpdb;

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One update while seeding; the plugin's events are otherwise append-only.
			$wpdb->prepare(
				'UPDATE %i SET created_at = %s WHERE lead_id = %d AND type = %s',
				$wpdb->prefix . 'af_lead_events',
				$this->utc( $sent_at ),
				$lead_id,
				'email'
			)
		);
	}

	/**
	 * Logs each webhook send, spaced by the plugin's retry schedule, in the shape the plugin logs its own sends.
	 *
	 * @param int               $lead_id  The lead.
	 * @param DateTimeImmutable $received When the lead arrived.
	 * @param array             $sends    [HTTP status, milliseconds] per send.
	 * @phpstan-param list<array{0: int, 1: int}> $sends
	 * @return bool Whether the last send was delivered.
	 */
	private function webhook_history( int $lead_id, DateTimeImmutable $received, array $sends ): bool {
		$sent_at   = $received->modify( '+2 seconds' );
		$delivered = false;

		foreach ( $sends as $index => list( $http_status, $duration_ms ) ) {
			$attempt   = $index + 1;
			$delivered = $http_status >= 200 && $http_status < 300;
			$wait      = Webhook_Dispatcher::RETRY_MINUTES[ $index ] ?? null;
			$next_at   = $delivered || null === $wait ? null : $sent_at->modify( sprintf( '+%d minutes', $wait ) );

			$this->plugin->events()->add(
				$lead_id,
				'webhook_attempt',
				array(
					'attempt'       => $attempt,
					'url'           => $this->webhook_url,
					'status'        => $http_status,
					'reason'        => get_status_header_desc( $http_status ),
					'duration_ms'   => $duration_ms,
					'error'         => '',
					'auth'          => 'signed',
					'next_retry_at' => null === $next_at ? '' : $this->utc( $next_at ),
				),
				$this->utc( $sent_at )
			);

			$sent_at = $next_at ?? $sent_at;
		}

		return $delivered;
	}

	/**
	 * Finds the newest lead from an email address, for answers that carry no reference (not a job).
	 *
	 * @param string $email The visitor's email.
	 * @return array<string, mixed>|null The lead row.
	 */
	private function latest_lead_from( string $email ): ?array {
		global $wpdb;

		$reference = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One lookup while seeding; the plugin has no query by email.
			$wpdb->prepare( 'SELECT reference FROM %i WHERE email = %s ORDER BY id DESC LIMIT 1', $wpdb->prefix . 'af_leads', $email )
		);

		return is_string( $reference ) ? $this->plugin->leads()->find_by_reference( $reference ) : null;
	}

	/**
	 * A sample time in the site's time zone, moved by the shift.
	 *
	 * @param string $time 'Y-m-d H:i'.
	 * @throws RuntimeException When the time is not in that format.
	 */
	private function local( string $time ): DateTimeImmutable {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $time, wp_timezone() );
		if ( false === $parsed ) {
			throw new RuntimeException( sprintf( 'Sample time "%s" is not in Y-m-d H:i format.', esc_html( $time ) ) );
		}

		return $parsed->modify( sprintf( '%+d seconds', $this->shift ) );
	}

	/**
	 * A time as the plugin stores it.
	 *
	 * @param DateTimeImmutable $time Any time.
	 * @return string 'Y-m-d H:i:s' in UTC.
	 */
	private function utc( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}
}
