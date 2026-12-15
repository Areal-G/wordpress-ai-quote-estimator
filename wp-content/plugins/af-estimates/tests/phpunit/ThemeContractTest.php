<?php
/**
 * The plugin functions the alder-finch theme calls.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Labels;
use AlderFinch\Estimates\Money;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Pricing\Price_Book;
use AlderFinch\Estimates\Settings;

/**
 * The theme shows the price book's tiers and formats money with the plugin's formatter, and the plugin reads the
 * business details the theme provides, so each side relies on a fixed shape.
 */
final class ThemeContractTest extends Test_Case {

	/**
	 * Project types the theme's service pages show tiers for.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function service_type_provider(): array {
		return array(
			'kitchen'  => array( 'kitchen' ),
			'bathroom' => array( 'bathroom' ),
			'several'  => array( 'several' ),
		);
	}

	/**
	 * Tiers come back as label, low, high, in the price book's order.
	 *
	 * @dataProvider service_type_provider
	 *
	 * @param string $slug Project type.
	 */
	public function test_tiers_have_the_shape_the_theme_reads( string $slug ): void {
		$tiers = Plugin::instance()->price_book()->tiers( $slug );

		$this->assertCount( 3, $tiers );
		$this->assertTrue( array_is_list( $tiers ) );

		$previous_low = 0;
		foreach ( $tiers as $tier ) {
			$this->assertSame( array( 'label', 'low', 'high' ), array_keys( $tier ) );
			$this->assertIsString( $tier['label'] );
			$this->assertGreaterThan( $previous_low, $tier['low'] );
			$this->assertGreaterThan( $tier['low'], $tier['high'] );
			$previous_low = $tier['low'];
		}
	}

	public function test_kitchen_tiers_follow_the_saved_price_book(): void {
		$this->assertSame(
			array(
				'label' => 'Refresh',
				'low'   => 18000,
				'high'  => 30000,
			),
			Plugin::instance()->price_book()->tiers( 'kitchen' )[0]
		);

		$stored = Price_Book::bundled()->to_array();
		$stored['project_types']['kitchen']['tiers'][0] = array( 'Refresh', 19000, 31000 );
		update_option( Price_Book::OPTION, $stored );

		$this->assertSame( 19000, Plugin::instance()->price_book()->tiers( 'kitchen' )[0]['low'] );
	}

	public function test_an_unknown_type_has_no_tiers(): void {
		$this->assertSame( array(), Plugin::instance()->price_book()->tiers( 'roofing' ) );
	}

	/**
	 * Amounts and how short() writes them.
	 *
	 * @return array<string, array{0: int, 1: string}>
	 */
	public function short_provider(): array {
		return array(
			'under a thousand'    => array( 950, '$950' ),
			'whole thousand'      => array( 1000, '$1k' ),
			'one decimal'         => array( 1500, '$1.5k' ),
			'line item'           => array( 1800, '$1.8k' ),
			'rounds the decimal'  => array( 2649, '$2.6k' ),
			'rounds up to ten'    => array( 9960, '$10k' ),
			'whole thousands'     => array( 18000, '$18k' ),
			'rounds to thousands' => array( 42700, '$43k' ),
			'six figures'         => array( 110000, '$110k' ),
		);
	}

	/**
	 * One decimal under $10k, whole thousands above, as on the boards ("$1.8k–2.6k", "$18k–$30k").
	 *
	 * @dataProvider short_provider
	 *
	 * @param int    $amount   Whole dollars.
	 * @param string $expected Formatted.
	 */
	public function test_short_amounts( int $amount, string $expected ): void {
		$this->assertSame( $expected, Money::short( $amount ) );
	}

	public function test_short_range(): void {
		$this->assertSame( '$18k–$30k', Money::short_range( 18000, 30000 ) );
	}

	public function test_full_amounts_and_ranges(): void {
		$this->assertSame( '$30,300', Money::format( 30300 ) );
		$this->assertSame( '$30,300–$42,700', Money::range( 30300, 42700 ) );
		$this->assertSame( '$1,800–2,600', Money::unit_range( 1800, 2600 ) );
	}
	/**
	 * The theme's business details.
	 *
	 * @return array<string, string>
	 */
	public static function business_details(): array {
		return array(
			'name'       => 'Alder & Finch Renovation',
			'short_name' => 'Alder & Finch',
			'phone'      => '(253) 555-0142',
			'email'      => 'hello@alderfinch.example',
		);
	}

	public function test_empty_business_settings_come_from_the_theme(): void {
		add_filter( Settings::BUSINESS_FILTER, array( self::class, 'business_details' ) );
		$settings = Plugin::instance()->settings();

		$this->assertSame( '', Settings::defaults()['phone'], 'The plugin carries no company data of its own.' );
		$this->assertSame( '(253) 555-0142', $settings->phone() );
		$this->assertSame( 'Alder & Finch Renovation', $settings->business_name() );
		$this->assertSame( 'hello@alderfinch.example', $settings->business_email() );
		$this->assertSame( '(253) 555-0142', \AlderFinch\Estimates\block_config()['phone'] );
	}

	public function test_a_saved_phone_wins_over_the_theme(): void {
		add_filter( Settings::BUSINESS_FILTER, array( self::class, 'business_details' ) );
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), array( 'phone' => '(206) 555-0100' ) ) );

		$this->assertSame( '(206) 555-0100', Plugin::instance()->settings()->phone() );
	}

	public function test_without_the_theme_the_site_title_names_the_business(): void {
		// The suite runs with the alder-finch theme active, which fills the filter; this is a site without it.
		remove_all_filters( Settings::BUSINESS_FILTER );
		update_option( 'blogname', 'Cedar Row Builders' );
		$settings = Plugin::instance()->settings();

		$this->assertSame( '', $settings->phone() );
		$this->assertSame( 'Cedar Row Builders', $settings->business_name() );
		$this->assertSame( '', $settings->business_email() );
	}

	public function test_finish_hints_cover_every_finish_level(): void {
		$this->assertSame( array_keys( Labels::finish() ), array_keys( Labels::finish_hints() ) );
		$this->assertSame( 'In 3 to 6 months', Labels::start()['6-months'] );
		$this->assertSame( 'Budget-friendly', Labels::finish()['budget'] );
	}
}
