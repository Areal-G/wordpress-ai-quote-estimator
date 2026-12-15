<?php
/**
 * Hourly limits for visitors and for the whole site.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

use AlderFinch\Estimates\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * A sliding one-hour window per bucket, counted in one-minute slots of the rate-limit table. Each estimate costs an
 * API call, so the limits cap both one visitor's requests and the site's total spend.
 *
 * Taking a slot is one atomic increment followed by a count, so parallel requests cannot all pass on the same
 * stale number: each one counts the others' hits too. A request that finds the bucket over its limit gives its hit
 * back. Two racing requests can then both be refused, which is the safe way to be wrong for a spending cap.
 */
final class Rate_Limiter {

	public const WINDOW = HOUR_IN_SECONDS;
	public const SLOT   = MINUTE_IN_SECONDS;

	/**
	 * Returns the current time; replaceable in tests.
	 *
	 * @var \Closure(): int
	 */
	private \Closure $clock;

	/**
	 * Creates a limiter.
	 *
	 * @param (\Closure(): int)|null $clock Returns the current Unix time; time() when null.
	 */
	public function __construct( ?\Closure $clock = null ) {
		$this->clock = $clock ?? static fn(): int => time();
	}

	/**
	 * Takes one request from the bucket when it has room. Returns 0 when the request may go ahead (and is counted),
	 * or the seconds until the bucket has room again (and the request is not counted).
	 *
	 * @param string $bucket Bucket name, up to 64 characters.
	 * @param int    $limit  Requests allowed per hour.
	 */
	public function consume( string $bucket, int $limit ): int {
		global $wpdb;

		$table = Schema::rate_limits_table();
		$slot  = $this->current_slot();

		$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (bucket, slot, hits) VALUES (%s, %d, 1) ON DUPLICATE KEY UPDATE hits = hits + 1", $bucket, $slot ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; one atomic increment.

		$slots = $this->slots( $bucket );
		$total = array_sum( $slots );

		if ( $total <= $limit ) {
			return 0;
		}

		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits - 1 WHERE bucket = %s AND slot = %d AND hits > 0", $bucket, $slot ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; gives the refused hit back.

		return $this->wait_for_room( $slots, $total - $limit );
	}

	/**
	 * Requests counted in the bucket over the last hour.
	 *
	 * @param string $bucket Bucket name.
	 */
	public function count( string $bucket ): int {
		return array_sum( $this->slots( $bucket ) );
	}

	/**
	 * Deletes slots that have left the window, for every bucket. Run by the daily purge.
	 */
	public function prune(): void {
		global $wpdb;

		$table = Schema::rate_limits_table();

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE slot <= %d", $this->current_slot() - $this->slots_per_window() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
	}

	/**
	 * Empties every bucket.
	 */
	public static function reset(): void {
		global $wpdb;

		$wpdb->query( 'DELETE FROM ' . Schema::rate_limits_table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Custom table, no input.
	}

	/**
	 * The bucket name for one visitor.
	 *
	 * @param string $visitor_hash The visitor's hashed address.
	 */
	public static function visitor_bucket( string $visitor_hash ): string {
		return 'v_' . substr( $visitor_hash, 0, 32 );
	}

	/**
	 * Hits per slot inside the window, oldest first.
	 *
	 * @param string $bucket Bucket name.
	 * @return array<int, int> Hits keyed by slot number.
	 */
	private function slots( string $bucket ): array {
		global $wpdb;

		$table = Schema::rate_limits_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT slot, hits FROM {$table} WHERE bucket = %s AND slot > %d ORDER BY slot ASC", $bucket, $this->current_slot() - $this->slots_per_window() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
		$slots = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$slots[ (int) $row['slot'] ] = (int) $row['hits'];
		}

		return $slots;
	}

	/**
	 * Seconds until enough of the oldest hits leave the window to make room.
	 *
	 * @param array<int, int> $slots  Hits keyed by slot, oldest first, including the refused hit.
	 * @param int             $excess How many hits must leave.
	 */
	private function wait_for_room( array $slots, int $excess ): int {
		$left = 0;

		foreach ( $slots as $slot => $hits ) {
			$left += $hits;

			if ( $left >= $excess ) {
				return max( 1, ( $slot + $this->slots_per_window() ) * self::SLOT - ( $this->clock )() );
			}
		}

		return self::WINDOW;
	}

	/**
	 * The slot the current time falls in.
	 */
	private function current_slot(): int {
		return intdiv( ( $this->clock )(), self::SLOT );
	}

	/**
	 * Slots in one window.
	 */
	private function slots_per_window(): int {
		return intdiv( self::WINDOW, self::SLOT );
	}
}
