<?php
/**
 * Inline SVG icons.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Builds inline SVG from assets/icons.json, which the editor scripts read too.
 * Icons are decorative: the text next to them carries the meaning, so they are hidden from screen readers.
 */
final class Icons {

	/**
	 * Attributes each element type may carry.
	 */
	private const ALLOWED = array(
		'path'   => array( 'd', 'class' ),
		'circle' => array( 'cx', 'cy', 'r', 'class' ),
		'rect'   => array( 'width', 'height', 'rx', 'class' ),
	);

	/**
	 * Icon definitions, read once per request.
	 *
	 * @var array<string, array{viewBox: string, elements: list<array<string, string>>}>|null
	 */
	private static ?array $definitions = null;

	/**
	 * An inline SVG, or an empty string for an unknown icon.
	 *
	 * @param string $name  Icon name, for example "phone".
	 * @param int    $size  Width and height in pixels.
	 * @param string $class_name Extra class.
	 */
	public static function svg( string $name, int $size = 24, string $class_name = '' ): string {
		$definition = self::definitions()[ $name ] ?? null;
		if ( null === $definition ) {
			return '';
		}

		$children = '';
		foreach ( $definition['elements'] as $element ) {
			$tag = $element['tag'] ?? '';
			if ( ! isset( self::ALLOWED[ $tag ] ) ) {
				continue;
			}

			$children .= '<' . $tag;
			foreach ( self::ALLOWED[ $tag ] as $attribute ) {
				if ( isset( $element[ $attribute ] ) ) {
					$children .= sprintf( ' %s="%s"', $attribute, esc_attr( $element[ $attribute ] ) );
				}
			}
			$children .= '/>';
		}

		return sprintf(
			'<svg class="%1$s" width="%2$d" height="%2$d" viewBox="%3$s" aria-hidden="true" focusable="false">%4$s</svg>',
			esc_attr( trim( 'af-icon af-icon--' . $name . ' ' . $class_name ) ),
			$size,
			esc_attr( $definition['viewBox'] ),
			$children
		);
	}

	/**
	 * The tags and attributes an icon may contain, for wp_kses() when the markup is echoed.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		$allowed = array(
			'svg' => array(
				'class'       => true,
				'width'       => true,
				'height'      => true,
				'viewbox'     => true,
				'aria-hidden' => true,
				'focusable'   => true,
			),
		);
		foreach ( self::ALLOWED as $tag => $attributes ) {
			$allowed[ $tag ] = array_fill_keys( $attributes, true );
		}

		return $allowed;
	}

	/**
	 * The icon definitions.
	 *
	 * @return array<string, array{viewBox: string, elements: list<array<string, string>>}>
	 */
	private static function definitions(): array {
		if ( null === self::$definitions ) {
			$json              = file_get_contents( get_theme_file_path( 'assets/icons.json' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
			$decoded           = false === $json ? null : json_decode( $json, true );
			self::$definitions = is_array( $decoded ) ? $decoded : array();
		}

		return self::$definitions;
	}
}
