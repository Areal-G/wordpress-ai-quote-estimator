<?php
/**
 * Hourly limits for visitors and for the whole site.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

/**
 * A sliding one-hour window of request times per bucket, kept in a transient. Each estimate costs an API call,
 * so the limits cap both one visitor's requests and the site's total spend.
 */
final class Rate_Limiter {

	public const PREFIX = 'af_estimates_rl_';
	public const WINDOW = HOUR_IN_SECONDS;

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
	 * Seconds until the bucket has room again, or 0 when it has room now.
	 *
	 * @param string $bucket Bucket name.
	 * @param int    $limit  Requests allowed per hour.
	 */
	public function retry_after( string $bucket, int $limit ): int {
		$hits = $this->hits( $bucket );

		if ( count( $hits ) < $limit ) {
			return 0;
		}

		// Room comes back when the oldest hit that keeps the bucket full leaves the window.
		$oldest = $hits[ count( $hits ) - $limit ];

		return max( 1, $oldest + self::WINDOW - ( $this->clock )() );
	}

	/**
	 * Counts a request in the bucket.
	 *
	 * @param string $bucket Bucket name.
	 */
	public function record( string $bucket ): void {
		$hits   = $this->hits( $bucket );
		$hits[] = ( $this->clock )();

		set_transient( $this->key( $bucket ), $hits, self::WINDOW );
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
	 * Request times inside the window, oldest first.
	 *
	 * @param string $bucket Bucket name.
	 * @return list<int>
	 */
	private function hits( string $bucket ): array {
		$stored = get_transient( $this->key( $bucket ) );
		$since  = ( $this->clock )() - self::WINDOW;
		$hits   = array();

		foreach ( is_array( $stored ) ? $stored : array() as $time ) {
			if ( is_int( $time ) && $time > $since ) {
				$hits[] = $time;
			}
		}

		sort( $hits );

		return $hits;
	}

	/**
	 * The transient name for a bucket.
	 *
	 * @param string $bucket Bucket name.
	 */
	private function key( string $bucket ): string {
		return self::PREFIX . $bucket;
	}
}
