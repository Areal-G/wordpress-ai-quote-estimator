<?php
/**
 * What the theme's blocks print.
 *
 * @package AlderFinch
 */

// phpcs:disable WordPress.Files.FileName -- PHPUnit loads each test class from a file with the class name.

declare( strict_types=1 );

namespace AlderFinch\Theme\Tests;

use AlderFinch\Theme\Markup;
use AlderFinch\Theme\Theme;
use PHPUnit\Framework\TestCase;

/**
 * Each dynamic block rendered through WordPress, as a page would show it.
 */
final class Block_Render_Test extends TestCase {

	/**
	 * Tiers show short ranges, the featured badge and their features; invalid tiers are left out.
	 */
	public function test_price_tiers(): void {
		$html = do_blocks(
			Markup::block(
				'alder-finch/price-tiers',
				array(
					'tiers' => array(
						array(
							'name'     => 'Refresh',
							'low'      => 18000,
							'high'     => 30000,
							'features' => array( 'New doors', '' ),
							'duration' => '3–4 weeks on site',
						),
						array(
							'name'     => 'Remodel <b>',
							'low'      => 38000,
							'high'     => 65000,
							'featured' => true,
						),
						array(
							'name' => 'Broken',
							'low'  => 9,
							'high' => 1,
						),
					),
				)
			)
		);

		$this->assertStringContainsString( 'has-2-tiers', $html );
		$this->assertSame( 2, substr_count( $html, '<article' ) );
		$this->assertStringContainsString( '$18k–$30k', $html );
		$this->assertStringContainsString( 'Most asked for', $html );
		$this->assertStringContainsString( 'Remodel &lt;b&gt;', $html );
		$this->assertSame( 1, substr_count( $html, '<li>' ) );
		$this->assertStringNotContainsString( 'Broken', $html );
	}

	/**
	 * With no valid tier the block prints nothing at all.
	 */
	public function test_price_tiers_without_tiers_print_nothing(): void {
		$this->assertSame( '', trim( do_blocks( Markup::block( 'alder-finch/price-tiers' ) ) ) );
	}

