<?php
/**
 * When the team promises to reply.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

/**
 * Works out "noon on the next working day" (Monday to Friday) in the site's time zone.
 */
final class Working_Days {

	/**
	 * Noon on the given number of working days after today, as an ISO 8601 time with the site's offset.
	 *
	 * @param int                     $working_days Working days to add, at least 1.
	 * @param \DateTimeImmutable|null $now          The current time; now when null.
	 */
	public static function reply_by( int $working_days, ?\DateTimeImmutable $now = null ): string {
		$day = ( $now ?? new \DateTimeImmutable( 'now' ) )->setTimezone( wp_timezone() )->setTime( 12, 0 );

		$needed = max( 1, $working_days );

		for ( $added = 0; $added < $needed; ) {
			$day = $day->modify( '+1 day' );

			if ( (int) $day->format( 'N' ) <= 5 ) {
				++$added;
			}
		}

		return $day->format( 'Y-m-d\TH:i:sP' );
	}
}
