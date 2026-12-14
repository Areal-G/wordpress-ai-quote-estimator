<?php
/**
 * Responsive markup for the photos that ship with the theme.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Theme photos live in assets/images as "<key>-<width>.webp" (for example rustic-480.webp and rustic-960.webp).
 * This class turns a key into a sized <img> with srcset, and adds the same to core image blocks that use them.
 */
final class Images {

	/**
	 * Folder of the photos, relative to the theme.
	 */
	private const FOLDER = 'assets/images';

	/**
	 * Class name on an image block that is the page's main image (the likely LCP element).
	 */
	public const PRIORITY_CLASS = 'is-priority-image';

	/**
	 * Sizes hint for priority images, which sit in a half-width column on wide screens.
	 */
	private const PRIORITY_SIZES = '(min-width: 1280px) 600px, (min-width: 782px) 50vw, 100vw';

	/**
	 * Found sources, by key, for the length of the request.
	 *
	 * @var array<string, list<array{url: string, width: int, height: int}>>
	 */
	private static array $cache = array();

	/**
	 * The widths available for a photo, smallest first.
	 *
	 * @param string $key Photo key, for example "rustic".
	 * @return list<array{url: string, width: int, height: int}>
	 */
	public static function sources( string $key ): array {
		if ( 1 !== preg_match( '/^[a-z0-9-]+$/', $key ) ) {
			return array();
		}

		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}

		$files   = glob( get_theme_file_path( self::FOLDER . '/' . $key . '-*.webp' ) );
		$sources = array();
		foreach ( false === $files ? array() : $files as $file ) {
			if ( 1 !== preg_match( '/^' . preg_quote( $key, '/' ) . '-(\d+)\.webp$/', basename( $file ) ) ) {
				continue;
			}

			$size = wp_getimagesize( $file );
			if ( false === $size ) {
				continue;
			}

			$sources[] = array(
				'url'    => get_theme_file_uri( self::FOLDER . '/' . basename( $file ) ),
				'width'  => (int) $size[0],
				'height' => (int) $size[1],
			);
		}

		usort(
			$sources,
			static fn( array $a, array $b ): int => $a['width'] <=> $b['width']
		);

		self::$cache[ $key ] = $sources;

		return $sources;
	}

	/**
	 * Every theme photo's key and the URL of its smallest width, for the editor's previews.
	 *
	 * @return array<string, string>
	 */
	public static function catalogue(): array {
		$files = glob( get_theme_file_path( self::FOLDER . '/*-*.webp' ) );
		$keys  = array();
		foreach ( false === $files ? array() : $files as $file ) {
			if ( 1 === preg_match( '/^([a-z0-9-]+)-\d+\.webp$/', basename( $file ), $matches ) ) {
				$keys[ $matches[1] ] = true;
			}
		}

		$catalogue = array();
		foreach ( array_keys( $keys ) as $key ) {
			$catalogue[ $key ] = self::url( $key );
		}
		ksort( $catalogue );

		return $catalogue;
	}

	/**
	 * Adds the photo catalogue to the block editor's settings, where the gallery block reads it.
	 *
	 * @param array<string, mixed> $settings Block editor settings.
	 * @return array<string, mixed>
	 */
	public static function editor_settings( array $settings ): array {
		$settings['alderFinchImages'] = self::catalogue();

		return $settings;
	}

	/**
	 * URL of the smallest width of a photo, or an empty string when there is none.
	 *
	 * @param string $key Photo key.
	 */
	public static function url( string $key ): string {
		$sources = self::sources( $key );

		return array() === $sources ? '' : $sources[0]['url'];
	}

	/**
	 * A complete <img> for a theme photo.
	 *
	 * @param string                                                 $key     Photo key.
	 * @param string                                                 $alt     Alternative text; empty for decorative photos.
	 * @param array{sizes?: string, priority?: bool, class?: string} $options Sizes hint, whether this is the main image, extra class.
	 */
	public static function tag( string $key, string $alt, array $options = array() ): string {
		$sources = self::sources( $key );
		if ( array() === $sources ) {
			return '';
		}

		$largest  = $sources[ count( $sources ) - 1 ];
		$priority = $options['priority'] ?? false;

		$attributes = array(
			'src'      => $sources[0]['url'],
			'srcset'   => self::srcset( $sources ),
			'sizes'    => $options['sizes'] ?? ( $priority ? self::PRIORITY_SIZES : 'auto, 100vw' ),
			'width'    => (string) $largest['width'],
			'height'   => (string) $largest['height'],
			'alt'      => $alt,
			'class'    => $options['class'] ?? '',
			'decoding' => 'async',
		);
		if ( $priority ) {
			$attributes['fetchpriority'] = 'high';
		} else {
			$attributes['loading'] = 'lazy';
		}

		$html = '<img';
		foreach ( $attributes as $name => $value ) {
			if ( 'class' === $name && '' === $value ) {
				continue;
			}
			$html .= sprintf( ' %s="%s"', $name, esc_attr( $value ) );
		}

		return $html . '>';
	}

	/**
	 * Adds srcset, sizes, dimensions and loading hints to core image blocks that show a theme photo.
	 *
	 * @param string               $block_content Rendered block.
	 * @param array<string, mixed> $block         Parsed block.
	 */
	public static function filter_image_block( string $block_content, array $block ): string {
		$processor = new WP_HTML_Tag_Processor( $block_content );
		if ( ! $processor->next_tag( 'img' ) ) {
			return $block_content;
		}

		$src = $processor->get_attribute( 'src' );
		$key = is_string( $src ) ? self::key_from_url( $src ) : null;
		if ( null === $key ) {
			return $block_content;
		}

		$sources = self::sources( $key );
		if ( array() === $sources ) {
			return $block_content;
		}

		$class_name = $block['attrs']['className'] ?? '';
		$priority   = is_string( $class_name ) && in_array( self::PRIORITY_CLASS, explode( ' ', $class_name ), true );
		$largest    = $sources[ count( $sources ) - 1 ];

		$processor->set_attribute( 'srcset', self::srcset( $sources ) );
		$processor->set_attribute( 'width', (string) $largest['width'] );
		$processor->set_attribute( 'height', (string) $largest['height'] );
		$processor->set_attribute( 'decoding', 'async' );
		if ( $priority ) {
			$processor->set_attribute( 'sizes', self::PRIORITY_SIZES );
			$processor->set_attribute( 'fetchpriority', 'high' );
			$processor->remove_attribute( 'loading' );
		} else {
			$processor->set_attribute( 'sizes', 'auto, 100vw' );
			$processor->set_attribute( 'loading', 'lazy' );
		}

		return $processor->get_updated_html();
	}

	/**
	 * The photo key in a theme image URL, or null for any other URL.
	 *
	 * @param string $url Image URL.
	 */
	public static function key_from_url( string $url ): ?string {
		$folder = trailingslashit( get_theme_file_uri( self::FOLDER ) );
		$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( ! str_starts_with( $path, (string) wp_parse_url( $folder, PHP_URL_PATH ) ) ) {
			return null;
		}

		if ( 1 !== preg_match( '/^([a-z0-9-]+)-\d+\.webp$/', basename( $path ), $matches ) ) {
			return null;
		}

		return $matches[1];
	}

	/**
	 * The srcset attribute for a list of sources.
	 *
	 * @param list<array{url: string, width: int, height: int}> $sources Sources, smallest first.
	 */
	private static function srcset( array $sources ): string {
		return implode(
			', ',
			array_map(
				static fn( array $source ): string => $source['url'] . ' ' . $source['width'] . 'w',
				$sources
			)
		);
	}
}
