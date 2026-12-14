<?php
/**
 * HomeAndConstructionBusiness structured data.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the company for search engines on every page.
 */
final class Business_Schema {

	/**
	 * The business node.
	 *
	 * @param string                     $home_url   Site home URL, with a trailing slash.
	 * @param string                     $logo_url   Absolute URL of the logo.
	 * @param string                     $image_url  Absolute URL of a photo of the work.
	 * @param array{low: int, high: int} $price_span Cheapest and dearest tier across the services.
	 * @return array<string, mixed>
	 */
	public static function build( string $home_url, string $logo_url, string $image_url, array $price_span ): array {
		return array(
			'@type'                     => 'HomeAndConstructionBusiness',
			'@id'                       => self::id( $home_url ),
			'name'                      => Business::NAME,
			'url'                       => $home_url,
			'telephone'                 => Business::PHONE_E164,
			'email'                     => Business::EMAIL,
			'logo'                      => $logo_url,
			'image'                     => $image_url,
			'priceRange'                => Money::full_range( $price_span['low'], $price_span['high'] ),
			'address'                   => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => Business::STREET,
				'addressLocality' => Business::CITY,
				'addressRegion'   => Business::REGION,
				'postalCode'      => Business::POSTCODE,
				'addressCountry'  => Business::COUNTRY,
			),
			'areaServed'                => array_map(
				static fn( string $city ): array => array(
					'@type' => 'City',
					'name'  => $city . ', ' . Business::REGION,
				),
				Business::AREAS_SERVED
			),
			'openingHoursSpecification' => array(
				array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => Business::OPEN_DAYS,
					'opens'     => Business::OPENS,
					'closes'    => Business::CLOSES,
				),
			),
		);
	}

	/**
	 * The node's identifier, so other nodes can point at the business.
	 *
	 * @param string $home_url Site home URL, with a trailing slash.
	 */
	public static function id( string $home_url ): string {
		return $home_url . '#business';
	}
}
