<?php
/**
 * The summary cards above the leads list.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Admin;

use AlderFinch\Estimates\Data\Lead_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * This month's numbers: leads, site visits booked, the typical estimate and webhook delivery. Requests marked
 * "Not a job" are left out, because they are not leads.
 *
 * @phpstan-type Stats array{leads: int, visits: int, visit_percent: int, median_low: int|null, median_high: int|null, delivered: int, retrying: int}
 */
final class Lead_Stats {

	/**
	 * Stores leads.
	 *
	 * @var Lead_Repository
	 */
	private Lead_Repository $leads;

	/**
	 * Creates the stats.
	 *
	 * @param Lead_Repository $leads Stores leads.
	 */
	public function __construct( Lead_Repository $leads ) {
		$this->leads = $leads;
	}

	/**
	 * Midnight on the first of this month in the site's time zone, as 'Y-m-d H:i:s' in UTC.
	 *
	 * @param \DateTimeImmutable|null $now The current time; now when null.
	 */
	public static function month_start( ?\DateTimeImmutable $now = null ): string {
		$local = ( $now ?? new \DateTimeImmutable( 'now' ) )->setTimezone( wp_timezone() );

		return $local->setDate( (int) $local->format( 'Y' ), (int) $local->format( 'n' ), 1 )
			->setTime( 0, 0 )
			->setTimezone( new \DateTimeZone( 'UTC' ) )
			->format( 'Y-m-d H:i:s' );
	}

	/**
	 * The numbers for the cards.
	 *
	 * @param string $since 'Y-m-d H:i:s' in UTC; the start of this month when empty.
	 * @return Stats
	 */
	public function compute( string $since = '' ): array {
		$rows = array_filter(
			$this->leads->summary_since( '' !== $since ? $since : self::month_start() ),
			static fn( array $row ): bool => 'not_a_job' !== $row['status']
		);

		$lows      = array();
		$highs     = array();
		$visits    = 0;
		$delivered = 0;
		$retrying  = 0;

		foreach ( $rows as $row ) {
			if ( in_array( $row['status'], array( 'visit_booked', 'won' ), true ) ) {
				++$visits;
			}

			if ( 'ai' === $row['pricing'] && null !== $row['estimate_low'] && null !== $row['estimate_high'] ) {
				$lows[]  = $row['estimate_low'];
				$highs[] = $row['estimate_high'];
			}

			if ( 'delivered' === $row['webhook_status'] ) {
				++$delivered;
			} elseif ( in_array( $row['webhook_status'], array( 'pending', 'retrying' ), true ) ) {
				++$retrying;
			}
		}

		$count = count( $rows );

		return array(
			'leads'         => $count,
			'visits'        => $visits,
			'visit_percent' => $count > 0 ? (int) round( $visits / $count * 100 ) : 0,
			'median_low'    => self::median( $lows ),
			'median_high'   => self::median( $highs ),
			'delivered'     => $delivered,
			'retrying'      => $retrying,
		);
	}

	/**
	 * The median of whole numbers, rounded to whole dollars; null for an empty list.
	 *
	 * @param list<int> $values Values.
	 */
	public static function median( array $values ): ?int {
		if ( array() === $values ) {
			return null;
		}

		sort( $values );
		$middle = intdiv( count( $values ), 2 );

		return 0 === count( $values ) % 2
			? (int) round( ( $values[ $middle - 1 ] + $values[ $middle ] ) / 2 )
			: $values[ $middle ];
	}
}
