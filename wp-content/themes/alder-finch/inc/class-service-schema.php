<?php
/**
 * Service structured data for the service pages.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Turns each price-tiers block into a Service with one offer per tier.
 */
final class Service_Schema {

	/**
	 * Name of the block whose tiers become offers.
	 */
	public const TIERS_BLOCK = 'alder-finch/price-tiers';

	/**
	 * The service node, or null when there are no valid tiers.
	 *
	 * @param string                           $name        Service name.
	 * @param string                           $id          Node identifier, unique on the page.
	 * @param string                           $url         Page URL.
	 * @param string                           $business_id Identifier of the business node.
	 * @param array<int, array<string, mixed>> $tiers       Tiers as the block stores them.
	 * @param string                           $currency    ISO 4217 currency code.
	 * @return array<string, mixed>|null
	 */
	public static function build( string $name, string $id, string $url, string $business_id, array $tiers, string $currency = 'USD' ): ?array {
		$offers = array_map(
			static fn( array $tier ): array => self::offer( $tier, $currency ),
			Tiers::valid( $tiers )
		);

		if ( '' === trim( $name ) || array() === $offers ) {
			return null;
		}

		return array(
			'@type'       => 'Service',
			'@id'         => $id,
			'name'        => $name,
			'serviceType' => $name,
			'url'         => $url,
			'provider'    => array( '@id' => $business_id ),
			'areaServed'  => array_map(
				static fn( string $city ): string => $city . ', ' . Business::region(),
				Business::areas_served()
			),
			'offers'      => $offers,
		);
	}

	/**
	 * The @id of the Service described on a service page.
	 *
	 * @param string $page_url URL of the service's page.
	 */
	public static function id( string $page_url ): string {
		return $page_url . '#service';
	}

	/**
	 * The attributes of every price-tiers block in a tree of parsed blocks, in page order.
	 *
	 * @param array<array<string, mixed>> $blocks Parsed blocks.
	 * @return list<array<string, mixed>>
	 */
	public static function find_tier_blocks( array $blocks ): array {
		$found = array();
		foreach ( $blocks as $block ) {
			if ( self::TIERS_BLOCK === ( $block['blockName'] ?? null ) ) {
				$attributes = $block['attrs'] ?? array();
				$found[]    = is_array( $attributes ) ? $attributes : array();
				continue;
			}

			$inner = $block['innerBlocks'] ?? array();
			if ( is_array( $inner ) ) {
				array_push( $found, ...self::find_tier_blocks( $inner ) );
			}
		}

		return $found;
	}

	/**
	 * One offer for a valid tier.
	 *
	 * @param array{name: string, low: int, high: int, summary: string} $tier     A tier from Tiers::valid().
	 * @param string                                                    $currency ISO 4217 currency code.
	 * @return array<string, mixed>
	 */
	private static function offer( array $tier, string $currency ): array {
		$offer = array(
			'@type'              => 'Offer',
			'name'               => $tier['name'],
			'priceCurrency'      => $currency,
			'priceSpecification' => array(
				'@type'         => 'PriceSpecification',
				'minPrice'      => $tier['low'],
				'maxPrice'      => $tier['high'],
				'priceCurrency' => $currency,
			),
		);

		if ( '' !== $tier['summary'] ) {
			$offer['description'] = $tier['summary'];
		}

		return $offer;
	}
}
