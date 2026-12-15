<?php
/**
 * Parsed blocks of a post with its patterns filled in.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

use WP_Block_Patterns_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Pages seeded from a pattern hold only a pattern reference, so anything that inspects their blocks (the H1
 * check, the Service structured data) needs the pattern's own blocks in its place.
 */
final class Content_Blocks {

	/**
	 * How many patterns deep to follow, so a pattern that includes itself cannot loop.
	 */
	private const MAX_DEPTH = 3;

	/**
	 * Parsed content of this request, keyed by a hash of the content. The H1 check, the meta description and
	 * the structured data all read the same page, so it is parsed once.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private static array $parsed = array();

	/**
	 * Parses content and replaces every registered pattern block with the pattern's blocks.
	 *
	 * @param string $content Post content.
	 * @return list<array<string, mixed>>
	 */
	public static function parse( string $content ): array {
		$key = md5( $content );

		return self::$parsed[ $key ] ??= self::expand( parse_blocks( $content ), 0 );
	}

	/**
	 * Replaces pattern blocks in a tree.
	 *
	 * @param array<array<string, mixed>> $blocks Parsed blocks.
	 * @param int                         $depth  Current pattern depth.
	 * @return list<array<string, mixed>>
	 */
	private static function expand( array $blocks, int $depth ): array {
		$expanded = array();
		foreach ( $blocks as $block ) {
			if ( 'core/pattern' === ( $block['blockName'] ?? null ) ) {
				if ( $depth < self::MAX_DEPTH ) {
					array_push( $expanded, ...self::expand( self::pattern_blocks( $block['attrs']['slug'] ?? null ), $depth + 1 ) );
				}
				continue;
			}

			$inner = $block['innerBlocks'] ?? array();
			if ( is_array( $inner ) && array() !== $inner ) {
				$block['innerBlocks'] = self::expand( $inner, $depth );
			}
			$expanded[] = $block;
		}

		return $expanded;
	}

	/**
	 * The parsed blocks of a registered pattern, or none.
	 *
	 * @param mixed $slug Pattern slug from the block attributes.
	 * @return array<array<string, mixed>>
	 */
	private static function pattern_blocks( mixed $slug ): array {
		if ( ! is_string( $slug ) ) {
			return array();
		}

		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
		if ( ! is_array( $pattern ) || ! is_string( $pattern['content'] ?? null ) ) {
			return array();
		}

		return parse_blocks( $pattern['content'] );
	}
}
