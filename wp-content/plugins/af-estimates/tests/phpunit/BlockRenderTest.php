<?php
/**
 * What the estimate request block prints, and the markup the JS tests run against.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Labels;
use AlderFinch\Estimates\Request_Validator;
use AlderFinch\Estimates\Settings;

/**
 * Renders the block through WordPress, as a page would.
 *
 * The JS tests load `src/estimate-request/test/fixtures/*.html`. The golden tests below fail when those files no longer
 * match render.php; `AF_WRITE_FIXTURES=1 bin/composer test -- --filter BlockRenderTest` rewrites them.
 */
final class BlockRenderTest extends Test_Case {

	private const FIXTURES = __DIR__ . '/../../src/estimate-request/test/fixtures';

	private const TILE_PHOTO = '<!-- wp:image {"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="https://site/wp-content/uploads/tile.jpg" alt="A tiler pressing a white tile into place" width="800" height="600"/></figure><!-- /wp:image -->';

	/**
	 * The block is registered from build/, which only exists after a build.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'af-estimates/estimate-request' ) ) {
			$this->fail( 'The estimate block is not built. Run `npm run build:plugin` before the PHP tests.' );
		}

		wp_set_current_user( 0 );
		$this->set_permalink_structure( '/%postname%/' );
		$privacy_page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Privacy policy',
				'post_name'   => 'privacy-policy',
				'post_status' => 'publish',
			)
		);
		update_option( 'wp_page_for_privacy_policy', $privacy_page );
		update_option(
			Settings::OPTION,
			array_merge(
				(array) get_option( Settings::OPTION ),
				array(
					'phone'       => '(253) 555-0142',
					'booking_url' => home_url( '/about/#visit' ),
				)
			),
			false
		);
	}

	/**
	 * Renders the block with the given attributes and inner blocks.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $inner      Saved inner blocks.
	 */
	private static function render( array $attributes = array(), string $inner = '' ): string {
		$json = $attributes ? ' ' . wp_json_encode( $attributes ) : '';

		return do_blocks( '<!-- wp:af-estimates/estimate-request' . $json . ' -->' . $inner . '<!-- /wp:af-estimates/estimate-request -->' );
	}

	/**
	 * The full form as the estimate page holds it.
	 */
	private static function full_form(): string {
		return self::render( array( 'align' => 'wide' ), self::TILE_PHOTO );
	}

	/**
	 * The hero card as the home page holds it.
	 */
	private static function compact_form(): string {
		return self::render(
			array(
				'variant'         => 'compact',
				'estimatePageUrl' => 'https://site/get-an-estimate/',
				'projectTypes'    => array( 'kitchen', 'bathroom', 'basement', 'other' ),
				'selectedType'    => 'kitchen',
			)
		);
	}

	/**
	 * Output with the parts that change between runs made fixed: the site address, the visitor's nonce (a signed-out
	 * visitor gets none) and the per-page id counter.
	 *
	 * @param string $html Rendered block.
	 */
	private static function normalize( string $html ): string {
		$html = str_replace( array( 'http://example.org', 'http:\/\/example.org' ), array( 'https://site', 'https:\/\/site' ), $html );
		$html = (string) preg_replace( '/,&quot;nonce&quot;:&quot;[^&]*&quot;/', '', $html );
		$html = (string) preg_replace( '/af-estimate-\d+-/', 'af-estimate-1-', $html );

		return trim( $html ) . "\n";
	}

