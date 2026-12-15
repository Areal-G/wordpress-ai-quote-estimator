<?php
/**
 * The admin screens and their handlers.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Admin\Admin;
use AlderFinch\Estimates\Admin\Lead_Actions;
use AlderFinch\Estimates\Admin\Lead_Page;
use AlderFinch\Estimates\Admin\Lead_Stats;
use AlderFinch\Estimates\Admin\Leads_List_Table;
use AlderFinch\Estimates\Admin\Leads_Page;
use AlderFinch\Estimates\Admin\Notices;
use AlderFinch\Estimates\Admin\Price_Book_Page;
use AlderFinch\Estimates\Admin\Settings_Page;
use AlderFinch\Estimates\Data\Event_Repository;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Estimate_Presenter;
use AlderFinch\Estimates\Ai\Models;
use AlderFinch\Estimates\Ai\Output_Validator;
use AlderFinch\Estimates\Http\Webhook_Dispatcher;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Pricing\Price_Book;

/**
 * Every admin action checks the capability and its nonce; the list filters and counts, and the lead page shows
 * what the owner needs.
 */
final class AdminTest extends Test_Case {

	/**
	 * Every handler, with its nonce action, whether that nonce is tied to the lead, and the object that runs it.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3?: bool}>
	 */
	public function handler_provider(): array {
		return array(
			'save lead'       => array( Lead_Actions::class, 'save', Lead_Actions::SAVE, true ),
			'mark contacted'  => array( Lead_Actions::class, 'mark_contacted', Lead_Actions::CONTACTED, true ),
			'queue resend'    => array( Lead_Actions::class, 'queue_resend', Lead_Actions::QUEUE_RESEND, true ),
			'resend now'      => array( Lead_Actions::class, 'resend_now', Lead_Actions::RESEND_NOW, true ),
			'delete lead'     => array( Lead_Actions::class, 'delete', Lead_Actions::DELETE, true ),
			'export leads'    => array( Lead_Actions::class, 'export_csv', Lead_Actions::EXPORT_CSV ),
			'export person'   => array( Lead_Actions::class, 'export_person', Lead_Actions::EXPORT_DATA, true ),
			'test lead'       => array( Settings_Page::class, 'send_test_lead', Settings_Page::TEST_LEAD ),
			'save item'       => array( Price_Book_Page::class, 'save_item', Price_Book_Page::SAVE_ITEM ),
			'delete item'     => array( Price_Book_Page::class, 'delete_item', Price_Book_Page::DELETE_ITEM ),
			'save totals'     => array( Price_Book_Page::class, 'save_totals', Price_Book_Page::SAVE_TOTALS ),
			'import csv'      => array( Price_Book_Page::class, 'import_csv', Price_Book_Page::IMPORT_CSV ),
			'export csv'      => array( Price_Book_Page::class, 'export_csv', Price_Book_Page::EXPORT_CSV ),
			'bulk lead edits' => array( Leads_Page::class, 'load', Leads_Page::BULK_NONCE ),
		);
	}

	/**
	 * Runs a handler for a lead and expects it to stop with wp_die().
	 *
	 * @param string $handler_class Handler class.
	 * @param string $method        Method.
	 * @param string $nonce         Nonce action.
	 * @param bool   $bound         Whether the nonce is tied to the lead.
	 * @param string $suffix        Added to the nonce action, to send a wrong nonce.
	 */
	private function expect_die( string $handler_class, string $method, string $nonce, bool $bound, string $suffix = '' ): void {
		$lead = $this->make_lead();

		$this->post(
			( $bound ? Lead_Actions::nonce_action( $nonce, $lead['id'] ) : $nonce ) . $suffix,
			self::price_item() + array(
				'lead'   => (string) $lead['id'],
				'action' => 'mark_contacted',
				'status' => 'won',
			)
		);

		try {
			( new $handler_class( Plugin::instance() ) )->$method();
		} catch ( \WPDieException $die ) {
			$this->assertSame( 'new', ( new Lead_Repository() )->find( $lead['id'] )['status'] ?? null, 'Nothing changed.' );
			$this->assertSame( Price_Book::bundled()->keys(), Price_Book::load()->keys(), 'Nothing changed.' );
			return;
		}

		$this->fail( 'The handler did not stop.' );
	}

