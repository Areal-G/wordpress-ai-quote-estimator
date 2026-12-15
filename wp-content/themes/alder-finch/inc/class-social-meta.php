<?php
/**
 * What a shared link shows (Open Graph and X cards), the browser tab icon, and when the theme leaves its head tags
 * to an SEO plugin.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * The theme prints its own description, structured data and share tags, so a fresh install is complete without
 * an SEO plugin. When Yoast SEO, Rank Math or SEOPress is active, that plugin prints the same tags, so the theme
 * prints none of them and the page never carries two descriptions or two graphs.
 */
final class Social_Meta {

	/**
	 * Filter that decides whether the theme prints its head tags. Receives true unless an SEO plugin is active.
	 */
	public const FILTER = 'alder_finch_print_seo_tags';

	/**
	 * Constants the SEO plugins the theme steps aside for define when they load.
	 */
	public const SEO_PLUGIN_CONSTANTS = array( 'WPSEO_VERSION', 'RANK_MATH_VERSION', 'SEOPRESS_VERSION' );

	/**
	 * The image used when a page is shared, in assets/images, with its size.
	 */
	public const IMAGE = array(
		'file'   => 'share-1200.jpg',
		'width'  => 1200,
		'height' => 630,
	);

	/**
	 * Hooks the tags into the page head.
	 */
	public static function register(): void {
		add_action( 'wp_head', array( self::class, 'print_tags' ), 3 );
		add_action( 'wp_head', array( self::class, 'print_icon' ), 4 );
	}

	/**
	 * Whether the theme prints its description, structured data and share tags.
	 */
	public static function theme_prints_tags(): bool {
		$plugin_active = false;
		foreach ( self::SEO_PLUGIN_CONSTANTS as $constant ) {
			$plugin_active = $plugin_active || defined( $constant );
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant holds alder_finch_print_seo_tags.
		return (bool) apply_filters( self::FILTER, ! $plugin_active );
	}

	/**
	 * Prints the Open Graph and X card tags.
	 */
	public static function print_tags(): void {
		if ( ! self::theme_prints_tags() ) {
			return;
		}

		foreach ( self::tags() as $tag ) {
			printf( '<meta %s="%s" content="%s" />' . "\n", esc_attr( $tag[0] ), esc_attr( $tag[1] ), esc_attr( $tag[2] ) );
		}
	}

	/**
	 * Prints the theme's mark as the tab icon until the owner sets a Site Icon in the Customizer.
	 */
	public static function print_icon(): void {
		if ( has_site_icon() ) {
			return;
		}

		$url = get_theme_file_uri( 'assets/images/logo.png' );
		printf( '<link rel="icon" href="%s" sizes="512x512" type="image/png" />' . "\n", esc_url( $url ) );
		printf( '<link rel="apple-touch-icon" href="%s" />' . "\n", esc_url( $url ) );
	}

	/**
	 * The tags for the page being viewed, as attribute name, key and value.
	 *
	 * @return list<array{string, string, string}>
	 */
	public static function tags(): array {
		$title       = wp_get_document_title();
		$description = Meta_Description::current();
		$image       = get_theme_file_uri( 'assets/images/' . self::IMAGE['file'] );

		$tags = array(
			array( 'property', 'og:type', 'website' ),
			array( 'property', 'og:site_name', Business::name() ),
			array( 'property', 'og:locale', str_replace( '-', '_', get_bloginfo( 'language' ) ) ),
			array( 'property', 'og:title', $title ),
		);
		if ( '' !== $description ) {
			$tags[] = array( 'property', 'og:description', $description );
		}

		$url = self::url();
		if ( '' !== $url ) {
			$tags[] = array( 'property', 'og:url', $url );
		}

		return array_merge(
			$tags,
			array(
				array( 'property', 'og:image', $image ),
				array( 'property', 'og:image:width', (string) self::IMAGE['width'] ),
				array( 'property', 'og:image:height', (string) self::IMAGE['height'] ),
				array( 'property', 'og:image:alt', __( 'Kitchen island in a remodeled kitchen and dining room', 'alder-finch' ) ),
				array( 'name', 'twitter:card', 'summary_large_image' ),
			)
		);
	}

	/**
	 * The address the page is shared under: its canonical URL, or the home page.
	 */
	private static function url(): string {
		if ( is_front_page() ) {
			return home_url( '/' );
		}

		if ( is_singular() ) {
			$canonical = wp_get_canonical_url();

			return false === $canonical ? '' : $canonical;
		}

		return '';
	}
}
