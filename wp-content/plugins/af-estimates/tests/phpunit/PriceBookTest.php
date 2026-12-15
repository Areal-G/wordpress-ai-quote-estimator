<?php
/**
 * The price book: item rules, CSV and the admin page.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Admin\Price_Book_Page;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Pricing\Price_Book;
use AlderFinch\Estimates\Pricing\Price_Book_Csv;
use AlderFinch\Estimates\Pricing\Price_Book_Validator;

/**
 * Items are checked field by field, CSV imports are all or nothing, and only admins with a valid nonce change
 * anything.
 */
final class PriceBookTest extends Test_Case {

	/**
	 * A valid item, with changes.
	 *
	 * @param array<string, mixed> $changes Fields to change.
	 * @return array<string, mixed>
	 */
	private static function item( array $changes = array() ): array {
		return array_merge(
			array(
				'key'          => 'tile.niche',
				'label'        => 'Shower niche',
				'unit'         => 'each',
				'low'          => '250',
				'high'         => '450',
				'used_for'     => array( 'bathroom' ),
				'max_quantity' => '2',
			),
			$changes
		);
	}

	/**
	 * The validator for the bundled project types.
	 */
	private static function validator(): Price_Book_Validator {
		return new Price_Book_Validator( array_keys( Price_Book::bundled()->project_types() ) );
	}

	public function test_the_bundled_price_book_is_valid_and_seeded(): void {
		$book = Price_Book::load();

		$this->assertSame( Price_Book::bundled()->to_array(), $book->to_array() );
		$this->assertSame( 12, $book->management_percent() );
		$this->assertSame( 100, $book->round_to() );
		$this->assertContains( 'demolition.kitchen', $book->keys() );
	}

	public function test_tiers_are_stored_as_named_fields_with_a_format_version(): void {
		$stored = Price_Book::bundled()->to_array();

		$this->assertSame( Price_Book::FORMAT, $stored['format'] );
		$this->assertSame(
			array(
				'label' => 'Refresh',
				'low'   => 18000,
				'high'  => 30000,
			),
			$stored['project_types']['kitchen']['tiers'][0]
		);
	}

	public function test_a_version_1_book_with_list_tiers_is_still_read(): void {
		$stored = Price_Book::bundled()->to_array();

		unset( $stored['format'] );
		$stored['project_types']['kitchen']['tiers'] = array( array( 'Refresh', 19000, 31000 ) );

		$book = Price_Book::from_array( $stored );

		$this->assertNotNull( $book );
		$this->assertSame(
			array(
				array(
					'label' => 'Refresh',
					'low'   => 19000,
					'high'  => 31000,
				),
			),
			$book->tiers( 'kitchen' )
		);
	}

	/**
	 * Stored books that can't be used as they are.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function unusable_book_provider(): array {
		return array(
			'another currency' => array( array( 'currency' => 'CAD' ) ),
			'tier low > high'  => array( array( 'tier' => array( 'Refresh', 30000, 18000 ) ) ),
			'tier no label'    => array(
				array(
					'tier' => array(
						'label' => ' ',
						'low'   => 1,
						'high'  => 2,
					),
				),
			),
			'tier text price'  => array(
				array(
					'tier' => array(
						'label' => 'Refresh',
						'low'   => 'cheap',
						'high'  => 2,
					),
				),
			),
			'tier two values'  => array( array( 'tier' => array( 'Refresh', 18000 ) ) ),
		);
	}

	/**
	 * A wrong currency or tier makes the whole book unusable rather than being dropped quietly, so the owner is
	 * told and the last good book is used.
	 *
	 * @dataProvider unusable_book_provider
	 *
	 * @param array<string, mixed> $change What is wrong.
	 */
	public function test_a_wrong_currency_or_tier_makes_the_book_unusable( array $change ): void {
		$stored = Price_Book::bundled()->to_array();

		if ( isset( $change['currency'] ) ) {
			$stored['currency'] = $change['currency'];
		} else {
			$stored['project_types']['kitchen']['tiers'][1] = $change['tier'];
		}

		$this->assertNull( Price_Book::from_array( $stored ) );
	}

