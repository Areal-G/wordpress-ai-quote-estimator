<?php
/**
 * The company's contact details, in one place.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Name, phone, address and hours used by the header, footer, patterns and structured data.
 */
final class Business {

	public const NAME          = 'Alder & Finch Renovation';
	public const SHORT_NAME    = 'Alder & Finch';
	public const PHONE         = '(253) 555-0142';
	public const PHONE_E164    = '+12535550142';
	public const EMAIL         = 'hello@alderfinch.example';
	public const STREET        = '2104 N 30th St';
	public const CITY          = 'Tacoma';
	public const REGION        = 'WA';
	public const POSTCODE      = '98403';
	public const COUNTRY       = 'US';
	public const OPENS         = '08:00';
	public const CLOSES        = '17:00';
	public const OPEN_DAYS     = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' );
	public const AREAS_SERVED  = array( 'Tacoma', 'Gig Harbor', 'University Place', 'Fircrest', 'Lakewood', 'Puyallup' );
	public const PROJECT_LEAD  = 'Sam Ortega';
	public const ESTIMATE_PATH = '/get-an-estimate/';
	public const VISIT_PATH    = '/about/#visit';

	/**
	 * Link target for the phone number.
	 */
	public static function phone_href(): string {
		return 'tel:' . self::PHONE_E164;
	}

	/**
	 * The street address on one line.
	 */
	public static function address_line(): string {
		return sprintf( '%s, %s, %s %s', self::STREET, self::CITY, self::REGION, self::POSTCODE );
	}

	/**
	 * Opening hours as people read them.
	 */
	public static function hours_label(): string {
		return __( 'Mon–Fri 8:00–17:00', 'alder-finch' );
	}

	/**
	 * Opening hours in a sentence, for running text.
	 */
	public static function hours_sentence(): string {
		return __( 'weekdays 8 to 5', 'alder-finch' );
	}

	/**
	 * Where the company works.
	 */
	public static function area_label(): string {
		return __( 'Kitchens and bathrooms across Tacoma, Gig Harbor and the South Sound', 'alder-finch' );
	}

	/**
	 * The licence line in the header strip.
	 */
	public static function licence_label(): string {
		return __( 'Licensed, bonded and insured', 'alder-finch' );
	}

	/**
	 * Absolute URL of the estimate page.
	 */
	public static function estimate_url(): string {
		return home_url( self::ESTIMATE_PATH );
	}
}
