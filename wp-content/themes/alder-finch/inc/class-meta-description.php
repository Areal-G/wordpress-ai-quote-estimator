<?php
/**
 * The meta description search results show under the title.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the page's own lead paragraph, so the description never drifts from what the page says.
 * A hand-written excerpt wins when the page has one.
 */
final class Meta_Description {

	/**
	 * Class name of the lead paragraph under each page's H1.
	 */
	public const LEAD_CLASS = 'af-lead';

	/**
	 * The home page's hero, which holds its lead.
	 */
	public const HOME_PATTERN = 'alder-finch/home-hero';

	/**
	 * Words kept, which keeps the text inside the length results show.
	 */
	public const MAX_WORDS = 30;

	/**
	 * Hooks the tag into the page head.
	 */
	public static function register(): void {
		add_action( 'wp_head', array( self::class, 'print_tag' ), 2 );
	}

	/**
	 * Prints the tag when the page has a description.
	 */
	public static function print_tag(): void {
		if ( ! Social_Meta::theme_prints_tags() ) {
			return;
		}

		$description = self::current();
		if ( '' !== $description ) {
			printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $description ) );
		}
	}

	/**
	 * The description for the page being viewed, or an empty string.
	 */
	public static function current(): string {
		if ( is_front_page() ) {
			return self::from_blocks( Content_Blocks::parse( Markup::block( 'core/pattern', array( 'slug' => self::HOME_PATTERN ) ) ) );
		}

		$post = is_singular() ? get_post() : null;
		if ( null === $post ) {
			return '';
		}

		if ( has_excerpt( $post ) ) {
			return self::trim( $post->post_excerpt );
		}

		$blocks = Content_Blocks::parse( $post->post_content );
		$lead   = self::from_blocks( $blocks );

		return '' !== $lead ? $lead : self::trim( self::first_paragraph( $blocks ) );
	}

	/**
	 * The lead paragraph's text, trimmed, or an empty string.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 */
	public static function from_blocks( array $blocks ): string {
		foreach ( $blocks as $block ) {
			$classes = explode( ' ', (string) ( $block['attrs']['className'] ?? '' ) );
			if ( 'core/paragraph' === ( $block['blockName'] ?? null ) && in_array( self::LEAD_CLASS, $classes, true ) ) {
				return self::trim( (string) $block['innerHTML'] );
			}

			$inner = $block['innerBlocks'] ?? array();
			$found = is_array( $inner ) ? self::from_blocks( $inner ) : '';
			if ( '' !== $found ) {
				return $found;
			}
		}

		return '';
	}

	/**
	 * The first paragraph's HTML, for plain pages without a lead.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 */
	private static function first_paragraph( array $blocks ): string {
		foreach ( $blocks as $block ) {
			if ( 'core/paragraph' === ( $block['blockName'] ?? null ) && '' !== Text::plain( (string) $block['innerHTML'] ) ) {
				return (string) $block['innerHTML'];
			}

			$inner = $block['innerBlocks'] ?? array();
			$found = is_array( $inner ) ? self::first_paragraph( $inner ) : '';
			if ( '' !== $found ) {
				return $found;
			}
		}

		return '';
	}

	/**
	 * Plain text cut to the word limit.
	 *
	 * @param string $html Text that may hold markup.
	 */
	private static function trim( string $html ): string {
		return wp_trim_words( Text::plain( $html ), self::MAX_WORDS, '…' );
	}
}