	/**
	 * Questions are native disclosures, the first open by default, with matching FAQPage data.
	 */
	public function test_faq(): void {
		$html = do_blocks(
			Markup::block(
				'alder-finch/faq',
				array(
					'items' => array(
						array(
							'question' => 'Kitchens &amp; baths </script>?',
							'answer'   => 'Yes, <a href="https://example.test">see</a>.',
						),
						array(
							'question' => 'Second?',
							'answer'   => 'Answer two.',
						),
						array(
							'question' => 'No answer',
							'answer'   => '',
						),
					),
				)
			)
		);

		$this->assertSame( 2, substr_count( $html, '<details' ) );
		$this->assertSame( 1, substr_count( $html, ' open>' ) );
		$this->assertStringContainsString( '<summary class="wp-block-alder-finch-faq__question">Kitchens &amp; baths ?</summary>', $html );
		$this->assertStringContainsString( '<a href="https://example.test">see</a>', $html );
		$this->assertStringNotContainsString( 'No answer', $html );

		$this->assertSame( 1, preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $match ) );
		$json = $match[1] ?? '';
		$this->assertStringNotContainsString( '</script', $json );
		$data = json_decode( $json, true );
		$this->assertSame( 'Kitchens & baths ?', $data['mainEntity'][0]['name'] );
		$this->assertSame( 'Yes, see.', $data['mainEntity'][0]['acceptedAnswer']['text'] );
	}

	/**
	 * Every answer can start closed.
	 */
	public function test_faq_all_closed(): void {
		$html = do_blocks(
			Markup::block(
				'alder-finch/faq',
				array(
					'openFirst' => false,
					'items'     => array(
						array(
							'question' => 'Q?',
							'answer'   => 'A.',
						),
					),
				)
			)
		);

		$this->assertStringNotContainsString( ' open>', $html );
	}

	/**
	 * Numbered steps hide their number from screen readers, since the list is already ordered.
	 */
	public function test_process_steps(): void {
		$numbered = do_blocks(
			Markup::block(
				'alder-finch/process-steps',
				array(
					'steps' => array(
						array(
							'title' => 'Describe the job.',
							'text'  => 'A few sentences.',
						),
					),
				)
			)
		);
		$timeline = do_blocks(
			Markup::block(
				'alder-finch/process-steps',
				array(
					'layout' => 'timeline',
					'steps'  => array(
						array(
							'label' => 'Week 0',
							'title' => 'Site visit.',
							'text'  => '',
						),
					),
				)
			)
		);

		$this->assertStringContainsString( '<ol', $numbered );
		$this->assertStringContainsString( 'aria-hidden="true">1</span>', $numbered );
		$this->assertMatchesRegularExpression( '#<strong>Describe the job\.</strong>\s+A few sentences\.#', $numbered );
		$this->assertStringContainsString( 'wp-block-alder-finch-process-steps--timeline', $timeline );
		$this->assertStringContainsString( 'Week 0', $timeline );
	}

	/**
	 * Promises show their icon and text; unknown icons draw nothing.
	 */
	public function test_trust_strip(): void {
		$html = do_blocks(
			Markup::block(
				'alder-finch/trust-strip',
				array(
					'items' => array(
						array(
							'icon'  => 'shield',
							'title' => '10-year warranty',
							'text'  => 'In writing',
						),
						array(
							'icon'  => 'nope',
							'title' => 'No icon',
							'text'  => '',
						),
					),
				)
			)
		);

		$this->assertStringContainsString( 'af-icon--shield', $html );
		$this->assertStringContainsString( 'aria-hidden="true"', $html );
		$this->assertStringContainsString( '10-year warranty', $html );
		$this->assertStringNotContainsString( 'af-icon--nope', $html );
	}

	/**
	 * Gallery photos are sized and lazy, except the first when it starts the page; broken items are skipped.
	 */
	public function test_project_gallery(): void {
		$items = array(
			array(
				'image' => 'rustic',
				'alt'   => 'Farmhouse kitchen',
				'title' => 'Farmhouse',
				'meta'  => 'Kitchen · 7 weeks',
				'wide'  => true,
			),
			array(
				'image' => 'marble',
				'alt'   => 'Marble island',
				'title' => 'Open plan',
			),
			array(
				'image' => 'no-such-photo',
				'title' => 'Missing photo',
			),
			array(
				'image' => 'vanity',
				'title' => '',
			),
		);

		$lazy = do_blocks( Markup::block( 'alder-finch/project-gallery', array( 'items' => $items ) ) );
		$this->assertSame( 2, substr_count( $lazy, '<figure' ) );
		$this->assertSame( 2, substr_count( $lazy, 'loading="lazy"' ) );
		$this->assertSame( 2, preg_match_all( '/<img[^>]+\swidth="\d+"/', $lazy ) );
		$this->assertSame( 2, preg_match_all( '/<img[^>]+\sheight="\d+"/', $lazy ) );
		$this->assertStringContainsString( 'rustic-480.webp 480w', $lazy );
		$this->assertStringNotContainsString( 'is-wide', $lazy );
		$this->assertStringNotContainsString( 'Missing photo', $lazy );

		$first = do_blocks(
			Markup::block(
				'alder-finch/project-gallery',
				array(
					'layout'   => 'mosaic',
					'priority' => true,
					'items'    => $items,
				)
			)
		);
		$this->assertSame( 1, substr_count( $first, 'fetchpriority="high"' ) );
		$this->assertSame( 1, substr_count( $first, 'loading="lazy"' ) );
		$this->assertStringContainsString( 'is-wide', $first );
	}

	/**
	 * Theme photos placed with a core image block get a srcset, dimensions and lazy loading; the priority class
	 * loads one straight away instead.
	 */
	public function test_core_image_blocks_get_sizes(): void {
		$lazy     = do_blocks( Markup::image( 'counter', 'Kitchen island' ) );
		$priority = do_blocks( Markup::image( 'hero', 'Kitchen', 'is-priority-image' ) );
		$other    = do_blocks( '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.test/a.jpg" alt=""/></figure><!-- /wp:image -->' );

		$this->assertStringContainsString( 'counter-1280.webp 1280w', $lazy );
		$this->assertStringContainsString( 'width="1280"', $lazy );
		$this->assertStringContainsString( 'loading="lazy"', $lazy );
		$this->assertStringContainsString( 'fetchpriority="high"', $priority );
		$this->assertStringNotContainsString( 'loading="lazy"', $priority );
		$this->assertStringNotContainsString( 'srcset', $other );
	}

	/**
	 * The estimate card on the home and service pages links to the estimate page, which the plugin needs to print it.
	 */
	public function test_compact_estimate_card_prints(): void {
		$html = do_blocks( Markup::estimate_request( 'compact' ) );

		$this->assertStringContainsString( 'What are we renovating?', $html );
		$this->assertStringContainsString( '/get-an-estimate/', $html );
	}

	/**
	 * The site header's editor preview gets the business name and phone number the page shows.
	 */
	public function test_site_header_editor_gets_the_business_details(): void {
		$handle = generate_block_asset_handle( 'alder-finch/site-header', 'editorScript' );
		// Registering the block registers its script, but an earlier test may have reset the script registry.
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script( $handle, false, array(), '1.0.0', true );
		}

		( new Theme() )->add_business_to_editor();

		$before = wp_scripts()->get_data( $handle, 'before' );
		$this->assertIsArray( $before );
		$this->assertStringContainsString( 'window.alderFinchBusiness = {"shortName":"Alder \u0026 Finch","phone":"(253) 555-0142"};', implode( "\n", $before ) );
	}
}
