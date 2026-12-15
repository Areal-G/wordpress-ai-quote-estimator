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
 *
 * The values below are the theme's defaults. A site changes them with the alder_finch_business_details filter
 * (in a small plugin or mu-plugin), so a new phone number or address is one edit that reaches every page, the
 * menus and the JSON-LD at once.
 *
 * @phpstan-type Details array{
 *     name: string,
 *     short_name: string,
 *     phone: string,
 *     email: string,
 *     street: string,
 *     city: string,
 *     region: string,
 *     zip: string,
 *     country: string,
 *     opens: string,
 *     closes: string,
 *     open_days: list<string>,
 *     areas_served: list<string>,
 *     project_lead: string,
 *     estimate_path: string,
 *     visit_path: string
 * }
 */
final class Business {

	/**
	 * Filter that receives and returns the details array.
	 */
	public const FILTER = 'alder_finch_business_details';

	/**
	 * The theme's own details.
	 *
	 * @var Details
	 */
	private const DEFAULTS = array(
		'name'          => 'Alder & Finch Renovation',
		'short_name'    => 'Alder & Finch',
		'phone'         => '(253) 555-0142',
		'email'         => 'hello@alderfinch.example',
		'street'        => '2104 N 30th St',
		'city'          => 'Tacoma',
		'region'        => 'WA',
		'zip'           => '98403',
		'country'       => 'US',
		'opens'         => '08:00',
		'closes'        => '17:00',
		'open_days'     => array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ),
		'areas_served'  => array( 'Tacoma', 'Gig Harbor', 'University Place', 'Fircrest', 'Lakewood', 'Puyallup' ),
		'project_lead'  => 'Sam Ortega',
		'estimate_path' => '/get-an-estimate/',
		'visit_path'    => '/about/#visit',
	);

	/**
	 * Starts the filter from the theme's details, so code that applies it with an empty array (the estimates plugin,
	 * for a phone, name or email its owner left empty) gets them too. Priority 0 leaves every later callback free to
	 * change them.
	 */
	public static function register(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant holds alder_finch_business_details.
		add_filter( self::FILTER, static fn( $details ) => array_merge( self::DEFAULTS, is_array( $details ) ? $details : array() ), 0 );
	}

	/**
	 * Every detail, after the filter. A filtered value of the wrong type falls back to the default.
	 *
	 * @return Details
	 */
	public static function details(): array {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant holds alder_finch_business_details.
		$filtered = apply_filters( self::FILTER, self::DEFAULTS );
		if ( ! is_array( $filtered ) ) {
			return self::DEFAULTS;
		}

		$text = static function ( string $key ) use ( $filtered ): string {
			$value = $filtered[ $key ] ?? null;
			$base  = self::DEFAULTS[ $key ];

			return is_string( $value ) && '' !== trim( $value ) ? trim( $value ) : ( is_string( $base ) ? $base : '' );
		};
		$list = static function ( string $key ) use ( $filtered ): array {
			$value = is_array( $filtered[ $key ] ?? null ) ? $filtered[ $key ] : array();
			$items = array_values( array_map( 'trim', array_filter( $value, static fn( $item ): bool => is_string( $item ) && '' !== trim( $item ) ) ) );
			$base  = self::DEFAULTS[ $key ];

			return array() !== $items ? $items : ( is_array( $base ) ? $base : array() );
		};

		return array(
			'name'          => $text( 'name' ),
			'short_name'    => $text( 'short_name' ),
			'phone'         => $text( 'phone' ),
			'email'         => $text( 'email' ),
			'street'        => $text( 'street' ),
			'city'          => $text( 'city' ),
			'region'        => $text( 'region' ),
			'zip'           => $text( 'zip' ),
			'country'       => $text( 'country' ),
			'opens'         => $text( 'opens' ),
			'closes'        => $text( 'closes' ),
			'open_days'     => $list( 'open_days' ),
			'areas_served'  => $list( 'areas_served' ),
			'project_lead'  => $text( 'project_lead' ),
			'estimate_path' => $text( 'estimate_path' ),
			'visit_path'    => $text( 'visit_path' ),
		);
	}

	/**
	 * Trading name: "Alder & Finch Renovation".
	 */
	public static function name(): string {
		return self::details()['name'];
	}

	/**
	 * Name in the logo: "Alder & Finch".
	 */
	public static function short_name(): string {
		return self::details()['short_name'];
	}

	/**
	 * Phone number as people read it: "(253) 555-0142".
	 */
	public static function phone(): string {
		return self::details()['phone'];
	}

	/**
	 * Phone number in E.164 form for links and structured data: "+12535550142". A ten-digit number is read as
	 * North American.
	 */
	public static function phone_e164(): string {
		$digits = (string) preg_replace( '/\D+/', '', self::phone() );

		return '+' . ( 10 === strlen( $digits ) ? '1' . $digits : $digits );
	}

	/**
	 * Link target for the phone number.
	 */
	public static function phone_href(): string {
		return 'tel:' . self::phone_e164();
	}

	/**
	 * Email address.
	 */
	public static function email(): string {
		return self::details()['email'];
	}

	/**
	 * Street line of the address.
	 */
	public static function street(): string {
		return self::details()['street'];
	}

	/**
	 * Town or city.
	 */
	public static function city(): string {
		return self::details()['city'];
	}

	/**
	 * State: "WA".
	 */
	public static function region(): string {
		return self::details()['region'];
	}

	/**
	 * ZIP code.
	 */
	public static function zip(): string {
		return self::details()['zip'];
	}

	/**
	 * Two-letter country code.
	 */
	public static function country(): string {
		return self::details()['country'];
	}

	/**
	 * Opening time, 24-hour "HH:MM", as structured data wants it.
	 */
	public static function opens(): string {
		return self::details()['opens'];
	}

	/**
	 * Closing time, 24-hour "HH:MM".
	 */
	public static function closes(): string {
		return self::details()['closes'];
	}

	/**
	 * Days the office is open, as English day names.
	 *
	 * @return list<string>
	 */
	public static function open_days(): array {
		return self::details()['open_days'];
	}

	/**
	 * Towns the company works in.
	 *
	 * @return list<string>
	 */
	public static function areas_served(): array {
		return self::details()['areas_served'];
	}

	/**
	 * The person who prices and runs the jobs.
	 */
	public static function project_lead(): string {
		return self::details()['project_lead'];
	}

	/**
	 * Path of the estimate page.
	 */
	public static function estimate_path(): string {
		return self::details()['estimate_path'];
	}

	/**
	 * Path of the free site visit section.
	 */
	public static function visit_path(): string {
		return self::details()['visit_path'];
	}

	/**
	 * The street address on one line.
	 */
	public static function address_line(): string {
		return sprintf( '%s, %s, %s %s', self::street(), self::city(), self::region(), self::zip() );
	}

	/**
	 * Opening hours as people in the US read them: "Mon–Fri 8 am–5 pm".
	 */
	public static function hours_label(): string {
		$days = self::open_days();
		$span = count( $days ) > 1
			? self::day_abbreviation( $days[0] ) . '–' . self::day_abbreviation( $days[ count( $days ) - 1 ] )
			: self::day_abbreviation( $days[0] );

		/* translators: 1: days, for example "Mon–Fri". 2: opening time. 3: closing time. */
		return sprintf( __( '%1$s %2$s–%3$s', 'alder-finch' ), $span, self::clock( self::opens() ), self::clock( self::closes() ) );
	}

	/**
	 * Opening hours in a sentence, for running text: "weekdays 8 am to 5 pm". The spaces inside each time do
	 * not break, so a line never ends on "8".
	 */
	public static function hours_sentence(): string {
		/* translators: 1: opening time, for example "8 am". 2: closing time. */
		return sprintf( __( 'weekdays %1$s to %2$s', 'alder-finch' ), self::clock( self::opens() ), self::clock( self::closes() ) );
	}

	/**
	 * Where the company works.
	 */
	public static function area_label(): string {
		return __( 'Kitchens and bathrooms across Tacoma, Gig Harbor and the South Sound', 'alder-finch' );
	}

	/**
	 * The license line used in the header strip, the phone menu and the trust strip.
	 */
	public static function license_label(): string {
		return __( 'Licensed, bonded and insured', 'alder-finch' );
	}

	/**
	 * Absolute URL of the estimate page.
	 */
	public static function estimate_url(): string {
		return home_url( self::estimate_path() );
	}

	/**
	 * Absolute URL of the free site visit section.
	 */
	public static function visit_url(): string {
		return home_url( self::visit_path() );
	}

	/**
	 * A 24-hour "HH:MM" time as "8 am" or "5:30 pm", with a non-breaking space before the suffix.
	 *
	 * @param string $time 24-hour time.
	 */
	public static function clock( string $time ): string {
		if ( 1 !== preg_match( '/^(\d{1,2}):(\d{2})$/', $time, $parts ) ) {
			return $time;
		}

		$hour   = (int) $parts[1];
		$suffix = $hour < 12 ? __( 'am', 'alder-finch' ) : __( 'pm', 'alder-finch' );
		$hour12 = 0 === $hour % 12 ? 12 : $hour % 12;
		$clock  = '00' === $parts[2] ? (string) $hour12 : $hour12 . ':' . $parts[2];

		return $clock . "\u{00A0}" . $suffix;
	}

	/**
	 * "Monday" as "Mon".
	 *
	 * @param string $day English day name.
	 */
	private static function day_abbreviation( string $day ): string {
		return substr( $day, 0, 3 );
	}
}
