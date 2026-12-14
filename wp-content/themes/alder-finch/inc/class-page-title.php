<?php
/**
 * Keeps one H1 per page.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Pages built from a pattern (service pages, About, Prices) open with their own H1 in a hero. The page template
 * also prints the title as an H1 for plain pages such as the privacy policy, so it is dropped when the content
 * already has one.
 */
final class Page_Title {

	/**
	 * Removes the template's H1 title when the post content brings its own.
	 *
	 * @param string               $block_content Rendered post title block.
	 * @param array<string, mixed> $block         Parsed block.
	 */
	public static function filter_post_title( string $block_content, array $block ): string {
		$level = $block['attrs']['level'] ?? 2;
		if ( 1 !== $level || ! is_singular() ) {
			return $block_content;
		}

		$post = get_post();
		if ( null === $post ) {
			return $block_content;
		}

		return self::has_h1( Content_Blocks::parse( $post->post_content ) ) ? '' : $block_content;
	}

	/**
	 * Whether any heading block in a tree is an H1.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 */
	public static function has_h1( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			if ( 'core/heading' === ( $block['blockName'] ?? null ) && 1 === ( $block['attrs']['level'] ?? 2 ) ) {
				return true;
			}

			$inner = $block['innerBlocks'] ?? array();
			if ( is_array( $inner ) && self::has_h1( $inner ) ) {
				return true;
			}
		}

		return false;
	}
}