	public function test_a_broken_saved_book_falls_back_to_the_last_good_one_and_says_so(): void {
		$book = Price_Book::load()->with_totals( 15, 500 );
		$book->save();
		$this->assertFalse( Price_Book::is_damaged() );

		update_option( Price_Book::OPTION, array( 'items' => 'broken' ) );

		$this->assertTrue( Price_Book::is_damaged() );
		$this->assertSame( 15, Price_Book::load()->management_percent(), 'The last good book, not the bundled one.' );
		$this->assertSame( array( 'items' => 'broken' ), get_option( Price_Book::OPTION ), 'The broken book is kept for the owner to see.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		( new \AlderFinch\Estimates\Admin\Admin( Plugin::instance() ) )->price_book_notice();
		$notice = (string) ob_get_clean();

		$this->assertStringContainsString( 'The saved price book can’t be read.', $notice );
		$this->assertStringContainsString( 'last price book that was saved without problems', $notice );
	}

	public function test_without_a_good_copy_the_bundled_book_is_used_and_the_notice_says_so(): void {
		delete_option( Price_Book::LAST_VALID_OPTION );
		update_option( Price_Book::OPTION, array( 'items' => 'broken' ) );

		$this->assertTrue( Price_Book::is_damaged() );
		$this->assertSame( Price_Book::bundled()->keys(), Price_Book::load()->keys() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		( new \AlderFinch\Estimates\Admin\Admin( Plugin::instance() ) )->price_book_notice();
		$this->assertStringContainsString( 'came with the plugin', (string) ob_get_clean() );
	}

	public function test_a_readable_book_shows_no_notice(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		( new \AlderFinch\Estimates\Admin\Admin( Plugin::instance() ) )->price_book_notice();

		$this->assertSame( '', (string) ob_get_clean() );
	}

	public function test_the_book_is_read_once_per_request_until_it_changes(): void {
		$reads   = 0;
		$counter = static function ( mixed $value ) use ( &$reads ): mixed {
			++$reads;
			return $value;
		};
		Price_Book::flush();
		add_filter( 'option_' . Price_Book::OPTION, $counter );

		Price_Book::load();
		Price_Book::load();
		Plugin::instance()->price_book();
		$this->assertSame( 1, $reads );

		// update_option() reads the old value itself; only the plugin's own reads count here.
		remove_filter( 'option_' . Price_Book::OPTION, $counter );
		Price_Book::load()->with_totals( 20, 100 )->save();
		add_filter( 'option_' . Price_Book::OPTION, $counter );

		$this->assertSame( 20, Price_Book::load()->management_percent() );
		$this->assertSame( 2, $reads );

		remove_filter( 'option_' . Price_Book::OPTION, $counter );
	}

	public function test_a_valid_item_passes(): void {
		$result = self::validator()->validate_item( self::item() );

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame(
			array(
				'key'          => 'tile.niche',
				'label'        => 'Shower niche',
				'unit'         => 'each',
				'low'          => 250,
				'high'         => 450,
				'used_for'     => array( 'bathroom' ),
				'max_quantity' => 2,
			),
			$result['item']
		);
	}

	/**
	 * Items that break one rule each.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public function invalid_item_provider(): array {
		return array(
			'key with capitals'    => array( array( 'key' => 'Tile.Niche' ), 'key' ),
			'key with spaces'      => array( array( 'key' => 'tile niche' ), 'key' ),
			'key starting digit'   => array( array( 'key' => '1tile' ), 'key' ),
			'key too long'         => array( array( 'key' => str_repeat( 'a', 41 ) ), 'key' ),
			'empty label'          => array( array( 'label' => '  ' ), 'label' ),
			'unknown unit'         => array( array( 'unit' => 'hour' ), 'unit' ),
			'zero low'             => array( array( 'low' => '0' ), 'low' ),
			'negative high'        => array( array( 'high' => '-5' ), 'high' ),
			'decimal low'          => array( array( 'low' => '12.50' ), 'low' ),
			'low above high'       => array(
				array(
					'low'  => '500',
					'high' => '450',
				),
				'low',
			),
			'no project types'     => array( array( 'used_for' => array() ), 'used_for' ),
			'unknown project type' => array( array( 'used_for' => array( 'roofing' ) ), 'used_for' ),
			'zero max quantity'    => array( array( 'max_quantity' => '0' ), 'max_quantity' ),
		);
	}

	/**
	 * Each rule puts its message on its own field.
	 *
	 * @dataProvider invalid_item_provider
	 *
	 * @param array<string, mixed> $changes Changes that break the item.
	 * @param string               $field   Field that gets the message.
	 */
	public function test_invalid_items_are_refused( array $changes, string $field ): void {
		$result = self::validator()->validate_item( self::item( $changes ) );

		$this->assertNull( $result['item'] );
		$this->assertSame( array( $field ), array_keys( $result['errors'] ) );
	}

	public function test_low_above_high_mentions_the_high_price(): void {
		$result = self::validator()->validate_item(
			self::item(
				array(
					'low'  => '500',
					'high' => '450',
				)
			)
		);

		$this->assertStringContainsString( 'high', $result['errors']['low'] );
	}

	public function test_keys_must_be_unique(): void {
		$result = self::validator()->validate_item( self::item( array( 'key' => 'demolition.kitchen' ) ), Price_Book::bundled()->keys() );

		$this->assertArrayHasKey( 'key', $result['errors'] );
	}

	public function test_used_for_accepts_pipe_separated_text_in_book_order(): void {
		$result = self::validator()->validate_item( self::item( array( 'used_for' => 'bathroom|kitchen' ) ) );

		$this->assertSame( array( 'kitchen', 'bathroom' ), $result['item']['used_for'] ?? null );
	}

	public function test_csv_export_and_import_round_trip(): void {
		$csv    = ( new Price_Book_Csv() )->export( Price_Book::bundled() );
		$result = ( new Price_Book_Csv() )->parse( $csv, array_keys( Price_Book::bundled()->project_types() ) );

		$this->assertStringStartsWith( "key,label,unit,low,high,used_for,max_quantity\r\n", $csv );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( array_values( Price_Book::bundled()->items() ), $result['items'] );
	}

	public function test_csv_export_protects_spreadsheets_from_formulas(): void {
		$book = Price_Book::bundled()->with_items(
			array(
				array(
					'key'          => 'demolition.kitchen',
					'label'        => '=HYPERLINK("http://evil.example")',
					'unit'         => 'each',
					'low'          => 1,
					'high'         => 2,
					'used_for'     => array( 'kitchen' ),
					'max_quantity' => 1,
				),
			)
		);
		$csv  = ( new Price_Book_Csv() )->export( $book );

		$this->assertStringContainsString( "\"'=HYPERLINK(\"\"http://evil.example\"\")\"", $csv );
		$this->assertSame( '=HYPERLINK("http://evil.example")', ( new Price_Book_Csv() )->parse( $csv, array( 'kitchen' ) )['items'][0]['label'] ?? null );
	}

	public function test_csv_import_lists_every_bad_row_and_saves_nothing(): void {
		$csv    = "key,label,unit,low,high,used_for,max_quantity\n"
			. "tile.niche,Shower niche,each,250,450,bathroom,2\n"
			. "Bad Key,Thing,each,1,2,kitchen,1\n"
			. "tile.niche,Duplicate,each,1,2,kitchen,1\n"
			. "floor.cork,Cork floor,sq_ft,900,12,kitchen,300\n"
			. "too,few,columns\n";
		$result = ( new Price_Book_Csv() )->parse( $csv, array_keys( Price_Book::bundled()->project_types() ) );

		$this->assertSame( array(), $result['items'] );
		$this->assertCount( 4, $result['errors'] );
		$this->assertStringStartsWith( 'Row 3: ', $result['errors'][0] );
		$this->assertStringStartsWith( 'Row 4: ', $result['errors'][1] );
		$this->assertStringStartsWith( 'Row 5: ', $result['errors'][2] );
		$this->assertStringStartsWith( 'Row 6: ', $result['errors'][3] );
	}

	public function test_csv_import_needs_the_header_and_some_rows(): void {
		$parser = new Price_Book_Csv();

		$this->assertStringStartsWith( 'Row 1: ', $parser->parse( "a,b,c\n", array( 'kitchen' ) )['errors'][0] );
		$this->assertNotEmpty( $parser->parse( "key,label,unit,low,high,used_for,max_quantity\n", array( 'kitchen' ) )['errors'] );
		$this->assertNotEmpty( $parser->parse( '', array( 'kitchen' ) )['errors'] );
	}

	public function test_the_page_imports_a_valid_file_and_keeps_the_book_on_errors(): void {
		$this->log_in();
		$page = new Price_Book_Page( Plugin::instance() );

		$this->assertFalse( $page->import( "key,label,unit,low,high,used_for,max_quantity\nBad Key,Thing,each,1,2,kitchen,1\n" ) );
		$this->assertSame( array( 'Row 2: Use a key of lower-case letters, digits and dots, such as tile.floor.' ), $page->import_errors() );
		$this->assertSame( Price_Book::bundled()->keys(), Price_Book::load()->keys() );

		$this->assertTrue( $page->import( "key,label,unit,low,high,used_for,max_quantity\ntile.niche,Shower niche,each,250,450,bathroom,2\n" ) );
		$this->assertSame( array( 'tile.niche' ), Price_Book::load()->keys() );
	}

	public function test_adding_an_item(): void {
		$this->log_in();
		$this->post( Price_Book_Page::SAVE_ITEM, self::item( array( 'original_key' => '' ) ) );

		$location = $this->run_handler( array( new Price_Book_Page( Plugin::instance() ), 'save_item' ) );

		$this->assertStringContainsString( 'page=af-estimates-price-book', $location );
		$this->assertSame( 450, Price_Book::load()->item( 'tile.niche' )['high'] ?? null );
	}

	public function test_editing_an_item_can_change_its_key(): void {
		$this->log_in();
		$this->post(
			Price_Book_Page::SAVE_ITEM,
			array(
				'original_key' => 'asbestos.test',
				'key'          => 'asbestos.survey',
				'label'        => 'Asbestos survey',
				'unit'         => 'each',
				'low'          => '400',
				'high'         => '700',
				'used_for'     => array( 'kitchen', 'bathroom' ),
				'max_quantity' => '1',
			)
		);

		$this->run_handler( array( new Price_Book_Page( Plugin::instance() ), 'save_item' ) );

		$book = Price_Book::load();
		$this->assertNull( $book->item( 'asbestos.test' ) );
		$this->assertSame( 700, $book->item( 'asbestos.survey' )['high'] ?? null );
		$this->assertCount( count( Price_Book::bundled()->keys() ), $book->keys() );
	}

	public function test_a_wrong_item_is_shown_again_with_the_low_field_marked(): void {
		$this->log_in();
		$this->post(
			Price_Book_Page::SAVE_ITEM,
			self::item(
				array(
					'original_key' => '',
					'low'          => '900',
					'high'         => '100',
				)
			)
		);

		$location = $this->run_handler( array( new Price_Book_Page( Plugin::instance() ), 'save_item' ) );
		$this->assertStringContainsString( 'page=af-estimates-price-book&edit=new', $location, 'Back to the form, not a page drawn by the POST.' );

		$page = new Price_Book_Page( Plugin::instance() );
		$page->load();

		$this->assertSame( array( 'low' ), array_keys( $page->errors() ) );
		$this->assertNull( Price_Book::load()->item( 'tile.niche' ) );

		ob_start();
		$page->render();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '/id="af-item-low"[^>]*aria-invalid="true"[^>]*aria-describedby="af-error-low"/', $html );
		$this->assertStringContainsString( 'id="af-error-low"', $html );
		$this->assertStringContainsString( 'value="900"', $html );
		$this->assertStringContainsString( 'Save item', $html );
	}

	public function test_deleting_an_item(): void {
		$this->log_in();
		$this->post( Price_Book_Page::DELETE_ITEM, array( 'key' => 'asbestos.test' ) );

		$this->run_handler( array( new Price_Book_Page( Plugin::instance() ), 'delete_item' ) );

		$this->assertNull( Price_Book::load()->item( 'asbestos.test' ) );
	}

	public function test_saving_totals(): void {
		$this->log_in();
		$this->post(
			Price_Book_Page::SAVE_TOTALS,
			array(
				'management_percent' => '15',
				'round_to'           => '500',
			)
		);

		$this->run_handler( array( new Price_Book_Page( Plugin::instance() ), 'save_totals' ) );

		$this->assertSame( 15, Price_Book::load()->management_percent() );
		$this->assertSame( 500, Price_Book::load()->round_to() );
	}

	public function test_wrong_totals_are_refused(): void {
		$this->log_in();
		$this->post(
			Price_Book_Page::SAVE_TOTALS,
			array(
				'management_percent' => '80',
				'round_to'           => '7',
			)
		);

		$this->run_handler( array( new Price_Book_Page( Plugin::instance() ), 'save_totals' ) );

		$page = new Price_Book_Page( Plugin::instance() );
		$page->load();

		$this->assertSame( array( 'management_percent', 'round_to' ), array_keys( $page->errors() ) );
		$this->assertSame( 12, Price_Book::load()->management_percent() );

		$again = new Price_Book_Page( Plugin::instance() );
		$again->load();
		$this->assertSame( array(), $again->errors(), 'The messages are shown once.' );
	}

	public function test_the_list_shows_keys_and_edit_links(): void {
		$this->log_in();

		ob_start();
		( new Price_Book_Page( Plugin::instance() ) )->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<th scope="col">Key</th>', $html );
		$this->assertStringContainsString( '<code>demolition.kitchen</code>', $html );
		$this->assertStringContainsString( 'edit=demolition.kitchen', $html );
		$this->assertStringContainsString( 'Add item', $html );
		$this->assertStringNotContainsString( 'delete=', $html, 'Delete is on the edit screen, not on every row.' );
	}

	public function test_the_edit_screen_offers_delete_and_new_items_do_not(): void {
		$this->log_in();

		$_GET = array( 'edit' => 'demolition.kitchen' );
		ob_start();
		( new Price_Book_Page( Plugin::instance() ) )->render();
		$edit = (string) ob_get_clean();

		$_GET = array( 'edit' => 'new' );
		ob_start();
		( new Price_Book_Page( Plugin::instance() ) )->render();
		$new = (string) ob_get_clean();

		$this->assertStringContainsString( 'delete=demolition.kitchen', $edit );
		$this->assertStringContainsString( 'Delete item', $edit );
		$this->assertStringNotContainsString( 'Delete item', $new );
	}

	public function test_an_item_for_every_project_type_says_all(): void {
		$types = Price_Book::load()->project_types();

		$this->assertSame( 'All', Price_Book_Page::used_for_text( array_keys( $types ), $types ) );
		$this->assertSame( $types['kitchen'] . ', ' . $types['bathroom'], Price_Book_Page::used_for_text( array( 'kitchen', 'bathroom' ), $types ) );
	}

	public function test_the_forms_post_to_admin_post(): void {
		$this->log_in();

		ob_start();
		( new Price_Book_Page( Plugin::instance() ) )->render();
		$html = (string) ob_get_clean();

		$this->assertSame( 2, substr_count( $html, 'action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' ) );
		$this->assertStringContainsString( 'name="action" value="' . Price_Book_Page::SAVE_TOTALS . '"', $html );
		$this->assertStringContainsString( 'name="action" value="' . Price_Book_Page::IMPORT_CSV . '"', $html );
		( new Price_Book_Page( Plugin::instance() ) )->register();
		$this->assertTrue( has_action( 'admin_post_' . Price_Book_Page::SAVE_ITEM ) );
	}

	public function test_a_price_book_change_needs_a_post(): void {
		$this->log_in();
		$this->post( Price_Book_Page::DELETE_ITEM, array( 'key' => 'asbestos.test' ) );
		$_SERVER['REQUEST_METHOD'] = 'GET';

		try {
			( new Price_Book_Page( Plugin::instance() ) )->delete_item();
			$this->fail( 'A GET request deleted an item.' );
		} catch ( \WPDieException $die ) {
			$this->assertNotNull( Price_Book::load()->item( 'asbestos.test' ) );
		}
	}
}
