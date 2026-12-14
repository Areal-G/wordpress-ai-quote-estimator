<?php
/**
 * Cleans the tiers stored by the price-tiers block.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * The one rule for which tiers are shown and published: a tier needs a name and a range where the low end
 * is above zero and the high end is not below it. The block and the Service structured data both use it,
 * so a page never shows a price that its structured data leaves out, or the other way round.
 *
 * @phpstan-type CleanTier array{name: string, low: int, high: int, summary: string, features: list<string>, duration: string, featured: bool}
 */
final class Tiers {

	/**
	 * The usable tiers, trimmed and typed, in their original order.
	 *
	 * @param array<int|string, mixed> $tiers Tiers as the block stores them.
	 * @return list<CleanTier>
	 */
	public static function valid( array $tiers ): array {
		$valid = array();
		foreach ( $tiers as $tier ) {
			if ( ! is_array( $tier ) ) {
				continue;
			}

			$name = is_string( $tier['name'] ?? null ) ? trim( $tier['name'] ) : '';
			$low  = $tier['low'] ?? null;
			$high = $tier['high'] ?? null;
			if ( '' === $name || ! is_int( $low ) || ! is_int( $high ) || $low <= 0 || $high < $low ) {
				continue;
			}

			$features = is_array( $tier['features'] ?? null ) ? $tier['features'] : array();

			$valid[] = array(
				'name'     => $name,
				'low'      => $low,
				'high'     => $high,
				'summary'  => is_string( $tier['summary'] ?? null ) ? trim( $tier['summary'] ) : '',
				'features' => array_values(
					array_filter(
						array_map( static fn( $feature ): string => is_string( $feature ) ? trim( $feature ) : '', $features ),
						static fn( string $feature ): bool => '' !== $feature
					)
				),
				'duration' => is_string( $tier['duration'] ?? null ) ? trim( $tier['duration'] ) : '',
				'featured' => true === ( $tier['featured'] ?? false ),
			);
		}

		return $valid;
	}
}
