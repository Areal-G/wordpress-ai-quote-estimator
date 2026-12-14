<?php
/**
 * Price data for the services.
 *
 * @package AlderFinch
 */

// phpcs:disable WordPress.Files.FileName -- PHPUnit loads each test class from a file with the class name.

declare( strict_types=1 );

namespace AlderFinch\Theme\Tests;

use AlderFinch\Theme\Services;
use AlderFinch\Theme\Tiers;
use PHPUnit\Framework\TestCase;

/**
 * The one place prices live: every tier valid, and the menu and card prices derived from it.
 *
 * @phpstan-import-type Service from Services
 */
final class Services_Test extends TestCase {

	/**
	 * Every service has three valid tiers, exactly one featured, rising in price.
	 */
	public function test_every_service_has_three_valid_tiers_with_one_featured(): void {
		foreach ( Services::all() as $service ) {
			$tiers = Tiers::valid( $service['tiers'] );

			$this->assertCount( 3, $tiers, $service['key'] );
			$this->assertCount( 1, array_filter( array_column( $tiers, 'featured' ) ), $service['key'] );
			$lows   = array_column( $tiers, 'low' );
			$sorted = $lows;
			sort( $sorted );
			$this->assertSame( $sorted, $lows, $service['key'] );
		}
	}

	/**
	 * The menu shows the full span of the tiers, or "From" when there is no usual ceiling.
	 */
	public function test_menu_prices_match_the_approved_menu(): void {
		$this->assertSame( '$18k–$110k', Services::menu_price( $this->service( 'kitchen' ) ) );
		$this->assertSame( '$16k–$42k', Services::menu_price( $this->service( 'bathroom' ) ) );
		$this->assertSame( 'From $90k', Services::menu_price( $this->service( 'whole-home' ) ) );
	}

	/**
	 * Cards show the typical range.
	 */
	public function test_typical_prices(): void {
		$this->assertSame( '$38k–$85k', Services::typical_price( $this->service( 'kitchen' ) ) );
		$this->assertSame( '$90k', Services::typical_price( $this->service( 'whole-home' ) ) );
	}

	/**
	 * The business price range covers every tier.
	 */
	public function test_overall_span(): void {
		$this->assertSame(
			array(
				'low'  => 16000,
				'high' => 260000,
			),
			Services::overall_span()
		);
	}

	/**
	 * Unknown services have no data.
	 */
	public function test_unknown_service(): void {
		$this->assertNull( Services::find( 'garage' ) );
		$this->assertSame( array(), Services::tiers( 'garage' ) );
	}

	/**
	 * A service by key.
	 *
	 * @param string $key Service key.
	 * @return array<string, mixed>
	 * @phpstan-return Service
	 */
	private function service( string $key ): array {
		$service = Services::find( $key );
		if ( null === $service ) {
			$this->fail( sprintf( 'No service with the key "%s".', $key ) );
		}

		return $service;
	}
}
