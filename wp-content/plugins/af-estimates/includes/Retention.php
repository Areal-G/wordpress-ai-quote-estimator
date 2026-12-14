<?php
/**
 * Deletes old leads.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

use AlderFinch\Estimates\Data\Lead_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * The daily job that deletes leads older than the retention period set on the settings page.
 */
final class Retention {

	public const HOOK  = 'af_estimates_purge';
	public const BATCH = 500;

	/**
	 * Stores leads.
	 *
	 * @var Lead_Repository
	 */
	private Lead_Repository $leads;

	/**
	 * Months leads are kept.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the job.
	 *
	 * @param Lead_Repository $leads    Stores leads.
	 * @param Settings        $settings Months leads are kept.
	 */
	public function __construct( Lead_Repository $leads, Settings $settings ) {
		$this->leads    = $leads;
		$this->settings = $settings;
	}

	/**
	 * Deletes leads received before the cut-off, in batches.
	 *
	 * @return int How many leads were deleted.
	 */
	public function purge(): int {
		$cutoff  = self::cutoff( $this->settings->retention_months() );
		$deleted = 0;

		do {
			$ids      = $this->leads->ids_created_before( $cutoff, self::BATCH );
			$found    = count( $ids );
			$deleted += $this->leads->delete( $ids );
		} while ( self::BATCH === $found );

		return $deleted;
	}

	/**
	 * The oldest time a lead may have been received and still be kept, 'Y-m-d H:i:s' in UTC.
	 *
	 * @param int $months Months leads are kept.
	 */
	public static function cutoff( int $months ): string {
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( sprintf( '-%d months', $months ) ) );
	}

	/**
	 * The date a lead will be deleted, for the lead page.
	 *
	 * @param string $created_at 'Y-m-d H:i:s' in UTC.
	 * @param int    $months     Months leads are kept.
	 */
	public static function delete_after( string $created_at, int $months ): int {
		return (int) strtotime( sprintf( '+%d months', $months ), (int) strtotime( $created_at . ' UTC' ) );
	}
}
