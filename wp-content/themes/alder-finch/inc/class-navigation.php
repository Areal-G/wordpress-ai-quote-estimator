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
 *
 * The header is one server-rendered block because the Services mega menu (photos, live prices from the price
 * book, the estimate card) is more than core/navigation can draw. So the owner can still change the menu in the
 * Site Editor, the page links come from a Navigation menu named "Main menu" when the site has one (Appearance ›
 * Editor › Navigation), and from the list below when it does not. Both lists also pass through filters, so a
 * site can change them in code without editing the theme.
 *
 * @phpstan-type Link array{title: string, path: string}
 * @phpstan-type Column array{title: string, links: list<Link>}
 */
final class Navigation {

	/**
	 * Title of the Navigation menu the header reads its page links from.
	 */
	public const MENU_TITLE = 'Main menu';

	/**
	 * Filter for the page links after Services in the header menus.
	 */
	public const PAGES_FILTER = 'alder_finch_menu_pages';

	/**
	 * Filter for the footer's link columns.
	 */
	public const FOOTER_FILTER = 'alder_finch_footer_columns';

	/**
	 * The pages after Services in the main menu.
	 *
	 * @return list<Link>
	 */
	public static function pages(): array {
		$pages = self::menu_links() ?? self::default_pages();

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant holds an alder_finch_ hook name.
		return self::clean_links( apply_filters( self::PAGES_FILTER, $pages ) );
	}

	/**
	 * The footer's columns of links.
	 *
	 * @return list<Column>
	 */
	public static function footer_columns(): array {
		$services = Services::all();
		$columns  = array(
			array(
				'title' => __( 'Services', 'alder-finch' ),
				'links' => array(
					self::link( __( 'Kitchens', 'alder-finch' ), $services[0]['path'] ),
					self::link( __( 'Bathrooms', 'alder-finch' ), $services[1]['path'] ),
					self::link( __( 'Whole-home', 'alder-finch' ), $services[2]['path'] ),
				),
			),
			array(
				'title' => __( 'Company', 'alder-finch' ),
				'links' => array(
					self::link( __( 'Our work', 'alder-finch' ), '/our-work/' ),
					self::link( __( 'About', 'alder-finch' ), '/about/' ),
					self::link( __( 'Free site visit', 'alder-finch' ), Business::visit_path() ),
				),
			),
			array(
				'title' => __( 'Help', 'alder-finch' ),
				'links' => array(
					self::link( __( 'Prices', 'alder-finch' ), '/prices/' ),
					self::link( __( 'Warranty', 'alder-finch' ), '/prices/#warranty' ),
					self::link( __( 'Privacy', 'alder-finch' ), self::privacy_path() ),
				),
			),
		);

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant holds an alder_finch_ hook name.
		$filtered = apply_filters( self::FOOTER_FILTER, $columns );
		if ( ! is_array( $filtered ) ) {
			return $columns;
		}

		$clean = array();
		foreach ( $filtered as $column ) {
			if ( is_array( $column ) && is_string( $column['title'] ?? null ) && is_array( $column['links'] ?? null ) ) {
				$clean[] = array(
					'title' => $column['title'],
					'links' => self::clean_links( $column['links'] ),
				);
			}
		}

		return $clean;
	}

	/**
	 * Path of the privacy policy page, wherever the site keeps it.
	 */
	public static function privacy_path(): string {
		$url  = get_privacy_policy_url();
		$path = '' === $url ? '' : (string) wp_parse_url( $url, PHP_URL_PATH );

		return '' === $path ? '/privacy-policy/' : $path;
	}

	/**
	 * The links of the "Main menu" Navigation menu, or null when the site has none.
	 *
	 * @return list<Link>|null
	 */
	private static function menu_links(): ?array {
		$menus = get_posts(
			array(
				'post_type'      => 'wp_navigation',
				'post_status'    => 'publish',
				'title'          => self::MENU_TITLE,
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);
		if ( array() === $menus ) {
			return null;
		}

		$links = array();
		foreach ( parse_blocks( $menus[0]->post_content ) as $block ) {
			if ( ! in_array( $block['blockName'] ?? '', array( 'core/navigation-link', 'core/home-link' ), true ) ) {
				continue;
			}
			$label = wp_strip_all_tags( (string) ( $block['attrs']['label'] ?? '' ) );
			$url   = (string) ( $block['attrs']['url'] ?? '' );
			if ( '' !== $label && '' !== $url ) {
				$links[] = self::link( $label, (string) wp_parse_url( $url, PHP_URL_PATH ) );
			}
		}

		return array() === $links ? null : $links;
	}

	/**
	 * The theme's own page links.
	 *
	 * @return list<Link>
	 */
	private static function default_pages(): array {
		return array(
			self::link( __( 'Our work', 'alder-finch' ), '/our-work/' ),
			self::link( __( 'Prices', 'alder-finch' ), '/prices/' ),
			self::link( __( 'About', 'alder-finch' ), '/about/' ),
		);
	}

	/**
	 * One link.
	 *
	 * @param string $title Link text.
	 * @param string $path  Site path, for example "/about/".
	 * @return Link
	 */
	private static function link( string $title, string $path ): array {
		return array(
			'title' => $title,
			'path'  => $path,
		);
	}

	/**
	 * Links with a title and a path, dropping anything a filter returned that is not one.
	 *
	 * @param mixed $links Links to check.
	 * @return list<Link>
	 */
	private static function clean_links( mixed $links ): array {
		if ( ! is_array( $links ) ) {
			return array();
		}

		$clean = array();
		foreach ( $links as $link ) {
			if ( is_array( $link ) && is_string( $link['title'] ?? null ) && is_string( $link['path'] ?? null ) && '' !== $link['title'] ) {
				$clean[] = self::link( $link['title'], $link['path'] );
			}
		}

		return $clean;
	}

	/**
	 * Whether a site path is the page being viewed.
	 *
	 * @param string $path Site path, for example "/our-work/".
	 */
	public static function is_current( string $path ): bool {
		$current = self::current_path();

		return null !== $current && self::normalize( (string) wp_parse_url( home_url( $path ), PHP_URL_PATH ) ) === $current;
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

		return false === $url ? null : self::normalize( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	}

	/**
	 * A path with one trailing slash, so "/about" and "/about/" match.
	 *
	 * @param string $path URL path.
	 */
	private static function normalize( string $path ): string {
		return trailingslashit( '/' . ltrim( $path, '/' ) );
	}
}
