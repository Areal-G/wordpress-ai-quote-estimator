<?php
/**
 * Base class for tests that look at a page as a visitor would.
 *
 * @package AlderFinch
 */

// phpcs:disable WordPress.Files.FileName -- PHPUnit loads each test class from a file with the class name.

declare( strict_types=1 );

namespace AlderFinch\Theme\Tests;

use PHPUnit\Framework\TestCase;
use WP_Query;

/**
 * Creates pages for a test class, deletes them afterwards, and points the main query at one of them.
 *
 * The theme reads the current page from WordPress's globals, so the tests set those globals directly.
 *
 * phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
 */
abstract class Page_Case extends TestCase {

	/**
	 * Pages created by the test class.
	 *
	 * @var list<int>
	 */
	private static array $created = array();

	/**
	 * Creates a published page.
	 *
	 * @param string $title     Page title.
	 * @param string $content   Block markup.
	 * @param int    $parent_id Parent page ID.
	 */
	protected static function create_page( string $title, string $content = '', int $parent_id = 0 ): int {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_name'    => 'af-test-' . sanitize_title( $title ),
				'post_content' => $content,
				'post_parent'  => $parent_id,
			),
			true
		);
		self::assertIsInt( $id );
		self::$created[] = $id;

		return $id;
	}

	/**
	 * Makes the main query show one page, as if a visitor had opened it.
	 *
	 * @param int $page_id Page ID.
	 */
	protected static function visit( int $page_id ): void {
		$GLOBALS['wp_query']     = new WP_Query( array( 'page_id' => $page_id ) );
		$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
		$GLOBALS['post']         = get_post( $page_id );
	}

	/**
	 * Makes the main query a missing page.
	 */
	protected static function visit_missing(): void {
		$query = new WP_Query();
		$query->set_404();
		$GLOBALS['wp_query']     = $query;
		$GLOBALS['wp_the_query'] = $query;
	}

	/**
	 * Deletes the pages the class created and resets the main query.
	 */
	public static function tearDownAfterClass(): void {
		foreach ( self::$created as $id ) {
			wp_delete_post( $id, true );
		}
		self::$created = array();
		wp_reset_query(); // phpcs:ignore WordPress.WP.DiscouragedFunctions.wp_reset_query_wp_reset_query -- The tests replaced the main query, which only this restores.
	}
}