	/**
	 * A user without the capability is stopped, even with a valid nonce.
	 *
	 * @dataProvider handler_provider
	 *
	 * @param string $handler_class Handler class.
	 * @param string $method Method.
	 * @param string $nonce  Nonce action.
	 * @param bool   $bound  Whether the nonce is tied to the lead.
	 */
	public function test_handlers_need_the_capability( string $handler_class, string $method, string $nonce, bool $bound = false ): void {
		$this->log_in( 'editor' );

		$this->expect_die( $handler_class, $method, $nonce, $bound );
	}

	/**
	 * An admin without the right nonce is stopped.
	 *
	 * @dataProvider handler_provider
	 *
	 * @param string $handler_class Handler class.
	 * @param string $method Method.
	 * @param string $nonce  Nonce action.
	 * @param bool   $bound  Whether the nonce is tied to the lead.
	 */
	public function test_handlers_need_their_nonce( string $handler_class, string $method, string $nonce, bool $bound = false ): void {
		$this->log_in();

		$this->expect_die( $handler_class, $method, $nonce, $bound, '_other' );
	}

	/**
	 * Fields of a valid new price book item.
	 *
	 * @return array<string, mixed>
	 */
	private static function price_item(): array {
		return array(
			'original_key'       => '',
			'key'                => 'tile.niche',
			'label'              => 'Shower niche',
			'unit'               => 'each',
			'low'                => '250',
			'high'               => '450',
			'used_for'           => array( 'bathroom' ),
			'max_quantity'       => '2',
			'management_percent' => '20',
			'round_to'           => '10',
		);
	}

	public function test_pages_need_the_capability(): void {
		$this->log_in( 'editor' );

		foreach ( array( Leads_Page::class, Settings_Page::class, Price_Book_Page::class ) as $class ) {
			try {
				( new $class( Plugin::instance() ) )->render();
				$this->fail( $class . ' rendered for an editor.' );
			} catch ( \WPDieException $die ) {
				$this->assertStringContainsString( 'not allowed', $die->getMessage() );
			}
		}
	}

	public function test_saving_status_and_notes(): void {
		$this->log_in();
		$lead = $this->make_lead();
		$this->post(
			Lead_Actions::nonce_action( Lead_Actions::SAVE, $lead['id'] ),
			array(
				'lead'   => (string) $lead['id'],
				'status' => 'contacted',
				'notes'  => "Called Monday.\n<script>x</script>Visit on Thursday.",
			)
		);

		$location = $this->run_handler( array( new Lead_Actions( Plugin::instance() ), 'save' ) );
		$saved    = ( new Lead_Repository() )->find( $lead['id'] );
		$events   = ( new Event_Repository() )->for_lead( $lead['id'], 'status_change' );

		$this->assertStringContainsString( 'page=af-estimates&lead=' . $lead['id'], $location );
		$this->assertSame( 'contacted', $saved['status'] ?? null );
		$this->assertSame( "Called Monday.\nVisit on Thursday.", $saved['notes'] ?? null );
		$this->assertCount( 1, $events );
		$this->assertSame( 'new', $events[0]['data']['from'] );

		ob_start();
		Notices::render();
		$this->assertStringContainsString( 'saved', (string) ob_get_clean() );
	}

	public function test_an_unknown_status_is_refused(): void {
		$this->log_in();
		$lead = $this->make_lead();
		$this->post(
			Lead_Actions::nonce_action( Lead_Actions::SAVE, $lead['id'] ),
			array(
				'lead'   => (string) $lead['id'],
				'status' => 'archived',
			)
		);

		$this->run_handler( array( new Lead_Actions( Plugin::instance() ), 'save' ) );

		$this->assertSame( 'new', ( new Lead_Repository() )->find( $lead['id'] )['status'] ?? null );
	}

	public function test_mark_contacted_and_delete(): void {
		$this->log_in();
		$lead = $this->make_lead();

		$this->post( Lead_Actions::nonce_action( Lead_Actions::CONTACTED, $lead['id'] ), array( 'lead' => (string) $lead['id'] ) );
		$this->run_handler( array( new Lead_Actions( Plugin::instance() ), 'mark_contacted' ) );
		$this->assertSame( 'contacted', ( new Lead_Repository() )->find( $lead['id'] )['status'] ?? null );

		$this->post( Lead_Actions::nonce_action( Lead_Actions::DELETE, $lead['id'] ), array( 'lead' => (string) $lead['id'] ) );
		$this->run_handler( array( new Lead_Actions( Plugin::instance() ), 'delete' ) );
		$this->assertNull( ( new Lead_Repository() )->find( $lead['id'] ) );
		$this->assertSame( array(), ( new Event_Repository() )->for_lead( $lead['id'] ) );
	}

