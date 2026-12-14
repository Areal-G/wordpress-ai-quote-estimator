<?php
/**
 * Structured data builders.
 *
 * @package AlderFinch
 */

// phpcs:disable WordPress.Files.FileName -- PHPUnit loads each test class from a file with the class name.

declare( strict_types=1 );

namespace AlderFinch\Theme\Tests;

use AlderFinch\Theme\Breadcrumb_Schema;
use AlderFinch\Theme\Business_Schema;
use AlderFinch\Theme\Faq_Schema;
use AlderFinch\Theme\Service_Schema;
use AlderFinch\Theme\Text;
use AlderFinch\Theme\Tiers;
use PHPUnit\Framework\TestCase;

/**
 * The JSON-LD nodes, built from plain arrays.
 */
final class Schema_Test extends TestCase {

	/**
	 * The business node carries the contact details search engines show.
	 */
	public function test_business(): void {
		$node = Business_Schema::build(
			'https://site.test/',
			'https://site.test/logo.png',
			'https://site.test/hero.webp',
			array(
				'low'  => 16000,
				'high' => 260000,
			)
		);

		$this->assertSame( 'HomeAndConstructionBusiness', $node['@type'] );
		$this->assertSame( 'https://site.test/#business', $node['@id'] );
		$this->assertSame( 'Alder & Finch Renovation', $node['name'] );
		$this->assertSame( '+12535550142', $node['telephone'] );
		$this->assertSame( 'hello@alderfinch.example', $node['email'] );
		$this->assertSame( '$16,000–$260,000', $node['priceRange'] );
		$this->assertSame(
			array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => '2104 N 30th St',
				'addressLocality' => 'Tacoma',
				'addressRegion'   => 'WA',
				'postalCode'      => '98403',
				'addressCountry'  => 'US',
			),
			$node['address']
		);
		$this->assertSame( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ), $node['openingHoursSpecification'][0]['dayOfWeek'] );
		$this->assertSame( '08:00', $node['openingHoursSpecification'][0]['opens'] );
		$this->assertSame( '17:00', $node['openingHoursSpecification'][0]['closes'] );
	}

	/**
	 * A service lists only valid tiers as offers, with the price span in a PriceSpecification.
	 */
	public function test_service_offers_valid_tiers_only(): void {
		$node = Service_Schema::build(
			'Kitchen remodels',
			'https://site.test/kitchen/#service-1',
			'https://site.test/kitchen/',
			'https://site.test/#business',
			array(
				array(
					'name'    => 'Refresh',
					'low'     => 18000,
					'high'    => 30000,
					'summary' => 'New fronts.',
				),
				array(
					'name' => 'Broken',
					'low'  => 30000,
					'high' => 100,
				),
			)
		);

		$this->assertNotNull( $node );
		$this->assertSame( 'Kitchen remodels', $node['serviceType'] );
		$this->assertSame( array( '@id' => 'https://site.test/#business' ), $node['provider'] );
		$this->assertNotEmpty( $node['areaServed'] );
		$this->assertCount( 1, $node['offers'] );
		$this->assertSame( 18000, $node['offers'][0]['priceSpecification']['minPrice'] );
		$this->assertSame( 30000, $node['offers'][0]['priceSpecification']['maxPrice'] );
		$this->assertSame( 'New fronts.', $node['offers'][0]['description'] );
	}

	/**
	 * Without a name or a valid tier there is no service node.
	 */
	public function test_service_needs_a_name_and_an_offer(): void {
		$tier = array(
			array(
				'name' => 'Refresh',
				'low'  => 1,
				'high' => 2,
			),
		);

		$this->assertNull( Service_Schema::build( '', 'id', 'url', 'business', $tier ) );
		$this->assertNull( Service_Schema::build( 'Kitchens', 'id', 'url', 'business', array() ) );
	}

	/**
	 * Tier blocks are found at any depth.
	 */
	public function test_finds_tier_blocks_inside_groups(): void {
		$blocks = parse_blocks( '<!-- wp:group --><div><!-- wp:alder-finch/price-tiers {"service":"Baths"} /--></div><!-- /wp:group --><!-- wp:alder-finch/price-tiers /-->' );

		$this->assertSame( array( array( 'service' => 'Baths' ), array() ), Service_Schema::find_tier_blocks( $blocks ) );
	}

	/**
	 * Tiers with a missing name, non-integer prices, zero or a falling range are dropped; text is trimmed.
	 */
	public function test_tier_validation(): void {
		$valid = Tiers::valid(
			array(
				array(
					'name'     => ' Remodel ',
					'low'      => 38000,
					'high'     => 38000,
					'features' => array( ' Cabinets ', '', 7 ),
					'featured' => 'yes',
				),
				array(
					'name' => '',
					'low'  => 1,
					'high' => 2,
				),
				array(
					'name' => 'Text price',
					'low'  => '18000',
					'high' => 30000,
				),
				array(
					'name' => 'Zero',
					'low'  => 0,
					'high' => 10,
				),
				array(
					'name' => 'Falling',
					'low'  => 10,
					'high' => 9,
				),
				'not a tier',
			)
		);

		$this->assertCount( 1, $valid );
		$this->assertSame( 'Remodel', $valid[0]['name'] );
		$this->assertSame( array( 'Cabinets' ), $valid[0]['features'] );
		$this->assertFalse( $valid[0]['featured'] );
	}

	/**
	 * Breadcrumbs number their items from 1, and the current page has no link.
	 */
	public function test_breadcrumbs(): void {
		$node = Breadcrumb_Schema::build(
			array(
				array(
					'name' => 'Home',
					'url'  => 'https://site.test/',
				),
				array(
					'name' => 'Page not found',
					'url'  => '',
				),
			)
		);

		$this->assertNotNull( $node );
		$this->assertSame( array( 1, 2 ), array_column( $node['itemListElement'], 'position' ) );
		$this->assertSame( 'https://site.test/', $node['itemListElement'][0]['item'] );
		$this->assertArrayNotHasKey( 'item', $node['itemListElement'][1] );
		$this->assertNull(
			Breadcrumb_Schema::build(
				array(
					array(
						'name' => 'Home',
						'url'  => '/',
					),
				)
			)
		);
	}

	/**
	 * FAQ answers become plain text; items missing either half are skipped.
	 */
	public function test_faq(): void {
		$node = Faq_Schema::build(
			array(
				array(
					'question' => 'Do you handle permits?',
					'answer'   => '<strong>Yes.</strong> Every&nbsp;one &amp; the inspections.',
				),
				array(
					'question' => 'Empty answer',
					'answer'   => '<p> </p>',
				),
				array( 'question' => 'No answer' ),
			)
		);

		$this->assertNotNull( $node );
		$this->assertSame( 'FAQPage', $node['@type'] );
		$this->assertCount( 1, $node['mainEntity'] );
		$this->assertSame( 'Yes. Every one & the inspections.', $node['mainEntity'][0]['acceptedAnswer']['text'] );
		$this->assertNull( Faq_Schema::build( array() ) );
	}

	/**
	 * Plain text drops tags, decodes entities and collapses every kind of space.
	 */
	public function test_plain_text(): void {
		$this->assertSame( 'Tiles & grout, done.', Text::plain( "<p>Tiles &amp;\n <em>grout</em>,&nbsp;done.</p>" ) );
	}
}
