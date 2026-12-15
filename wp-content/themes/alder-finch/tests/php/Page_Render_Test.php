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
use AlderFinch\Theme\Navigation;
use AlderFinch\Theme\Page_Title;
use AlderFinch\Theme\Social_Meta;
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
		// The strip and the phone menu's note use the same phrase.
		$this->assertSame( 2, substr_count( $html, 'Licensed, bonded and insured' ) );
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
		$this->assertStringNotContainsString( 'aria-current="true"', $html );

		$kitchen = get_page_by_path( 'kitchen-remodels' );
		if ( null === $kitchen ) {
			$this->markTestSkipped( 'Needs the seeded kitchen page.' );
		}
		self::visit( $kitchen->ID );
		$html = do_blocks( '<!-- wp:alder-finch/site-header /-->' );

		$this->assertSame( 2, substr_count( $html, 'aria-current="page"' ) );
		$this->assertMatchesRegularExpression( '#<button[^>]*data-af-services-toggle[^>]*aria-current="true"|<button[^>]*aria-current="true"[^>]*data-af-services-toggle#', $html );
	}

	/**
	 * The phone menu names its list of services, so a screen reader announces the group.
	 */
	public function test_phone_menu_labels_the_services_list(): void {
		self::visit( self::$child );
		$html = do_blocks( '<!-- wp:alder-finch/site-header /-->' );

		$this->assertStringContainsString( 'id="af-phone-menu-services"', $html );
		$this->assertStringContainsString( 'aria-labelledby="af-phone-menu-services"', $html );
	}

	/**
	 * The header's page links come from the filter, and anything that is not a link is dropped.
	 */
	public function test_menu_pages_filter(): void {
		$filter = static fn(): array => array(
			array(
				'title' => 'Careers',
				'path'  => '/careers/',
			),
			array( 'title' => 'No path' ),
			'not a link',
		);
		add_filter( Navigation::PAGES_FILTER, $filter );

		try {
			$this->assertSame(
				array(
					array(
						'title' => 'Careers',
						'path'  => '/careers/',
					),
				),
				Navigation::pages()
			);
		} finally {
			remove_filter( Navigation::PAGES_FILTER, $filter );
		}

		$this->assertSame( array( 'Our work', 'Prices', 'About' ), array_column( Navigation::pages(), 'title' ) );
	}

	/**
	 * A Navigation menu named "Main menu" replaces the theme's page links.
	 */
	public function test_menu_pages_come_from_the_main_menu(): void {
		$menu = wp_insert_post(
			array(
				'post_type'    => 'wp_navigation',
				'post_status'  => 'publish',
				'post_title'   => Navigation::MENU_TITLE,
				'post_content' => '<!-- wp:navigation-link {"label":"Our work","url":"/our-work/"} /--><!-- wp:navigation-link {"label":"Blog","url":"http://example.org/blog/"} /-->',
			)
		);
		$this->assertIsInt( $menu );

		try {
			$this->assertSame(
				array(
					array(
						'title' => 'Our work',
						'path'  => '/our-work/',
					),
					array(
						'title' => 'Blog',
						'path'  => '/blog/',
					),
				),
				Navigation::pages()
			);
		} finally {
			wp_delete_post( $menu, true );
		}
	}

	/**
	 * The focused header has only the logo and the phone number.
	 */
	public function test_focused_header(): void {
		$html = do_blocks( '<!-- wp:alder-finch/site-header {"variant":"focused"} /-->' );

		$this->assertStringContainsString( 'Rather talk?', $html );
		$this->assertStringContainsString( '(253) 555-0142', $html );
		$this->assertStringContainsString( '<span class="screen-reader-text">Call</span>', $html );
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
		$this->assertStringContainsString( 'href="' . esc_url( home_url( '/about/#visit' ) ) . '"', $full );
		$this->assertStringNotContainsString( '<nav', $slim );
	}

	/**
	 * The footer's columns come from the filter.
	 */
	public function test_footer_columns_filter(): void {
		$filter = static fn(): array => array(
			array(
				'title' => 'Elsewhere',
				'links' => array(
					array(
						'title' => 'Houzz',
						'path'  => '/houzz/',
					),
				),
			),
		);
		add_filter( Navigation::FOOTER_FILTER, $filter );

		try {
			$html = do_blocks( '<!-- wp:alder-finch/site-footer /-->' );
		} finally {
			remove_filter( Navigation::FOOTER_FILTER, $filter );
		}

		$this->assertSame( 1, substr_count( $html, '<nav' ) );
		$this->assertStringContainsString( '>Houzz</a>', $html );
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
		// The tiers block is linked to the kitchen service, so the node takes the service page's id wherever it shows.
		$this->assertSame( home_url( '/kitchen-remodels/' ) . '#service', $service['@id'] );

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

	/**
	 * A plain page, whose title comes from the template, gets the reading-column class; a pattern page does not.
	 */
	public function test_prose_page_class(): void {
		self::visit( self::$child );
		$this->assertContains( 'af-prose-page', Page_Title::filter_body_class( array() ) );

		self::visit( self::$kitchen );
		$this->assertNotContains( 'af-prose-page', Page_Title::filter_body_class( array() ) );
	}

	/**
	 * The full estimate form prints its own H1, so a page made of it is not a plain page; a compact card or a form
	 * set to a lower heading level leaves the page title to the template.
	 */
	public function test_estimate_form_counts_as_the_page_h1(): void {
		$form = static fn( array $attrs ): array => array(
			array(
				'blockName'   => 'core/group',
				'attrs'       => array(),
				'innerBlocks' => array(
					array(
						'blockName'   => 'af-estimates/estimate-request',
						'attrs'       => $attrs,
						'innerBlocks' => array(),
					),
				),
			),
		);

		$this->assertTrue( Page_Title::has_h1( $form( array() ) ) );
		$this->assertTrue( Page_Title::has_h1( $form( array( 'variant' => 'full' ) ) ) );
		$this->assertFalse( Page_Title::has_h1( $form( array( 'variant' => 'compact' ) ) ) );
		$this->assertFalse( Page_Title::has_h1( $form( array( 'headingLevel' => 2 ) ) ) );
	}

	/**
	 * Shared links get a title, description, address and a 1200 by 630 image.
	 */
	public function test_share_tags(): void {
		self::visit( self::$kitchen );
		$tags = array();
		foreach ( Social_Meta::tags() as $tag ) {
			$tags[ $tag[1] ] = $tag[2];
		}

		$this->assertSame( 'website', $tags['og:type'] );
		$this->assertSame( 'Alder & Finch Renovation', $tags['og:site_name'] );
		$this->assertStringStartsWith( 'From new fronts and counters', $tags['og:description'] );
		$this->assertSame( get_permalink( self::$kitchen ), $tags['og:url'] );
		$this->assertStringEndsWith( '/assets/images/share-1200.jpg', $tags['og:image'] );
		$this->assertSame( '1200', $tags['og:image:width'] );
		$this->assertSame( '630', $tags['og:image:height'] );
		$this->assertSame( 'summary_large_image', $tags['twitter:card'] );
		$this->assertFileExists( get_theme_file_path( 'assets/images/' . Social_Meta::IMAGE['file'] ) );

		ob_start();
		Social_Meta::print_tags();
		$this->assertStringContainsString( '<meta property="og:title" content="', (string) ob_get_clean() );
	}

	/**
	 * With an SEO plugin active, the theme prints no description, graph or share tags of its own.
	 */
	public function test_steps_aside_for_an_seo_plugin(): void {
		self::visit( self::$kitchen );
		$this->assertTrue( Social_Meta::theme_prints_tags() );

		add_filter( Social_Meta::FILTER, '__return_false' );
		try {
			ob_start();
			Social_Meta::print_tags();
			Meta_Description::print_tag();
			( new Structured_Data() )->print_graph();
			$output = (string) ob_get_clean();
		} finally {
			remove_filter( Social_Meta::FILTER, '__return_false' );
		}

		$this->assertSame( '', $output );
	}

	/**
	 * The theme's mark is the tab icon until the owner sets a Site Icon.
	 */
	public function test_tab_icon(): void {
		ob_start();
		Social_Meta::print_icon();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'rel="icon"', $html );
		$this->assertStringContainsString( 'assets/images/logo.png', $html );
		$this->assertStringContainsString( 'rel="apple-touch-icon"', $html );
	}
}
