<?php
/**
 * The three services, their copy and their price tiers.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * One list read by the header menus, the home page, the service pages and the prices page,
 * so a price changes in one place. Tier prices match the estimate plugin's price book.
 *
 * @phpstan-type Tier array{name: string, low: int, high: int, summary: string, features: list<string>, duration: string, featured: bool}
 * @phpstan-type Service array{
 *     key: string,
 *     title: string,
 *     path: string,
 *     image: string,
 *     image_alt: string,
 *     summary: string,
 *     menu_text: string,
 *     typical_label: string,
 *     typical_low: int,
 *     typical_high: int|null,
 *     typical_time: string,
 *     time: string,
 *     tiers: non-empty-list<Tier>
 * }
 */
final class Services {

	/**
	 * Every service, in menu order.
	 *
	 * @return non-empty-list<Service>
	 */
	public static function all(): array {
		return array(
			self::kitchen(),
			self::bathroom(),
			self::whole_home(),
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
	 * Range for menus: "$18k–$110k", or "from $90k" for open-ended work.
	 *
	 * @param array $service A service from all().
	 * @phpstan-param Service $service
	 */
	public static function menu_price( array $service ): string {
		$span = self::span( $service );
		if ( null === $service['typical_high'] ) {
			/* translators: %s: lowest price, for example "$90k". */
			return sprintf( __( 'From %s', 'alder-finch' ), Money::short( $span['low'] ) );
		}

		return Money::short_range( $span['low'], $span['high'] );
	}

	/**
	 * Typical range for cards: "$38k–$85k", or "$90k" for open-ended work.
	 *
	 * @param array $service A service from all().
	 * @phpstan-param Service $service
	 */
	public static function typical_price( array $service ): string {
		if ( null === $service['typical_high'] ) {
			return Money::short( $service['typical_low'] );
		}

		return Money::short_range( $service['typical_low'], $service['typical_high'] );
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
	 * Tiers in the shape the price-tiers block stores.
	 *
	 * @param string $key Service key.
	 * @return list<Tier>
	 */
	public static function tiers( string $key ): array {
		$service = self::find( $key );

		return null === $service ? array() : $service['tiers'];
	}

	/**
	 * Kitchen remodels.
	 *
	 * @return Service
	 */
	private static function kitchen(): array {
		return array(
			'key'           => 'kitchen',
			'title'         => __( 'Kitchen remodels', 'alder-finch' ),
			'path'          => '/kitchen-remodels/',
			'image'         => 'cabinet',
			'image_alt'     => __( 'White shaker cabinets, a steel range and a quartz island', 'alder-finch' ),
			'summary'       => __( 'Layout changes, cabinets, counters, lighting and flooring, with one crew from strip-out to handover.', 'alder-finch' ),
			'menu_text'     => __( 'Layouts, cabinets, counters, lighting.', 'alder-finch' ),
			'typical_label' => __( 'Most kitchens', 'alder-finch' ),
			'typical_low'   => 38000,
			'typical_high'  => 85000,
			'typical_time'  => __( '6–10 weeks', 'alder-finch' ),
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
			'title'         => __( 'Bathroom remodels', 'alder-finch' ),
			'path'          => '/bathroom-remodels/',
			'image'         => 'bath',
			'image_alt'     => __( 'Bathroom with a freestanding tub, a glass shower and a long vanity', 'alder-finch' ),
			'summary'       => __( 'Walk-in showers, tub-to-shower swaps, heated floors and full waterproofing behind every tile.', 'alder-finch' ),
			'menu_text'     => __( 'Walk-in showers, heated floors, tile.', 'alder-finch' ),
			'typical_label' => __( 'Most bathrooms', 'alder-finch' ),
			'typical_low'   => 16000,
			'typical_high'  => 42000,
			'typical_time'  => __( '3–6 weeks', 'alder-finch' ),
			'time'          => __( '3–6 weeks', 'alder-finch' ),
			'tiers'         => array(
				self::tier(
					__( 'Refresh', 'alder-finch' ),
					16000,
					22000,
					__( 'Same layout. New surfaces and fixtures.', 'alder-finch' ),
					array(
						__( 'New vanity, toilet and taps', 'alder-finch' ),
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
			'title'         => __( 'Whole-home renovations', 'alder-finch' ),
			'path'          => '/whole-home-renovations/',
			'image'         => 'living',
			'image_alt'     => __( 'Open living room with a timber ceiling and a large sofa', 'alder-finch' ),
			'summary'       => __( 'Opening up walls, basements made liveable, and several rooms planned as one project.', 'alder-finch' ),
			'menu_text'     => __( 'Walls opened, basements, several rooms.', 'alder-finch' ),
			'typical_label' => __( 'Usually from', 'alder-finch' ),
			'typical_low'   => 90000,
			'typical_high'  => null,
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
						__( 'Basement made liveable', 'alder-finch' ),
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
