<?php
/**
 * The three services, their copy and their price tiers.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

use AlderFinch\Estimates\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * One list read by the header menus, the home page, the service pages and the prices page.
 *
 * The words (names, summaries, what each tier includes) live here. The prices come from the estimate plugin's
 * price book when the plugin is active, so the owner changes a price once, in Estimates › Price book, and the
 * pages, the menus, the result's range bar and the structured data all follow. The prices below are the
 * fallback for a site without the plugin; they match the price book that ships with it.
 *
 * @phpstan-type Tier array{name: string, low: int, high: int, summary: string, features: list<string>, duration: string, featured: bool}
 * @phpstan-type Service array{
 *     key: string,
 *     project_type: string,
 *     title: string,
 *     path: string,
 *     image: string,
 *     image_alt: string,
 *     summary: string,
 *     menu_text: string,
 *     typical_label: string,
 *     open_ended: bool,
 *     typical_time: string,
 *     time: string,
 *     tiers: non-empty-list<Tier>
 * }
 */
final class Services {

	/**
	 * Filter for the tier prices of one service: receives the list of {low, high} pairs, by tier position, and
	 * the service key.
	 */
	public const PRICES_FILTER = 'alder_finch_tier_prices';

	/**
	 * Every service, in menu order, with prices from the price book.
	 *
	 * @return non-empty-list<Service>
	 */
	public static function all(): array {
		return array(
			self::with_prices( self::kitchen() ),
			self::with_prices( self::bathroom() ),
			self::with_prices( self::whole_home() ),
		);
	}

	/**
	 * One service by key: kitchen, bathroom or whole-home.
	 *
	 * @param string $key Service key.
	 * @return Service|null
	 */
	public static function find( string $key ): ?array {
		foreach ( self::all() as $service ) {
			if ( $service['key'] === $key ) {
				return $service;
			}
		}

		return null;
	}

	/**
	 * The whole span of a service's tiers, from the cheapest low to the dearest high.
	 *
	 * @param array $service A service from all().
	 * @phpstan-param Service $service
	 * @return array{low: int, high: int}
	 */
	public static function span( array $service ): array {
		$lows  = array_column( $service['tiers'], 'low' );
		$highs = array_column( $service['tiers'], 'high' );

		return array(
			'low'  => (int) min( $lows ),
			'high' => (int) max( $highs ),
		);
	}

	/**
	 * The tier most people ask for: the featured one, or the first.
	 *
	 * @param array $service A service from all().
	 * @phpstan-param Service $service
	 * @return Tier
	 */
	public static function typical_tier( array $service ): array {
		foreach ( $service['tiers'] as $tier ) {
			if ( $tier['featured'] ) {
				return $tier;
			}
		}

		return $service['tiers'][0];
	}

	/**
	 * Range for menus: "$18k–$110k", or "From $90k" for open-ended work.
	 *
	 * @param array $service A service from all().
	 * @phpstan-param Service $service
	 */
	public static function menu_price( array $service ): string {
		$span = self::span( $service );
		if ( $service['open_ended'] ) {
			/* translators: %s: lowest price, for example "$90k". */
			return sprintf( __( 'From %s', 'alder-finch' ), Money::short( $span['low'] ) );
		}

		return Money::short_range( $span['low'], $span['high'] );
	}

	/**
	 * Typical range for cards and the service hero: the featured tier's range ("$38k–$65k", the same figures as
	 * its "Most asked for" card), or the lowest price ("$90k") for open-ended work.
	 *
	 * @param array $service A service from all().
	 * @phpstan-param Service $service
	 */
	public static function typical_price( array $service ): string {
		if ( $service['open_ended'] ) {
			return Money::short( self::span( $service )['low'] );
		}

		$tier = self::typical_tier( $service );

		return Money::short_range( $tier['low'], $tier['high'] );
	}

