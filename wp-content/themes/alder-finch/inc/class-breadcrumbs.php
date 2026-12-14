<?php
/**
 * The breadcrumb trail for the current request.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the trail shown by the breadcrumbs block and printed as BreadcrumbList data.
 */
final class Breadcrumbs {

	/**
	 * From the home page to the current page. Only the home page itself when there is nothing above it.
	 *
	 * @return list<array{name: string, url: string}>
	 */
	public static function trail(): array {
		$trail = array(
			array(
				'name' => __( 'Home', 'alder-finch' ),
				'url'  => home_url( '/' ),
			),
		);

		if ( is_front_page() ) {
			return $trail;
		}

		if ( is_404() ) {
			$trail[] = array(
				'name' => __( 'Page not found', 'alder-finch' ),
				'url'  => '',
			);

			return $trail;
		}

		if ( is_search() ) {
			$trail[] = array(
				'name' => __( 'Search results', 'alder-finch' ),
				'url'  => get_search_link(),
			);

			return $trail;
		}

		if ( is_home() || is_singular( 'post' ) ) {
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( $posts_page > 0 ) {
				$trail[] = self::post_crumb( $posts_page );
			}
		}

		if ( is_singular() ) {
			$post_id = (int) get_queried_object_id();
			foreach ( array_reverse( get_post_ancestors( $post_id ) ) as $ancestor ) {
				$trail[] = self::post_crumb( (int) $ancestor );
			}
			$trail[] = self::post_crumb( $post_id );

			return $trail;
		}

		if ( is_archive() ) {
			$trail[] = array(
				'name' => wp_strip_all_tags( get_the_archive_title() ),
				'url'  => '',
			);
		}

		return $trail;
	}

	/**
	 * One crumb for a post or page.
	 *
	 * @param int $post_id Post ID.
	 * @return array{name: string, url: string}
	 */
	private static function post_crumb( int $post_id ): array {
		$url = get_permalink( $post_id );

		return array(
			'name' => wp_strip_all_tags( get_the_title( $post_id ) ),
			'url'  => false === $url ? '' : $url,
		);
	}
}
