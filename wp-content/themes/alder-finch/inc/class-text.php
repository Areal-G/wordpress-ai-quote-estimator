<?php
/**
 * Plain text from stored HTML.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Structured data, meta descriptions and the FAQ summary need text without markup.
 */
final class Text {

	/**
	 * Text as a visitor reads it: tags removed, entities decoded, spaces (non-breaking ones too) collapsed.
	 *
	 * @param string $html Stored text, which may hold tags and entities.
	 */
	public static function plain( string $html ): string {
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
	}
}