	/**
	 * Every tier's low and high across all services, for the business's price range.
	 *
	 * @return array{low: int, high: int}
	 */
	public static function overall_span(): array {
		$spans = array_map( array( self::class, 'span' ), self::all() );

		return array(
			'low'  => (int) min( array_column( $spans, 'low' ) ),
			'high' => (int) max( array_column( $spans, 'high' ) ),
		);
	}

	/**
	 * Tiers in the shape the price-tiers block shows.
	 *
	 * @param string $key Service key.
	 * @return list<Tier>
	 */
	public static function tiers( string $key ): array {
		$service = self::find( $key );

		return null === $service ? array() : $service['tiers'];
	}

	/**
	 * The service whose price-book project type is the one given, if any.
	 *
	 * @param string $project_type Price-book project type, for example "several".
	 * @return Service|null
	 */
	public static function for_project_type( string $project_type ): ?array {
		foreach ( self::all() as $service ) {
			if ( $service['project_type'] === $project_type ) {
				return $service;
			}
		}

		return null;
	}

	/**
	 * A service with each tier's low and high replaced by the price book's, matched by position. Tiers the price
	 * book has no valid price for keep the theme's own.
	 *
	 * @param array $service A service as defined below.
	 * @phpstan-param Service $service
	 * @return Service
	 */
	private static function with_prices( array $service ): array {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant holds alder_finch_tier_prices.
		$prices = apply_filters( self::PRICES_FILTER, self::price_book_prices( $service['project_type'] ), $service['key'] );
		if ( ! is_array( $prices ) ) {
			return $service;
		}

		foreach ( $service['tiers'] as $index => $tier ) {
			$price = $prices[ $index ] ?? null;
			$low   = is_array( $price ) ? ( $price['low'] ?? null ) : null;
			$high  = is_array( $price ) ? ( $price['high'] ?? null ) : null;
			if ( is_int( $low ) && is_int( $high ) && $low > 0 && $high >= $low ) {
				$service['tiers'][ $index ] = array_merge(
					$tier,
					array(
						'low'  => $low,
						'high' => $high,
					)
				);
			}
		}

		return $service;
	}

	/**
	 * Tier prices from the estimate plugin's price book, by position, or none when the plugin is not active.
	 *
	 * @param string $project_type Price-book project type.
	 * @return list<array{low: int, high: int}>
	 */
	private static function price_book_prices( string $project_type ): array {
		static $cache = array();

		if ( ! class_exists( Plugin::class ) ) {
			return array();
		}

		if ( ! isset( $cache[ $project_type ] ) ) {
			$tiers = Plugin::instance()->price_book()->tiers( $project_type );

			$cache[ $project_type ] = array_values(
				array_map(
					static fn( array $tier ): array => array(
						'low'  => (int) $tier['low'],
						'high' => (int) $tier['high'],
					),
					$tiers
				)
			);
		}

		return $cache[ $project_type ];
	}

