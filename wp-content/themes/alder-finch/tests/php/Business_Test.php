<?php
/**
 * Business details and the finished projects.
 *
 * @package AlderFinch
 */

// phpcs:disable WordPress.Files.FileName -- PHPUnit loads each test class from a file with the class name.

declare( strict_types=1 );

namespace AlderFinch\Theme\Tests;

use AlderFinch\Theme\Business;
use AlderFinch\Theme\Projects;
use PHPUnit\Framework\TestCase;

/**
 * One place for the company's details, one for its finished jobs.
 */
final class Business_Test extends TestCase {

	/**
	 * The approved details, and the forms derived from them.
	 */
	public function test_details(): void {
		$this->assertSame( 'Alder & Finch Renovation', Business::name() );
		$this->assertSame( '(253) 555-0142', Business::phone() );
		$this->assertSame( '+12535550142', Business::phone_e164() );
		$this->assertSame( 'tel:+12535550142', Business::phone_href() );
		$this->assertSame( '2104 N 30th St, Tacoma, WA 98403', Business::address_line() );
		$this->assertSame( 'Sam Ortega', Business::project_lead() );
		$this->assertSame( "Mon–Fri 8\u{00A0}am–5\u{00A0}pm", Business::hours_label() );
		$this->assertSame( "weekdays 8\u{00A0}am to 5\u{00A0}pm", Business::hours_sentence() );
		$this->assertStringEndsWith( '/about/#visit', Business::visit_url() );
	}

	/**
	 * Code that applies the filter to an empty array, as the estimates plugin does for details its owner left
	 * empty, gets the theme's details; a later callback still wins.
	 */
	public function test_filter_starts_from_the_theme_details(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant holds alder_finch_business_details.
		$details = apply_filters( Business::FILTER, array() );
		$this->assertIsArray( $details );
		$this->assertSame( '(253) 555-0142', $details['phone'] );
		$this->assertSame( 'Alder & Finch Renovation', $details['name'] );
		$this->assertSame( 'hello@alderfinch.example', $details['email'] );

		$filter = static fn( array $details ): array => array_merge( $details, array( 'phone' => '(206) 555-0199' ) );
		add_filter( Business::FILTER, $filter );

		try {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- As above.
			$changed = apply_filters( Business::FILTER, array() );
			$this->assertIsArray( $changed );
			$this->assertSame( '(206) 555-0199', $changed['phone'] );
			$this->assertSame( 'Alder & Finch Renovation', $changed['name'] );
		} finally {
			remove_filter( Business::FILTER, $filter );
		}
	}

	/**
	 * The estimates plugin, which reads the filter with nothing to start from, shows the theme's phone and email.
	 */
	public function test_estimates_plugin_reads_the_theme_details(): void {
		$this->assertSame( '(253) 555-0142', \AlderFinch\Estimates\Settings::business_detail( 'phone' ) );
		$this->assertSame( 'hello@alderfinch.example', \AlderFinch\Estimates\Settings::business_detail( 'email' ) );
	}

	/**
	 * A site changes its details with the filter; a value of the wrong type keeps the default.
	 */
	public function test_filter(): void {
		$filter = static fn( array $details ): array => array_merge(
			$details,
			array(
				'phone'  => '(206) 555-0199',
				'opens'  => '07:30',
				'closes' => 17,
			)
		);
		add_filter( Business::FILTER, $filter );

		try {
			$this->assertSame( '(206) 555-0199', Business::phone() );
			$this->assertSame( 'tel:+12065550199', Business::phone_href() );
			$this->assertSame( "Mon–Fri 7:30\u{00A0}am–5\u{00A0}pm", Business::hours_label() );
		} finally {
			remove_filter( Business::FILTER, $filter );
		}

		$this->assertSame( '(253) 555-0142', Business::phone() );
	}

	/**
	 * Every project has a photo in the theme and a price range that rises.
	 */
	public function test_projects(): void {
		foreach ( Projects::all() as $key => $project ) {
			$this->assertSame( $key, $project['image'] );
			$this->assertNotEmpty( glob( get_theme_file_path( 'assets/images/' . $key . '-*.webp' ) ), $key );
			$this->assertGreaterThan( $project['low'], $project['high'], $key );
		}

		$this->assertNull( Projects::find( 'reno' ) );
	}

	/**
	 * Gallery items show the price on Our work and the tier on service pages.
	 */
	public function test_gallery_items(): void {
		$this->assertSame( 'Kitchen · 7 weeks · $40k–$60k', Projects::gallery_item( 'rustic' )['meta'] ?? null );
		$this->assertSame( 'Remodel · 7 weeks', Projects::gallery_item( 'rustic', 'tier' )['meta'] ?? null );
		$this->assertSame( array( 'vanity', 'bath' ), array_column( Projects::gallery_items( array( 'vanity', 'unknown', 'bath' ) ), 'image' ) );
	}
}
