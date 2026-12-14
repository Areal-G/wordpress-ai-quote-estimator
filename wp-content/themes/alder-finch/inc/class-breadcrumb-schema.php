<?php
/**
 * BreadcrumbList structured data.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a breadcrumb trail into a BreadcrumbList.
 */
final class Breadcrumb_Schema {

	/**
	 * The list node, or null for a trail too short to be useful.
	 *
	 * @param list<array{name: string, url: string}> $trail From the home page to the current page; the last URL may be empty.
	 * @return array<string, mixed>|null
	 */
	public static function build( array $trail ): ?array {
		if ( count( $trail ) < 2 ) {
			return null;
		}

		$items = array();
		foreach ( array_values( $trail ) as $index => $crumb ) {
			$item = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => $crumb['name'],
			);
			if ( '' !== $crumb['url'] ) {
				$item['item'] = $crumb['url'];
			}
			$items[] = $item;
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
	}
}
