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
			'name'                      => Business::name(),
			'url'                       => $home_url,
			'telephone'                 => Business::phone_e164(),
			'email'                     => Business::email(),
			'logo'                      => $logo_url,
			'image'                     => $image_url,
			'priceRange'                => Money::full_range( $price_span['low'], $price_span['high'] ),
			'address'                   => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => Business::street(),
				'addressLocality' => Business::city(),
				'addressRegion'   => Business::region(),
				'postalCode'      => Business::zip(),
				'addressCountry'  => Business::country(),
			),
			'areaServed'                => array_map(
				static fn( string $city ): array => array(
					'@type' => 'City',
					'name'  => $city . ', ' . Business::region(),
				),
				Business::areas_served()
			),
			'openingHoursSpecification' => array(
				array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => Business::open_days(),
					'opens'     => Business::opens(),
					'closes'    => Business::closes(),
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
