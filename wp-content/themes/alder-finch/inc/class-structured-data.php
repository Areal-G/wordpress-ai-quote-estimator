<?php
/**
 * Prints the site's structured data.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * One JSON-LD graph in the head: the business on every page, breadcrumbs on inner pages,
 * and a Service on pages with a price-tiers block. The FAQ block prints its own FAQPage.
 */
final class Structured_Data {

	/**
	 * Flags for JSON inside a script element: "<" and ">" are escaped so the data cannot close the element.
	 */
	public const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

	/**
	 * Hooks the output into the head.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'print_graph' ) );
	}

	/**
	 * Prints the graph for the current request.
	 */
	public function print_graph(): void {
		if ( ! Social_Meta::theme_prints_tags() ) {
			return;
		}

		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $this->graph(),
			),
			self::JSON_FLAGS
		);
		if ( false === $json ) {
			return;
		}

		printf( '<script type="application/ld+json">%s</script>' . "\n", $json ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG, safe inside a script element.
	}

	/**
	 * The nodes for the current request.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function graph(): array {
		$home  = home_url( '/' );
		$nodes = array(
			Business_Schema::build(
				$home,
				get_theme_file_uri( 'assets/images/logo.png' ),
				Images::url( 'hero' ),
				Services::overall_span()
			),
		);

		$breadcrumbs = Breadcrumb_Schema::build( Breadcrumbs::trail() );
		if ( null !== $breadcrumbs ) {
			$nodes[] = $breadcrumbs;
		}

		array_push( $nodes, ...$this->service_nodes( $home ) );

		return $nodes;
	}

	/**
	 * One Service node per price-tiers block on the page. A block names its service; on a page with a single
	 * block the page title is used when it does not.
	 *
	 * A block linked to a service that has its own page (the kitchen tiers on the prices page, say) describes
	 * that page's service: same @id and url everywhere, so search engines see one kitchen service, not one per
	 * page that lists its prices.
	 *
	 * @param string $home Site home URL.
	 * @return list<array<string, mixed>>
	 */
	private function service_nodes( string $home ): array {
		$post = get_queried_object();
		if ( ! is_page() || is_front_page() || ! $post instanceof WP_Post ) {
			return array();
		}

		$page_url = (string) get_permalink( $post );
		$blocks   = Service_Schema::find_tier_blocks( Content_Blocks::parse( $post->post_content ) );
		$nodes    = array();
		foreach ( $blocks as $index => $attributes ) {
			$name = is_string( $attributes['service'] ?? null ) ? $attributes['service'] : '';
			if ( '' === $name && 1 === count( $blocks ) ) {
				$name = wp_strip_all_tags( get_the_title( $post ) );
			}

			$service = Tiers::linked_service( $attributes );
			$url     = null === $service ? $page_url : home_url( $service['path'] );
			$id      = null === $service ? $page_url . '#service-' . ( $index + 1 ) : Service_Schema::id( $url );

			$node = Service_Schema::build( $name, $id, $url, Business_Schema::id( $home ), Tiers::for_block( $attributes ) );
			if ( null !== $node ) {
				$nodes[] = $node;
			}
		}

		return $nodes;
	}
}