	/**
	 * Kitchen remodels.
	 *
	 * @return Service
	 */
	private static function kitchen(): array {
		return array(
			'key'           => 'kitchen',
			'project_type'  => 'kitchen',
			'title'         => __( 'Kitchen remodels', 'alder-finch' ),
			'path'          => '/kitchen-remodels/',
			'image'         => 'cabinet',
			'image_alt'     => __( 'White shaker cabinets, a steel range and a quartz island', 'alder-finch' ),
			'summary'       => __( 'Layout changes, cabinets, counters, lighting and flooring, with one crew from demolition to final walk-through.', 'alder-finch' ),
			'menu_text'     => __( 'Layouts, cabinets, counters, lighting.', 'alder-finch' ),
			'typical_label' => __( 'Most kitchens', 'alder-finch' ),
			'open_ended'    => false,
			'typical_time'  => __( '6–8 weeks', 'alder-finch' ),
			'time'          => __( '3–12 weeks', 'alder-finch' ),
			'tiers'         => array(
				self::tier(
					__( 'Refresh', 'alder-finch' ),
					18000,
					30000,
					__( 'Same layout and boxes. New look everywhere you touch.', 'alder-finch' ),
					array(
						__( 'New doors, drawer fronts and hardware', 'alder-finch' ),
						__( 'Quartz or laminate counters', 'alder-finch' ),
						__( 'Backsplash tile and new sink', 'alder-finch' ),
						__( 'LED under-cabinet lights', 'alder-finch' ),
					),
					__( '3–4 weeks on site', 'alder-finch' )
				),
				self::tier(
					__( 'Remodel', 'alder-finch' ),
					38000,
					65000,
					__( 'New cabinets and counters, small layout changes.', 'alder-finch' ),
					array(
						__( 'Semi-custom cabinets, soft-close', 'alder-finch' ),
						__( 'Quartz counters and full-height splash', 'alder-finch' ),
						__( 'Sink or appliances moved up to 6 ft', 'alder-finch' ),
						__( 'New lighting plan and flooring', 'alder-finch' ),
					),
					__( '6–8 weeks on site', 'alder-finch' ),
					true
				),
				self::tier(
					__( 'Full rebuild', 'alder-finch' ),
					65000,
					110000,
					__( 'Walls opened, plumbing and power where you want them.', 'alder-finch' ),
					array(
						__( 'Wall removal with engineered beam', 'alder-finch' ),
						__( 'Custom cabinetry and island', 'alder-finch' ),
						__( 'New circuits, venting and gas line', 'alder-finch' ),
						__( 'Permits and inspections handled', 'alder-finch' ),
					),
					__( '8–12 weeks on site', 'alder-finch' )
				),
			),
		);
	}

	/**
	 * Bathroom remodels.
	 *
	 * @return Service
	 */
	private static function bathroom(): array {
		return array(
			'key'           => 'bathroom',
			'project_type'  => 'bathroom',
			'title'         => __( 'Bathroom remodels', 'alder-finch' ),
			'path'          => '/bathroom-remodels/',
			'image'         => 'bath',
			'image_alt'     => __( 'Bathroom with a freestanding tub, a glass shower and a long vanity', 'alder-finch' ),
			'summary'       => __( 'Walk-in showers, tub-to-shower swaps, heated floors and full waterproofing behind every tile.', 'alder-finch' ),
			'menu_text'     => __( 'Walk-in showers, heated floors, tile.', 'alder-finch' ),
			'typical_label' => __( 'Most bathrooms', 'alder-finch' ),
			'open_ended'    => false,
			'typical_time'  => __( '3–5 weeks', 'alder-finch' ),
			'time'          => __( '3–6 weeks', 'alder-finch' ),
			'tiers'         => array(
				self::tier(
					__( 'Refresh', 'alder-finch' ),
					16000,
					22000,
					__( 'Same layout. New surfaces and fixtures.', 'alder-finch' ),
					array(
						__( 'New vanity, toilet and faucets', 'alder-finch' ),
						__( 'Tub-to-shower swap or new surround', 'alder-finch' ),
						__( 'Floor and wall tile', 'alder-finch' ),
						__( 'Quiet fan and new lighting', 'alder-finch' ),
					),
					__( '3 weeks on site', 'alder-finch' )
				),
				self::tier(
					__( 'Remodel', 'alder-finch' ),
					22000,
					32000,
					__( 'A walk-in shower and a layout that suits the way you use the room.', 'alder-finch' ),
					array(
						__( 'Curbless walk-in shower', 'alder-finch' ),
						__( 'Waterproofing behind every tile', 'alder-finch' ),
						__( 'Heated floor', 'alder-finch' ),
						__( 'Niche, bench and glass screen', 'alder-finch' ),
					),
					__( '3–5 weeks on site', 'alder-finch' ),
					true
				),
				self::tier(
					__( 'Full rebuild', 'alder-finch' ),
					32000,
					42000,
					__( 'Back to the studs, plumbing moved, everything new.', 'alder-finch' ),
					array(
						__( 'Drains and supply lines moved', 'alder-finch' ),
						__( 'Freestanding tub or double vanity', 'alder-finch' ),
						__( 'Custom tile work', 'alder-finch' ),
						__( 'Permits and inspections handled', 'alder-finch' ),
					),
					__( '5–6 weeks on site', 'alder-finch' )
				),
			),
		);
	}

