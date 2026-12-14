<?php
/**
 * Page-level output: header states, breadcrumbs, titles and structured data.
 *
 * @package AlderFinch
 */

// phpcs:disable WordPress.Files.FileName -- PHPUnit loads each test class from a file with the class name.

declare( strict_types=1 );

namespace AlderFinch\Theme\Tests;

use AlderFinch\Theme\Content_Blocks;
use AlderFinch\Theme\Meta_Description;
use AlderFinch\Theme\Page_Title;
use AlderFinch\Theme\Structured_Data;

/**
 * Renders blocks while the main query shows a test page.
 */
final class Page_Render_Test extends Page_Case {

	/**
	 * A service page built from the kitchen pattern.
	 *
	 * @var int
	 */
	private static int $kitchen;

	/**
	 * A plain page under it.
	 *
	 * @var int
	 */
	private static int $child;

	/**
	 * Creates the pages.
	 */
	public static function setUpBeforeClass(): void {
		self::$kitchen = self::create_page( 'Kitchen test', '<!-- wp:pattern {"slug":"alder-finch/service-kitchen"} /-->' );
		self::$child   = self::create_page( 'Plain child', '<!-- wp:paragraph --><p>Hello.</p><!-- /wp:paragraph -->', self::$kitchen );
	}

	/**
	 * The header is a single banner with the Services button, its panel, and the phone menu wired by ID.
	 */
	public function test_header_controls(): void {
		self::visit( self::$child );
		$html = do_blocks( '<!-- wp:alder-finch/site-header /-->' );

		$this->assertSame( 1, substr_count( $html, '<header' ) );
		$this->assertStringContainsString( 'aria-expanded="false" aria-controls="af-services-panel"', $html );
		$this->assertStringContainsString( 'id="af-services-panel"', $html );
		$this->assertStringContainsString( 'aria-controls="af-phone-menu"', $html );
		$this->assertStringContainsString( 'id="af-phone-menu" hidden', $html );
		$this->assertSame( 1, substr_count( $html, 'Licensed, bonded and insured' ) );
		$this->assertStringContainsString( 'Open menu', $html );
		$this->assertStringContainsString( 'href="tel:+12535550142"', $html );
		$this->assertSame( 2, substr_count( $html, '$18k–$110k' ) );
		$this->assertStringNotContainsString( 'aria-current', $html );
	}

	/**
	 * Every copy of the current page's link is marked, and Services is underlined on a service page.
	 */
	public function test_header_marks_the_current_page(): void {
		$about = get_page_by_path( 'about' );
		if ( null === $about ) {
			$this->markTestSkipped( 'Needs the seeded About page.' );
		}

		self::visit( $about->ID );
		$html = do_blocks( '<!-- wp:alder-finch/site-header /-->' );

		$this->assertSame( 2, substr_count( $html, 'aria-current="page"' ) );
		$this->assertStringNotContainsString( 'is-current', $html );

		$kitchen = get_page_by_path( 'kitchen-remodels' );
		if ( null === $kitchen ) {
			$this->markTestSkipped( 'Needs the seeded kitchen page.' );
		}
		self::visit( $kitchen->ID );
		$html = do_blocks( '<!-- wp:alder-finch/site-header /-->' );

		$this->assertSame( 2, substr_count( $html, 'aria-current="page"' ) );
		$this->assertStringContainsString( 'af-header__link is-current', $html );
	}

	/**
	 * The focused header has only the logo and the phone number.
	 */
	public function test_focused_header(): void {
		$html = do_blocks( '<!-- wp:alder-finch/site-header {"variant":"focused"} /-->' );

		$this->assertStringContainsString( 'Rather talk?', $html );
		$this->assertStringContainsString( '(253) 555-0142', $html );
		$this->assertStringNotContainsString( '<nav', $html );
	}

	/**
	 * The footer is one contentinfo landmark with the address from the business details.
	 */
	public function test_footer(): void {
		$full = do_blocks( '<!-- wp:alder-finch/site-footer /-->' );
		$slim = do_blocks( '<!-- wp:alder-finch/site-footer {"variant":"slim"} /-->' );

		$this->assertSame( 1, substr_count( $full, '<footer' ) );
		$this->assertStringContainsString( '2104 N 30th St, Tacoma, WA 98403', $full );
		$this->assertStringContainsString( 'a demo site', $full );
		$this->assertSame( 3, substr_count( $full, '<nav' ) );
		$this->assertStringNotContainsString( '<nav', $slim );
	}

