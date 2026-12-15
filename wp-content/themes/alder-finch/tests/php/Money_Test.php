<?php
/**
 * Money formatting.
 *
 * @package AlderFinch
 */

// phpcs:disable WordPress.Files.FileName -- PHPUnit loads each test class from a file with the class name.

declare( strict_types=1 );

namespace AlderFinch\Theme\Tests;

use AlderFinch\Theme\Money;
use PHPUnit\Framework\TestCase;

/**
 * Money is formatted the same way everywhere: headers, tiers, sample estimate and structured data.
 */
final class Money_Test extends TestCase {

	/**
	 * Short amounts and what they should read.
	 *
	 * @return array<string, array{int, string}>
	 */
	public static function short_amounts(): array {
		return array(
			'thousands'        => array( 18000, '$18k' ),
			'over a hundred k' => array( 110000, '$110k' ),
			'one decimal'      => array( 1500, '$1.5k' ),
			'just under 10k'   => array( 9940, '$9.9k' ),
			'whole from 10k'   => array( 12500, '$13k' ),
			'round thousand'   => array( 1000, '$1k' ),
			'under a thousand' => array( 999, '$999' ),
			'zero'             => array( 0, '$0' ),
		);
	}

	/**
	 * Short amounts.
	 *
	 * @param int    $dollars  Whole dollars.
	 * @param string $expected Formatted amount.
	 *
	 * @dataProvider short_amounts
	 */
	public function test_short( int $dollars, string $expected ): void {
		$this->assertSame( $expected, Money::short( $dollars ) );
	}

	/**
	 * Full amounts keep every digit with thousands separators.
	 */
	public function test_full(): void {
		$this->assertSame( '$30,300', Money::full( 30300 ) );
		$this->assertSame( '$650', Money::full( 650 ) );
		$this->assertSame( '$1,250,000', Money::full( 1250000 ) );
	}

	/**
	 * Ranges join with an en dash and no spaces.
	 */
	public function test_ranges(): void {
		$this->assertSame( '$18k–$30k', Money::short_range( 18000, 30000 ) );
		$this->assertSame( '$13,200–$17,600', Money::full_range( 13200, 17600 ) );
	}
}