	/**
	 * Compares the output with a fixture file, or rewrites the file when asked to.
	 *
	 * @param string $file Fixture file name.
	 * @param string $html Rendered block.
	 */
	private function assert_fixture( string $file, string $html ): void {
		$path     = self::FIXTURES . '/' . $file;
		$expected = "<!-- Printed by render.php, written by tests/phpunit/BlockRenderTest.php. Do not edit by hand. -->\n" . self::normalize( $html );

		if ( getenv( 'AF_WRITE_FIXTURES' ) ) {
			file_put_contents( $path, $expected ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writes a test fixture on request.
		}

		$this->assertSame( $expected, (string) file_get_contents( $path ), $file . ' is out of date. Rewrite it with AF_WRITE_FIXTURES=1.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
	}

	/**
	 * The JS tests run against exactly what render.php prints for the estimate page.
	 */
	public function test_full_form_matches_the_js_fixture(): void {
		$this->assert_fixture( 'full-form.html', self::full_form() );
	}

	/**
	 * The JS tests run against exactly what render.php prints for the home page card.
	 */
	public function test_compact_form_matches_the_js_fixture(): void {
		$this->assert_fixture( 'compact-form.html', self::compact_form() );
	}

	/**
	 * A card on a service page asks no type question and sends the page's own type.
	 */
	public function test_one_type_card_matches_the_js_fixture(): void {
		$html = self::render(
			array(
				'variant'         => 'compact',
				'estimatePageUrl' => 'https://site/get-an-estimate/',
				'projectTypes'    => array( 'kitchen' ),
			)
		);

		$this->assertStringNotContainsString( '<fieldset', $html );
		$this->assertSame( 'kitchen', self::input_attribute( $html, 'project_type', 'value' ) );
		$this->assertSame( 'hidden', self::input_attribute( $html, 'project_type', 'type' ) );
		$this->assert_fixture( 'compact-one-type.html', $html );
	}

	/**
	 * The choices use the same words as the emails, the admin and the exports, and the browser checks the server's
	 * own lists and limits.
	 */
	public function test_choices_and_limits_come_from_the_plugin(): void {
		$html = self::full_form();

		foreach ( array( Labels::home_built(), Labels::start(), Labels::finish() ) as $labels ) {
			foreach ( $labels as $label ) {
				$this->assertStringContainsString( '>' . esc_html( $label ) . '<', $html );
			}
		}

		$processor = new \WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $processor->next_tag( array( 'class_name' => 'af-estimate--full' ) ) );
		$config = json_decode( (string) $processor->get_attribute( 'data-af-config' ), true );

		$this->assertIsArray( $config );
		$this->assertSame( array_keys( Labels::home_built() ), $config['homeBuilt'] );
		$this->assertSame( array_keys( Labels::start() ), $config['start'] );
		$this->assertSame( array_keys( Labels::finish() ), $config['finish'] );
		$this->assertSame( Request_Validator::MAX_NAME, $config['maxName'] );
		$this->assertSame( Request_Validator::MAX_PHONE, $config['maxPhone'] );
		$this->assertSame( Request_Validator::MIN_DESCRIPTION, $config['minDescription'] );
		$this->assertSame( Request_Validator::MAX_DESCRIPTION, $config['maxDescription'] );

		$this->assertSame( (string) Request_Validator::MAX_NAME, self::input_attribute( $html, 'name', 'maxlength' ) );
		$this->assertSame( (string) Request_Validator::MAX_PHONE, self::input_attribute( $html, 'phone', 'maxlength' ) );
	}

	/**
	 * An attribute of the first input with the given name.
	 *
	 * @param string $html      Rendered block.
	 * @param string $name      Input name.
	 * @param string $attribute Attribute to read.
	 */
	private static function input_attribute( string $html, string $name, string $attribute ): ?string {
		$processor = new \WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( 'input' ) ) {
			if ( $name === $processor->get_attribute( 'name' ) ) {
				$value = $processor->get_attribute( $attribute );

				return is_string( $value ) ? $value : null;
			}
		}

		return null;
	}

	/**
	 * A signed-in user's requests carry the REST nonce, which the cookie check needs.
	 */
	public function test_signed_in_users_get_a_nonce(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$processor = new \WP_HTML_Tag_Processor( self::full_form() );
		$processor->next_tag( array( 'class_name' => 'af-estimate--full' ) );
		$config = json_decode( (string) $processor->get_attribute( 'data-af-config' ), true );

		$this->assertIsArray( $config );
		$this->assertSame( wp_create_nonce( 'wp_rest' ), $config['nonce'] );
	}

	/**
	 * The page's own heading level is used, and the side column's headings follow it.
	 */
	public function test_heading_levels_follow_the_setting(): void {
		$html = self::render( array( 'headingLevel' => 2 ) );

		$this->assertMatchesRegularExpression( '#<h2 class="af-estimate__title"[^>]*>Tell us about the job</h2>#', $html );
		$this->assertMatchesRegularExpression( '#<h3 class="af-estimate__panel-title">#', $html );
		$this->assertStringNotContainsString( '<h1', $html );
	}

	/**
	 * Forgets every enqueued script and style, so each test sees only what its own render asked for.
	 */
	private static function reset_assets(): void {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Gives each test a fresh asset queue.
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Gives each test a fresh asset queue.
	}

	/**
	 * A page with only the hero card loads its few hundred bytes of script, deferred in the footer, and none of the
	 * full form's script, translations or styles.
	 */
	public function test_compact_card_loads_only_its_small_script(): void {
		self::reset_assets();
		self::compact_form();

		$this->assertTrue( wp_script_is( 'af-estimates-handoff', 'enqueued' ) );
		$this->assertSame( array(), wp_scripts()->registered['af-estimates-handoff']->deps );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'af-estimates-handoff', 'strategy' ) );
		$this->assertSame( 1, wp_scripts()->get_data( 'af-estimates-handoff', 'group' ) );
		$this->assertFalse( wp_script_is( 'af-estimates-form', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'af-estimates-form', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'wp-i18n', 'enqueued' ) );
	}

	/**
	 * The full form loads its script in the footer, with translations, and its stylesheet after the block's own.
	 */
	public function test_full_form_loads_its_script_and_styles(): void {
		self::reset_assets();
		self::full_form();

		$this->assertTrue( wp_script_is( 'af-estimates-form', 'enqueued' ) );
		$this->assertContains( 'wp-i18n', wp_scripts()->registered['af-estimates-form']->deps );
		$this->assertSame( 'af-estimates', wp_scripts()->registered['af-estimates-form']->textdomain );
		$this->assertSame( 1, wp_scripts()->get_data( 'af-estimates-form', 'group' ) );
		$this->assertTrue( wp_style_is( 'af-estimates-form', 'enqueued' ) );
		$this->assertSame( array( 'af-estimates-estimate-request-style' ), wp_styles()->registered['af-estimates-form']->deps );
		$this->assertFileExists( (string) wp_styles()->get_data( 'af-estimates-form', 'path' ) );
		$this->assertFalse( wp_script_is( 'af-estimates-handoff', 'enqueued' ) );
	}

	/**
	 * The hero card needs somewhere to send the visitor; without it, nothing is printed.
	 */
	public function test_compact_card_needs_the_estimate_page(): void {
		$this->assertSame( '', trim( self::render( array( 'variant' => 'compact' ) ) ) );
	}
}