	public function test_resend_now_adds_an_attempt(): void {
		$this->log_in();
		$lead = $this->make_lead( array( 'webhook_status' => 'failed' ) );
		$this->post( Lead_Actions::nonce_action( Lead_Actions::RESEND_NOW, $lead['id'] ), array( 'lead' => (string) $lead['id'] ) );

		$this->run_handler( array( new Lead_Actions( Plugin::instance() ), 'resend_now' ) );

		$this->assertCount( 1, $this->webhook_calls );
		$this->assertSame( 'delivered', ( new Lead_Repository() )->find( $lead['id'] )['webhook_status'] ?? null );

		ob_start();
		Notices::render();
		$this->assertStringContainsString( '202 Accepted', (string) ob_get_clean() );
	}

	public function test_the_test_lead_notice_reports_status_and_time(): void {
		$this->log_in();
		$this->post( Settings_Page::TEST_LEAD );

		$location = $this->run_handler( array( new Settings_Page( Plugin::instance() ), 'send_test_lead' ) );

		ob_start();
		Notices::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'page=af-estimates-settings', $location );
		$this->assertMatchesRegularExpression( '/Test lead sent\. The webhook answered <strong>202 Accepted<\/strong> in \d+ ms\./', $html );
	}

	public function test_a_refused_test_lead_is_an_error_notice(): void {
		$this->log_in();
		$this->webhook_answer = self::http_answer( 500, 'Internal Server Error' );
		$this->post( Settings_Page::TEST_LEAD );

		$this->run_handler( array( new Settings_Page( Plugin::instance() ), 'send_test_lead' ) );

		ob_start();
		Notices::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( '500 Internal Server Error', $html );
	}

	public function test_bulk_actions(): void {
		$this->log_in();
		$first  = $this->make_lead();
		$second = $this->make_lead( array( 'name' => 'Priya Natarajan' ) );
		$this->post(
			Leads_Page::BULK_NONCE,
			array(
				'action' => 'mark_contacted',
				'lead'   => array( (string) $first['id'], (string) $second['id'] ),
			)
		);

		$this->run_handler( array( new Leads_Page( Plugin::instance() ), 'load' ) );

		$this->assertSame( 'contacted', ( new Lead_Repository() )->find( $first['id'] )['status'] ?? null );
		$this->assertSame( 'contacted', ( new Lead_Repository() )->find( $second['id'] )['status'] ?? null );

		$this->post(
			Leads_Page::BULK_NONCE,
			array(
				'action' => 'resend_webhook',
				'lead'   => array( (string) $first['id'] ),
			)
		);
		$this->run_handler( array( new Leads_Page( Plugin::instance() ), 'load' ) );
		$this->assertNotFalse( wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $first['id'], 1 ) ) );

		$this->post(
			Leads_Page::BULK_NONCE,
			array(
				'action' => 'delete',
				'lead'   => array( (string) $first['id'], (string) $second['id'] ),
			)
		);
		$this->run_handler( array( new Leads_Page( Plugin::instance() ), 'load' ) );
		$this->assertSame( 0, ( new Lead_Repository() )->search( array() )['total'] );
	}

	/**
	 * Leads for the list tests.
	 */
	private function make_list(): void {
		$this->make_lead();
		$this->make_lead(
			array(
				'name'           => 'Wei Zhang',
				'email'          => 'wei@example.com',
				'status'         => 'won',
				'project_type'   => 'bathroom',
				'webhook_status' => 'failed',
			)
		);
		$this->make_lead(
			array(
				'name'           => 'K. Brandt',
				'email'          => 'brandt@example.com',
				'status'         => 'not_a_job',
				'pricing'        => 'none',
				'estimate_low'   => null,
				'estimate_high'  => null,
				'webhook_status' => 'not_sent',
			)
		);
	}

	/**
	 * Names in the list for a request.
	 *
	 * @param array<string, string> $get Query arguments.
	 * @return list<string>
	 */
	private function listed( array $get ): array {
		$_GET     = $get;
		$_REQUEST = $get;
		$table    = new Leads_List_Table( new Lead_Repository(), new Event_Repository(), Price_Book::bundled() );
		$table->prepare_items();

		return array_values( array_map( static fn( array $lead ): string => $lead['name'], $table->items ) );
	}

	public function test_list_filters_and_search(): void {
		$this->log_in();
		set_current_screen( 'toplevel_page_af-estimates' );
		$this->make_list();

		$this->assertCount( 3, $this->listed( array() ) );
		$this->assertSame( array( 'Wei Zhang' ), $this->listed( array( 'status' => 'won' ) ) );
		$this->assertSame( array( 'Wei Zhang' ), $this->listed( array( 'project_type' => 'bathroom' ) ) );
		$this->assertSame( array( 'Wei Zhang' ), $this->listed( array( 'webhook' => 'failed' ) ) );
		$this->assertSame( array( 'K. Brandt' ), $this->listed( array( 's' => 'brandt@' ) ) );
		$this->assertSame(
			array( 'Jordan Reyes', 'K. Brandt', 'Wei Zhang' ),
			$this->listed(
				array(
					'orderby' => 'name',
					'order'   => 'asc',
				)
			)
		);

		$reference = ( new Lead_Repository() )->search( array( 'search' => 'Wei' ) )['rows'][0]['reference'];
		$this->assertSame( array( 'Wei Zhang' ), $this->listed( array( 's' => $reference ) ) );
	}

	public function test_status_counts(): void {
		$this->make_list();

		$counts = ( new Lead_Repository() )->status_counts();

		$this->assertSame( 3, $counts['all'] );
		$this->assertSame( 1, $counts['new'] );
		$this->assertSame( 1, $counts['won'] );
		$this->assertSame( 1, $counts['not_a_job'] );
		$this->assertSame( 0, $counts['contacted'] );
	}

	public function test_a_nonce_for_one_lead_does_not_act_on_another(): void {
		$this->log_in();
		$first  = $this->make_lead();
		$second = $this->make_lead( array( 'name' => 'Priya Natarajan' ) );
		$this->post( Lead_Actions::nonce_action( Lead_Actions::DELETE, $first['id'] ), array( 'lead' => (string) $second['id'] ) );

		try {
			( new Lead_Actions( Plugin::instance() ) )->delete();
			$this->fail( 'The other lead was deleted.' );
		} catch ( \WPDieException $die ) {
			$this->assertNotNull( ( new Lead_Repository() )->find( $second['id'] ) );
		}
	}

	public function test_lead_changes_need_a_post(): void {
		$this->log_in();
		$lead = $this->make_lead();
		$this->post( Lead_Actions::nonce_action( Lead_Actions::CONTACTED, $lead['id'] ), array( 'lead' => (string) $lead['id'] ) );
		$_SERVER['REQUEST_METHOD'] = 'GET';

		try {
			( new Lead_Actions( Plugin::instance() ) )->mark_contacted();
			$this->fail( 'A GET request changed the lead.' );
		} catch ( \WPDieException $die ) {
			$this->assertSame( 'new', ( new Lead_Repository() )->find( $lead['id'] )['status'] ?? null );
		}
	}

	public function test_a_posted_search_keeps_apostrophes_and_spaces(): void {
		$this->log_in();
		$this->post(
			Leads_Page::BULK_NONCE,
			array(
				's'      => "Grace O'Neil",
				'action' => '-1',
			)
		);

		$location = $this->run_handler( array( new Leads_Page( Plugin::instance() ), 'load' ) );
		$query    = array();

		parse_str( (string) wp_parse_url( wp_sanitize_redirect( $location ), PHP_URL_QUERY ), $query );

		$this->assertSame( "Grace O'Neil", $query['s'] ?? null, 'The redirect does not strip the apostrophe.' );
	}

	public function test_a_posted_search_or_filter_comes_back_as_a_list_address(): void {
		$this->log_in();
		$this->post(
			Leads_Page::BULK_NONCE,
			array(
				'status'        => 'won',
				'project_type'  => 'bathroom',
				's'             => 'Zhang',
				'filter_action' => 'Filter',
				'action'        => '-1',
			)
		);

		$location = $this->run_handler( array( new Leads_Page( Plugin::instance() ), 'load' ) );

		$this->assertSame(
			Admin::url(
				Admin::LEADS_PAGE,
				array(
					'status'       => 'won',
					'project_type' => 'bathroom',
					's'            => 'Zhang',
				)
			),
			$location
		);
	}

	public function test_a_get_request_to_the_list_changes_nothing(): void {
		$this->log_in();
		$lead                      = $this->make_lead();
		$_GET                      = array(
			'action'   => 'delete',
			'lead'     => array( (string) $lead['id'] ),
			'_wpnonce' => wp_create_nonce( Leads_Page::BULK_NONCE ),
		);
		$_REQUEST                  = $_GET;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		( new Leads_Page( Plugin::instance() ) )->load();

		$this->assertNotNull( ( new Lead_Repository() )->find( $lead['id'] ) );
	}

	public function test_row_actions_name_their_lead_and_post(): void {
		$this->log_in();
		set_current_screen( 'toplevel_page_af-estimates' );
		$lead = $this->make_lead();
		$_GET = array( 'page' => 'af-estimates' );

		ob_start();
		( new Leads_Page( Plugin::instance() ) )->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<form method="post" class="af-leads-form"', $html );
		$this->assertStringContainsString( '<form method="post" id="af-row-action"', $html );
		$this->assertMatchesRegularExpression( '/<button type="submit" form="af-row-action" class="button-link" formaction="[^"]*action=' . Lead_Actions::CONTACTED . '&#038;lead=' . $lead['id'] . '&#038;_wpnonce=[0-9a-f]+">Mark contacted<span class="screen-reader-text"> Jordan Reyes ' . $lead['reference'] . '<\/span><\/button>/', $html );
		$this->assertStringContainsString( 'View<span class="screen-reader-text"> Jordan Reyes ' . $lead['reference'] . '</span>', $html );
		$this->assertStringNotContainsString( 'action=' . Lead_Actions::CONTACTED . '&#038;lead=' . $lead['id'] . '&#038;_wpnonce=' . wp_create_nonce( Lead_Actions::CONTACTED ), $html, 'The nonce is the lead’s own.' );
	}

	public function test_the_new_lead_count_is_cached_until_a_lead_changes(): void {
		$leads = new Lead_Repository();
		$lead  = $this->make_lead();

		$this->assertSame( 1, $leads->new_count() );

		$queries = 0;
		$counter = static function ( string $query ) use ( &$queries ): string {
			$queries += str_contains( $query, 'GROUP BY status' ) ? 1 : 0;
			return $query;
		};
		add_filter( 'query', $counter );
		$this->assertSame( 1, $leads->new_count() );
		$this->assertSame( 0, $queries, 'The second read comes from the cache.' );
		remove_filter( 'query', $counter );

		$leads->update( $lead['id'], array( 'status' => 'contacted' ) );
		$this->assertSame( 0, $leads->new_count() );

		$this->make_lead();
		$this->assertSame( 1, $leads->new_count() );
	}

	public function test_office_staff_can_work_the_leads_but_not_the_settings(): void {
		add_role(
			'af_office',
			'Office',
			array(
				'read'            => true,
				Admin::CAPABILITY => true,
			)
		);
		$this->log_in( 'af_office' );
		set_current_screen( 'toplevel_page_af-estimates' );
		$_GET = array( 'page' => 'af-estimates' );

		ob_start();
		( new Leads_Page( Plugin::instance() ) )->render();
		$this->assertStringContainsString( '>Leads</h1>', (string) ob_get_clean() );

		try {
			( new Settings_Page( Plugin::instance() ) )->render();
			$this->fail( 'Office staff opened the settings.' );
		} catch ( \WPDieException $die ) {
			$this->assertStringContainsString( 'not allowed', $die->getMessage() );
		} finally {
			remove_role( 'af_office' );
		}
	}

	public function test_administrators_have_the_capability(): void {
		$this->log_in();

		$this->assertTrue( current_user_can( Admin::CAPABILITY ) );
	}

	public function test_the_leads_page_shows_cards_views_filters_and_export(): void {
		$this->log_in();
		set_current_screen( 'toplevel_page_af-estimates' );
		$this->make_list();
		$_GET = array( 'page' => 'af-estimates' );

		ob_start();
		( new Leads_Page( Plugin::instance() ) )->render();
		$html = (string) ob_get_clean();

		foreach ( array( '>Leads</h1>', 'Leads this month', 'Site visits booked', 'Typical estimate', 'Sent to webhook', 'Export CSV', 'All project types', 'Search leads', '>Project<', 'Not a job <span class="count">(1)</span>', 'status=won' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
	}

	public function test_stats_leave_out_not_a_job(): void {
		$this->make_list();
		$this->make_lead(
			array(
				'status'        => 'visit_booked',
				'estimate_low'  => 20000,
				'estimate_high' => 30000,
			)
		);

		$stats = ( new Lead_Stats( new Lead_Repository() ) )->compute();

		$this->assertSame( 3, $stats['leads'] );
		$this->assertSame( 2, $stats['visits'] );
		$this->assertSame( 67, $stats['visit_percent'] );
		$this->assertSame( 30300, $stats['median_low'] );
		$this->assertSame( 42700, $stats['median_high'] );
		$this->assertSame( 2, $stats['delivered'] );
		$this->assertSame( 0, $stats['retrying'] );
	}

	public function test_median(): void {
		$this->assertNull( Lead_Stats::median( array() ) );
		$this->assertSame( 5, Lead_Stats::median( array( 9, 1, 5 ) ) );
		$this->assertSame( 4, Lead_Stats::median( array( 2, 5, 3, 9 ) ) );
	}

	public function test_leads_csv_has_a_header_and_safe_cells(): void {
		$this->log_in();
		$this->make_lead(
			array(
				'name'  => '=cmd|calc',
				'notes' => '+1 call back',
			)
		);

		$csv   = ( new Lead_Actions( Plugin::instance() ) )->leads_csv( array() );
		$lines = explode( "\r\n", trim( $csv ) );

		$this->assertStringStartsWith( 'Reference,Received,Name,Email,', $lines[0] );
		$this->assertCount( 2, $lines );
		$this->assertStringContainsString( "'=cmd|calc", $lines[1] );
		$this->assertStringContainsString( "'+1 call back", $lines[1] );
	}

	public function test_the_lead_page_shows_the_request_estimate_and_webhook(): void {
		$this->log_in();
		$book   = Price_Book::bundled();
		$output = ( new Output_Validator( $book ) )->validate( self::fixture_output( 'kitchen-galley' ) );
		$this->assertNotNull( $output );
		$lead                 = $this->make_lead(
			array(
				'estimate'       => ( new Estimate_Presenter( $book ) )->build( $output, 'kitchen' ),
				'webhook_status' => 'pending',
				'ai_meta'        => array(
					'model'         => 'claude-opus-5-5',
					'duration_ms'   => 8400,
					'input_tokens'  => 2940,
					'output_tokens' => 1120,
					'request_id'    => 'req_0418',
					'http_status'   => 200,
					'error'         => '',
				),
			)
		);
		$this->webhook_answer = self::http_answer( 502, 'Bad Gateway' );
		Plugin::instance()->webhooks()->attempt( $lead['id'], 1 );

		ob_start();
		( new Lead_Page( Plugin::instance() ) )->render( $lead['id'] );
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '/<h1[^>]*>\s*Jordan Reyes\s*<span class="af-lead__reference">' . preg_quote( $lead['reference'], '/' ) . '/', $html );
		$this->assertStringContainsString( 'href="mailto:jordan@example.com"', $html );
		$this->assertStringContainsString( 'Galley kitchen, about 12 by 10 feet', $html );
		$this->assertStringContainsString( '$30,300 – $42,700', $html );
		$this->assertStringContainsString( 'Price book item', $html );
		$this->assertStringContainsString( '<code class="af-key">demolition.kitchen</code>', $html, 'Keys stay on one line.' );
		$this->assertMatchesRegularExpression( '/<h3>Assumed<\/h3>\s*<ul class="af-bullet-list">/', $html, 'The notes are bulleted lists.' );
		$this->assertStringContainsString( 'Project management (12%)', $html );
		$this->assertStringContainsString( 'Sent to webhook', $html );
		$this->assertStringContainsString( '>Endpoint<', $html );
		$this->assertStringContainsString( '502 Bad Gateway', $html );
		$this->assertStringContainsString( 'Retrying: try 1 of 6', $html );
		$this->assertStringContainsString( 'Payload (n8n lead qualifier format)', $html );
		$this->assertStringContainsString( 'Last send: signed with X-Webhook-Timestamp and X-Signature', $html );
		$payload = new \WP_HTML_Tag_Processor( $html );
		$this->assertTrue(
			$payload->next_tag(
				array(
					'tag_name'   => 'pre',
					'class_name' => 'af-code',
				)
			)
		);
		$this->assertSame( '0', $payload->get_attribute( 'tabindex' ) );
		$this->assertSame( 'region', $payload->get_attribute( 'role' ) );
		$this->assertSame( 'Payload JSON', $payload->get_attribute( 'aria-label' ) );
		$this->assertStringContainsString( '&quot;source&quot;: &quot;alder-finch-estimate&quot;', $html );
		$this->assertStringContainsString( 'Resend now', $html );
		$this->assertStringContainsString( 'Where is this lead?', $html );
		$this->assertStringContainsString( 'Notes for the team', $html );
		$this->assertStringContainsString( '2,940 in · 1,120 out', $html );
		$this->assertStringContainsString( 'about $0.03', $html );
		$this->assertStringContainsString( 'req_0418', $html );
		$this->assertStringContainsString( 'Kept until', $html );
		$this->assertStringContainsString( 'Delete lead', $html );
	}

	public function test_the_lead_page_for_a_lead_priced_by_hand(): void {
		$this->log_in();
		$lead = $this->make_lead(
			array(
				'pricing'        => 'by_hand',
				'pricing_reason' => 'outside_area',
				'estimate_low'   => null,
				'estimate_high'  => null,
			)
		);

		ob_start();
		( new Lead_Page( Plugin::instance() ) )->render( $lead['id'] );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Price by hand', $html );
		$this->assertStringContainsString( 'Outside the service area', $html );
		$this->assertStringContainsString( 'Delivered', $html );
	}

	public function test_the_delete_confirmation_asks_first(): void {
		$this->log_in();
		$lead = $this->make_lead();

		ob_start();
		( new Lead_Page( Plugin::instance() ) )->render( $lead['id'], true );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Delete this lead?', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		$this->assertNotNull( ( new Lead_Repository() )->find( $lead['id'] ) );
	}

	public function test_the_settings_page_shows_the_key_hint_and_fields(): void {
		$this->log_in();

		ob_start();
		( new Settings_Page( Plugin::instance() ) )->render();
		$html = (string) ob_get_clean();

		foreach ( array( 'Estimate settings', 'Saved, ending in 4f2a', 'Replace key', 'AF_ESTIMATES_API_KEY', 'Webhook URL', 'Send a test lead', 'Estimates per visitor', 'Save changes', 'about $0.04', 'at the list price as of Dec 1, 2026' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}

		$this->assertStringNotContainsString( self::API_KEY, $html );
		$this->assertStringNotContainsString( self::SECRET, $html );
		$this->assertStringNotContainsString( 'security keys aren’t set', $html, 'The test config defines all four salts.' );
	}

	public function test_the_model_list_and_prices_can_be_changed_by_filter(): void {
		add_filter(
			'af_estimates_models',
			static fn( array $models ): array => array(
				'claude-opus-5-5'  => array(
					'input'     => 8.0,
					'output'    => 40.0,
					'fallbacks' => true,
					'as_of'     => '2027-01-15',
				),
				'broken'           => array( 'input' => -1 ),
				'claude-haiku-5-5' => $models['claude-haiku-5-5'],
			)
		);

		$this->assertSame( array( 'claude-opus-5-5', 'claude-haiku-5-5' ), Models::ids() );
		$this->assertFalse( Models::is_known( 'broken' ) );
		$this->assertEqualsWithDelta( 0.072, Models::typical_cost( 'claude-opus-5-5' ), 0.0001 );
		$this->assertSame( '2027-01-15', Models::prices_as_of( 'claude-opus-5-5' ) );
		$this->assertSame( Models::PRICES_AS_OF, Models::prices_as_of( 'claude-haiku-5-5' ) );

		$this->log_in();
		ob_start();
		( new Settings_Page( Plugin::instance() ) )->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'about $0.07 with this model, at the list price as of Jan 15, 2027', $html );
		$this->assertStringNotContainsString( 'claude-sonnet-5-5', $html );
	}
}
