<?php
/**
 * The site's main links and which one is the current page.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Links for the header menus and the footer.
 */
final class Navigation {

	/**
	 * The pages after Services in the main menu.
	 *
	 * @return list<array{title: string, path: string}>
	 */
	public static function pages(): array {
		return array(
			array(
				'title' => __( 'Our work', 'alder-finch' ),
				'path'  => '/our-work/',
			),
			array(
				'title' => __( 'Prices', 'alder-finch' ),
				'path'  => '/prices/',
			),
			array(
				'title' => __( 'About', 'alder-finch' ),
				'path'  => '/about/',
			),
		);
	}

	/**
	 * Whether a site path is the page being viewed.
	 *
	 * @param string $path Site path, for example "/our-work/".
	 */
	public static function is_current( string $path ): bool {
		$current = self::current_path();

		return null !== $current && self::normalise( (string) wp_parse_url( home_url( $path ), PHP_URL_PATH ) ) === $current;
	}

	/**
	 * Whether the page being viewed is one of the service pages.
	 */
	public static function is_service_page(): bool {
		foreach ( Services::all() as $service ) {
			if ( self::is_current( $service['path'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The aria-current attribute for a link, or an empty string.
	 *
	 * @param string $path Site path of the link.
	 */
	public static function current_attribute( string $path ): string {
		return self::is_current( $path ) ? ' aria-current="page"' : '';
	}

	/**
	 * Path of the singular page being viewed, or null for archives, search and errors.
	 */
	private static function current_path(): ?string {
		if ( ! is_singular() ) {
			return null;
		}

		$url = get_permalink( get_queried_object_id() );

		return false === $url ? null : self::normalise( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	}

	/**
	 * A path with one trailing slash, so "/about" and "/about/" match.
	 *
	 * @param string $path URL path.
	 */
	private static function normalise( string $path ): string {
		return trailingslashit( '/' . ltrim( $path, '/' ) );
	}
}
