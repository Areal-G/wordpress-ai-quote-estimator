<?php
/**
 * Finished projects shown in the galleries.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * One list of projects for Our work, the home page and the service pages, so a photo always carries the same
 * place, tier, time and price wherever it appears, and each price sits inside its tier's range.
 *
 * @phpstan-type Project array{image: string, alt: string, title: string, kind: string, tier: string, time: string, low: int, high: int}
 * @phpstan-type GalleryItem array{image: string, alt: string, title: string, meta: string}
 */
final class Projects {

	/**
	 * Every project, keyed by its photo, in the order Our work shows them.
	 *
	 * @return array<string, Project>
	 */
	public static function all(): array {
		return array(
			'rustic'  => self::project( 'rustic', __( 'Kitchen with a wooden island, open shelves and hanging pans', 'alder-finch' ), __( 'Farmhouse kitchen, Proctor District', 'alder-finch' ), __( 'Kitchen', 'alder-finch' ), __( 'Remodel', 'alder-finch' ), __( '7 weeks', 'alder-finch' ), 40000, 60000 ),
			'marble'  => self::project( 'marble', __( 'Bright kitchen with a marble island and woven stools', 'alder-finch' ), __( 'Open kitchen, Gig Harbor', 'alder-finch' ), __( 'Kitchen', 'alder-finch' ), __( 'Full rebuild', 'alder-finch' ), __( '9 weeks', 'alder-finch' ), 70000, 95000 ),
			'vanity'  => self::project( 'vanity', __( 'Bathroom with a floating wood vanity and stone tiles', 'alder-finch' ), __( 'Guest bath, North End', 'alder-finch' ), __( 'Bathroom', 'alder-finch' ), __( 'Remodel', 'alder-finch' ), __( '4 weeks', 'alder-finch' ), 22000, 30000 ),
			'cabinet' => self::project( 'cabinet', __( 'White shaker kitchen with a steel range and a quartz island', 'alder-finch' ), __( 'Shaker white, University Place', 'alder-finch' ), __( 'Kitchen', 'alder-finch' ), __( 'Remodel', 'alder-finch' ), __( '6 weeks', 'alder-finch' ), 38000, 52000 ),
			'bath'    => self::project( 'bath', __( 'Bathroom with a freestanding tub, a glass shower and a long white vanity', 'alder-finch' ), __( 'Main bath, Gig Harbor', 'alder-finch' ), __( 'Bathroom', 'alder-finch' ), __( 'Full rebuild', 'alder-finch' ), __( '6 weeks', 'alder-finch' ), 32000, 42000 ),
			'hero'    => self::project( 'hero', __( 'Open kitchen with a marble waterfall island and bar stools', 'alder-finch' ), __( 'Waterfall island, North Slope', 'alder-finch' ), __( 'Kitchen', 'alder-finch' ), __( 'Remodel', 'alder-finch' ), __( '7 weeks', 'alder-finch' ), 41000, 55000 ),
			'bath2'   => self::project( 'bath2', __( 'White bathroom with a glass shower and a freestanding tub', 'alder-finch' ), __( 'Family bath, Lakewood', 'alder-finch' ), __( 'Bathroom', 'alder-finch' ), __( 'Remodel', 'alder-finch' ), __( '5 weeks', 'alder-finch' ), 24000, 32000 ),
			'counter' => self::project( 'counter', __( 'Long kitchen island with a wood base, a quartz top and pendant lights', 'alder-finch' ), __( 'Kitchen and dining room, Fircrest', 'alder-finch' ), __( 'Whole home', 'alder-finch' ), __( 'Two rooms', 'alder-finch' ), __( '3 months', 'alder-finch' ), 95000, 120000 ),
			'living'  => self::project( 'living', __( 'Open living room with a timber ceiling and a large sofa', 'alder-finch' ), __( 'Main floor opened up, Puyallup', 'alder-finch' ), __( 'Whole home', 'alder-finch' ), __( 'Whole floor', 'alder-finch' ), __( '4 months', 'alder-finch' ), 150000, 190000 ),
		);
	}

	/**
	 * One project by its photo key.
	 *
	 * @param string $key Photo key.
	 * @return Project|null
	 */
	public static function find( string $key ): ?array {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * A project as a project-gallery item. "price" meta reads "Kitchen · 7 weeks · $40k–$60k", for pages that mix
	 * services; "tier" meta reads "Remodel · 7 weeks", for a service's own page, which shows the tier prices above.
	 *
	 * @param string $key  Photo key.
	 * @param string $meta "price" or "tier".
	 * @return GalleryItem|null
	 */
	public static function gallery_item( string $key, string $meta = 'price' ): ?array {
		$project = self::find( $key );
		if ( null === $project ) {
			return null;
		}

		$parts = 'tier' === $meta
			? array( $project['tier'], $project['time'] )
			: array( $project['kind'], $project['time'], Money::short_range( $project['low'], $project['high'] ) );

		return array(
			'image' => $project['image'],
			'alt'   => $project['alt'],
			'title' => $project['title'],
			'meta'  => implode( ' · ', $parts ),
		);
	}

	/**
	 * Gallery items for several projects, in the order given. Unknown keys are skipped.
	 *
	 * @param list<string> $keys Photo keys.
	 * @param string       $meta "price" or "tier".
	 * @return list<GalleryItem>
	 */
	public static function gallery_items( array $keys, string $meta = 'price' ): array {
		return array_values( array_filter( array_map( static fn( string $key ): ?array => self::gallery_item( $key, $meta ), $keys ) ) );
	}

	/**
	 * One project.
	 *
	 * @param string $image Photo key.
	 * @param string $alt   What the photo shows.
	 * @param string $title Name and place.
	 * @param string $kind  Kind of work: Kitchen, Bathroom or Whole home.
	 * @param string $tier  Price tier the job fell in.
	 * @param string $time  Time on site.
	 * @param int    $low   Low end of what similar jobs cost.
	 * @param int    $high  High end.
	 * @return Project
	 */
	private static function project( string $image, string $alt, string $title, string $kind, string $tier, string $time, int $low, int $high ): array {
		return array(
			'image' => $image,
			'alt'   => $alt,
			'title' => $title,
			'kind'  => $kind,
			'tier'  => $tier,
			'time'  => $time,
			'low'   => $low,
			'high'  => $high,
		);
	}
}
