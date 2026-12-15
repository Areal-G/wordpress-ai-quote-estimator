<?php
/**
 * Price data for the services.
 *
 * @package AlderFinch
 */

// phpcs:disable WordPress.Files.FileName -- PHPUnit loads each test class from a file with the class name.

declare( strict_types=1 );

namespace AlderFinch\Theme\Tests;

use AlderFinch\Estimates\Plugin;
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
		$this->assertSame( '$38k–$65k', Services::typical_price( $this->service( 'kitchen' ) ) );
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
	 * With the plugin active, each tier's price is the price book's, tier by tier, so a price changed there shows
	 * everywhere the theme prints it.
	 */
	public function test_prices_come_from_the_price_book(): void {
		if ( ! class_exists( Plugin::class ) ) {
			$this->markTestSkipped( 'Needs the estimates plugin.' );
		}

		foreach ( array( 'kitchen', 'bathroom' ) as $key ) {
			$service = $this->service( $key );
			$book    = Plugin::instance()->price_book()->tiers( $service['project_type'] );

			$this->assertSame( array_column( $book, 'low' ), array_column( $service['tiers'], 'low' ), $key );
			$this->assertSame( array_column( $book, 'high' ), array_column( $service['tiers'], 'high' ), $key );
		}
	}

	/**
	 * The prices filter changes a tier's price; a price that is not two whole numbers leaves the tier as it was.
	 */
	public function test_prices_filter(): void {
		$before = $this->service( 'kitchen' )['tiers'];
		$filter = static function ( array $prices, string $key ): array {
			if ( 'kitchen' === $key ) {
				$prices[0] = array(
					'low'  => 20000,
					'high' => 31000,
				);
				$prices[1] = array(
					'low'  => 40000,
					'high' => 'lots',
				);
			}
			return $prices;
		};
		add_filter( Services::PRICES_FILTER, $filter, 10, 2 );

		try {
			$tiers = $this->service( 'kitchen' )['tiers'];
		} finally {
			remove_filter( Services::PRICES_FILTER, $filter );
		}

		$this->assertSame( array( 20000, 31000 ), array( $tiers[0]['low'], $tiers[0]['high'] ) );
		$this->assertSame( array( $before[1]['low'], $before[1]['high'] ), array( $tiers[1]['low'], $tiers[1]['high'] ) );
	}

	/**
	 * Each service names the plugin's project type, which links a tiers block and the estimate card to it.
	 */
	public function test_project_types(): void {
		$this->assertSame( 'kitchen', Services::for_project_type( 'kitchen' )['key'] ?? null );
		$this->assertSame( 'whole-home', Services::for_project_type( 'several' )['key'] ?? null );
		$this->assertNull( Services::for_project_type( 'garage' ) );
	}

	/**
	 * A tiers block linked to a service shows the service's prices by position and drops tiers it has no price for;
	 * an unlinked block keeps its own.
	 */
	public function test_linked_tiers_block(): void {
		$kitchen = $this->service( 'kitchen' );
		$typed   = array(
			array(
				'name' => 'Refresh',
				'low'  => 1,
				'high' => 2,
			),
			array( 'name' => 'Remodel' ),
			array( 'name' => 'Extra' ),
			array( 'name' => 'Beyond the book' ),
		);

		$linked = Tiers::for_block(
			array(
				'projectType' => 'kitchen',
				'tiers'       => $typed,
			)
		);
		$this->assertSame( array( 'Refresh', 'Remodel', 'Extra' ), array_column( $linked, 'name' ) );
		$this->assertSame( array_column( $kitchen['tiers'], 'low' ), array_column( $linked, 'low' ) );
		$this->assertSame( 'kitchen', Tiers::linked_service( array( 'projectType' => 'kitchen' ) )['key'] ?? null );

		$this->assertSame( array( 'Refresh' ), array_column( Tiers::for_block( array( 'tiers' => $typed ) ), 'name' ) );
		$this->assertNull( Tiers::linked_service( array( 'projectType' => '' ) ) );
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