	/**
	 * Whole-home renovations.
	 *
	 * @return Service
	 */
	private static function whole_home(): array {
		return array(
			'key'           => 'whole-home',
			'project_type'  => 'several',
			'title'         => __( 'Whole-home renovations', 'alder-finch' ),
			'path'          => '/whole-home-renovations/',
			'image'         => 'living',
			'image_alt'     => __( 'Open living room with a timber ceiling and a large sofa', 'alder-finch' ),
			'summary'       => __( 'Opening up walls, basements made livable, and several rooms planned as one project.', 'alder-finch' ),
			'menu_text'     => __( 'Walls opened, basements, several rooms.', 'alder-finch' ),
			'typical_label' => __( 'Usually from', 'alder-finch' ),
			'open_ended'    => true,
			'typical_time'  => __( '3–6 months', 'alder-finch' ),
			'time'          => __( '3–6 months', 'alder-finch' ),
			'tiers'         => array(
				self::tier(
					__( 'Two rooms', 'alder-finch' ),
					90000,
					140000,
					__( 'A kitchen and a bathroom, or a kitchen opened into the living room, run as one job.', 'alder-finch' ),
					array(
						__( 'One design and one schedule', 'alder-finch' ),
						__( 'Wall removal with engineered beam', 'alder-finch' ),
						__( 'Flooring run through both rooms', 'alder-finch' ),
						__( 'Shared permits and inspections', 'alder-finch' ),
					),
					__( 'About 3 months on site', 'alder-finch' )
				),
				self::tier(
					__( 'Whole floor', 'alder-finch' ),
					140000,
					200000,
					__( 'A whole floor reworked: layout, kitchen, bathroom and finishes.', 'alder-finch' ),
					array(
						__( 'Layout redrawn by our designer', 'alder-finch' ),
						__( 'Electrical panel upgrade', 'alder-finch' ),
						__( 'Kitchen and bathroom included', 'alder-finch' ),
						__( 'New flooring, trim and paint', 'alder-finch' ),
					),
					__( '3–4 months on site', 'alder-finch' ),
					true
				),
				self::tier(
					__( 'Whole home', 'alder-finch' ),
					200000,
					260000,
					__( 'Every room, from a finished basement up.', 'alder-finch' ),
					array(
						__( 'Basement made livable', 'alder-finch' ),
						__( 'Insulation, windows and doors', 'alder-finch' ),
						__( 'Wiring and plumbing brought to code', 'alder-finch' ),
						__( 'Staged so you can plan around it', 'alder-finch' ),
					),
					__( '4–6 months on site', 'alder-finch' )
				),
			),
		);
	}

	/**
	 * One price tier.
	 *
	 * @param string   $name     Tier name.
	 * @param int      $low      Low end in whole dollars.
	 * @param int      $high     High end in whole dollars.
	 * @param string   $summary  One sentence on what the tier means.
	 * @param string[] $features What is included.
	 * @param string   $duration Time on site.
	 * @param bool     $featured Whether this is the tier most people ask for.
	 * @phpstan-param list<string> $features
	 * @return Tier
	 */
	private static function tier( string $name, int $low, int $high, string $summary, array $features, string $duration, bool $featured = false ): array {
		return array(
			'name'     => $name,
			'low'      => $low,
			'high'     => $high,
			'summary'  => $summary,
			'features' => $features,
			'duration' => $duration,
			'featured' => $featured,
		);
	}
}
