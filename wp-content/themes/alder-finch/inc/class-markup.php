<?php
/**
 * Block markup for the theme's patterns.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Builds block comments and the markup of a few core blocks, so patterns read their prices, contact details and
 * photos from the theme's classes instead of repeating them.
 */
final class Markup {

	/**
	 * A block without inner content, with its attributes serialised the way the editor does.
	 *
	 * @param string               $name       Block name, for example "alder-finch/faq".
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function block( string $name, array $attributes = array() ): string {
		return get_comment_delimited_block_content( $name, $attributes, '' ) . "\n";
	}

	/**
	 * A core image block showing a theme photo. The render filter in Images adds srcset, sizes and dimensions.
	 *
	 * @param string $key        Photo key, for example "hero".
	 * @param string $alt        What the photo shows.
	 * @param string $class_name Extra classes on the figure.
	 */
	public static function image( string $key, string $alt, string $class_name = '' ): string {
		$attributes = array( 'sizeSlug' => 'full' );
		if ( '' !== $class_name ) {
			$attributes['className'] = $class_name;
		}

		$content = sprintf(
			'<figure class="%1$s"><img src="%2$s" alt="%3$s"/></figure>',
			esc_attr( trim( 'wp-block-image size-full ' . $class_name ) ),
			esc_url( Images::url( $key ) ),
			esc_attr( $alt )
		);

		return get_comment_delimited_block_content( 'core/image', $attributes, $content ) . "\n";
	}

	/**
	 * The price tiers block for a service, with the tiers copied from the price data.
	 *
	 * @param string $key Service key.
	 */
	public static function price_tiers( string $key ): string {
		$service = Services::find( $key );
		if ( null === $service ) {
			return '';
		}

		return self::block(
			'alder-finch/price-tiers',
			array(
				'service' => $service['title'],
				'tiers'   => $service['tiers'],
			)
		);
	}

	/**
	 * The estimate card from the estimates plugin. Without the plugin the block renders nothing.
	 *
	 * @param string $variant "compact" for the card on other pages, "full" for the estimate page.
	 */
	public static function estimate_request( string $variant ): string {
		$attributes = array( 'variant' => $variant );
		if ( 'compact' === $variant ) {
			$attributes['estimatePageUrl'] = Business::ESTIMATE_PATH;
		}

		return self::block( 'af-estimates/estimate-request', $attributes );
	}
}