	/**
	 * Breadcrumbs lead from Home to the page, the page itself marked current; none on the home page.
	 */
	public function test_breadcrumbs(): void {
		self::visit( self::$child );
		$html = do_blocks( '<!-- wp:alder-finch/breadcrumbs /-->' );

		$this->assertStringContainsString( 'aria-label="Breadcrumb"', $html );
		$this->assertMatchesRegularExpression( '#Home</a>.*Kitchen test</a>.*<span aria-current="page">Plain child</span>#s', $html );

		self::visit_missing();
		$this->assertStringContainsString( '<span aria-current="page">Page not found</span>', do_blocks( '<!-- wp:alder-finch/breadcrumbs /-->' ) );
	}

	/**
	 * A page's own H1, even one inside a pattern, replaces the template's title.
	 */
	public function test_page_title_gives_way_to_the_pattern_heading(): void {
		self::visit( self::$kitchen );
		$this->assertSame( '', Page_Title::filter_post_title( '<h1>Kitchen test</h1>', array( 'attrs' => array( 'level' => 1 ) ) ) );

		self::visit( self::$child );
		$this->assertSame( '<h1>Plain child</h1>', Page_Title::filter_post_title( '<h1>Plain child</h1>', array( 'attrs' => array( 'level' => 1 ) ) ) );
	}

	/**
	 * Pattern references are replaced by the pattern's blocks, and unknown patterns by nothing.
	 */
	public function test_content_blocks_expand_patterns(): void {
		$blocks = Content_Blocks::parse( '<!-- wp:pattern {"slug":"alder-finch/service-kitchen"} /--><!-- wp:pattern {"slug":"alder-finch/nope"} /-->' );
		$names  = array();
		array_walk_recursive(
			$blocks,
			static function ( $value, $key ) use ( &$names ): void {
				if ( 'blockName' === $key && is_string( $value ) ) {
					$names[] = $value;
				}
			}
		);

		$this->assertContains( 'alder-finch/price-tiers', $names );
		$this->assertNotContains( 'core/pattern', $names );
	}

	/**
	 * A service page publishes the business, its breadcrumbs and one Service with three offers.
	 */
	public function test_structured_data_on_a_service_page(): void {
		self::visit( self::$kitchen );
		$graph = ( new Structured_Data() )->graph();
		$types = array_column( $graph, '@type' );

		$this->assertSame( array( 'HomeAndConstructionBusiness', 'BreadcrumbList', 'Service' ), $types );
		$service = $graph[2];
		$this->assertSame( 'Kitchen remodels', $service['name'] );
		$this->assertCount( 3, $service['offers'] );
		$this->assertStringEndsWith( '#service-1', $service['@id'] );

		ob_start();
		( new Structured_Data() )->print_graph();
		$printed = (string) ob_get_clean();
		$this->assertSame( 1, preg_match( '#<script type="application/ld\+json">(.*)</script>#s', $printed, $match ) );
		$this->assertIsArray( json_decode( $match[1] ?? '', true ) );
	}

	/**
	 * A plain page has no Service node.
	 */
	public function test_no_service_on_a_plain_page(): void {
		self::visit( self::$child );

		$this->assertNotContains( 'Service', array_column( ( new Structured_Data() )->graph(), '@type' ) );
	}

	/**
	 * The meta description is the page's lead, even inside a pattern; a written excerpt wins; plain pages use their
	 * first paragraph.
	 */
	public function test_meta_description(): void {
		self::visit( self::$kitchen );
		$this->assertStringStartsWith( 'From new fronts and counters', Meta_Description::current() );

		ob_start();
		Meta_Description::print_tag();
		$this->assertStringStartsWith( '<meta name="description" content="From new fronts', (string) ob_get_clean() );

		self::visit( self::$child );
		$this->assertSame( 'Hello.', Meta_Description::current() );

		wp_update_post(
			array(
				'ID'           => self::$child,
				'post_excerpt' => 'A <b>short</b> summary.',
			)
		);
		self::visit( self::$child );
		$this->assertSame( 'A short summary.', Meta_Description::current() );

		self::visit_missing();
		$this->assertSame( '', Meta_Description::current() );
	}
}
