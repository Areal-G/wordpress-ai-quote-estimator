<?php
/**
 * Money formatting for prices shown on the site.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Formats whole US dollars. The editor's preview uses the same rules (src/shared/money.js).
 */
final class Money {

	/**
	 * Full amount with thousands separators: 30300 becomes "$30,300".
	 *
	 * @param int $dollars Whole dollars.
	 */
	public static function full( int $dollars ): string {
		return '$' . number_format( $dollars );
	}

	/**
	 * Short amount for ranges in running text: 18000 becomes "$18k", 1500 becomes "$1.5k", 900 stays "$900".
	 *
	 * @param int $dollars Whole dollars.
	 */
	public static function short( int $dollars ): string {
		if ( abs( $dollars ) < 1000 ) {
			return '$' . $dollars;
		}

		$thousands = round( $dollars / 1000, 1 );

		return '$' . rtrim( rtrim( number_format( $thousands, 1, '.', '' ), '0' ), '.' ) . 'k';
	}

	/**
	 * Short range: "$18k–$30k".
	 *
	 * @param int $low  Low end in whole dollars.
	 * @param int $high High end in whole dollars.
	 */
	public static function short_range( int $low, int $high ): string {
		return self::short( $low ) . '–' . self::short( $high );
	}

	/**
	 * Full range: "$13,200–$17,600".
	 *
	 * @param int $low  Low end in whole dollars.
	 * @param int $high High end in whole dollars.
	 */
	public static function full_range( int $low, int $high ): string {
		return self::full( $low ) . '–' . self::full( $high );
	}
}
