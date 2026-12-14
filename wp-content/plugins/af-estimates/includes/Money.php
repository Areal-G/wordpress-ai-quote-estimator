<?php
/**
 * Money formatting.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

/**
 * Formats whole US dollars the same way everywhere: admin screens, emails and exports.
 */
final class Money {

	/**
	 * One amount, for example "$30,300".
	 *
	 * @param int $amount Whole dollars.
	 */
	public static function format( int $amount ): string {
		return '$' . number_format_i18n( $amount );
	}

	/**
	 * A range, for example "$30,300–$42,700".
	 *
	 * @param int    $low       Low end in whole dollars.
	 * @param int    $high      High end in whole dollars.
	 * @param string $separator Text between the two amounts.
	 */
	public static function range( int $low, int $high, string $separator = '–' ): string {
		return self::format( $low ) . $separator . self::format( $high );
	}

	/**
	 * A unit price range with one currency sign, for example "$1,800–2,600".
	 *
	 * @param int $low  Low unit price.
	 * @param int $high High unit price.
	 */
	public static function unit_range( int $low, int $high ): string {
		if ( $low === $high ) {
			return self::format( $low );
		}

		return self::format( $low ) . '–' . number_format_i18n( $high );
	}

	/**
	 * A rounded amount for summary cards, for example "$24k".
	 *
	 * @param int $amount Whole dollars.
	 */
	public static function short( int $amount ): string {
		if ( $amount < 1000 ) {
			return self::format( $amount );
		}

		return '$' . number_format_i18n( (int) round( $amount / 1000 ) ) . 'k';
	}

	/**
	 * A small cost such as an API call, for example "about $0.04".
	 *
	 * @param float $dollars Cost in dollars.
	 */
	public static function cost( float $dollars ): string {
		if ( $dollars < 0.01 ) {
			return __( 'under $0.01', 'af-estimates' );
		}

		/* translators: %s: cost in dollars, for example $0.04. */
		return sprintf( __( 'about %s', 'af-estimates' ), '$' . number_format_i18n( $dollars, 2 ) );
	}
}
