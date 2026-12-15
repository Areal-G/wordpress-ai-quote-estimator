<?php
/**
 * Install, upgrade, uninstall, privacy tools, retention, references, tokens and limits.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Admin\Admin;
use AlderFinch\Estimates\Admin\Notices;
use AlderFinch\Estimates\Data\Event_Repository;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Data\Schema;
use AlderFinch\Estimates\Http\Webhook_Dispatcher;
use AlderFinch\Estimates\Installer;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Pricing\Price_Book;
use AlderFinch\Estimates\Privacy;
use AlderFinch\Estimates\Rate_Limiter;
use AlderFinch\Estimates\Retention;
use AlderFinch\Estimates\Settings;
use AlderFinch\Estimates\Visitor_Token;
use AlderFinch\Estimates\Working_Days;

/**
 * Everything that runs around a lead rather than on the form.
 */
final class LifecycleTest extends Test_Case {

	public function test_activation_creates_tables_options_and_the_daily_purge(): void {
		global $wpdb;

		$this->assertSame( Schema::leads_table(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Schema::leads_table() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( Schema::events_table(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Schema::events_table() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( Schema::VERSION, get_option( Schema::VERSION_OPTION ) );
		$this->assertNotFalse( wp_next_scheduled( Retention::HOOK ) );
		$this->assertSame( 'daily', wp_get_schedule( Retention::HOOK ) );
		$this->assertIsArray( get_option( Price_Book::OPTION ) );
	}

	public function test_activation_keeps_an_edited_price_book(): void {
		update_option( Price_Book::OPTION, Price_Book::bundled()->with_totals( 20, 500 )->to_array() );

		Installer::activate();

		$this->assertSame( 20, Price_Book::load()->management_percent() );
	}

	public function test_an_old_schema_version_is_upgraded(): void {
		update_option( Schema::VERSION_OPTION, '0' );

		Installer::maybe_upgrade();

		$this->assertSame( Schema::VERSION, get_option( Schema::VERSION_OPTION ) );
	}

	public function test_deactivation_stops_scheduled_jobs_and_keeps_data(): void {
		$lead = $this->make_lead();
		Plugin::instance()->webhooks()->queue( $lead['id'] );

		Installer::deactivate();

		$this->assertFalse( wp_next_scheduled( Retention::HOOK ) );
		$this->assertFalse( wp_next_scheduled( Webhook_Dispatcher::HOOK, array( $lead['id'], 1 ) ) );
		$this->assertNotNull( ( new Lead_Repository() )->find( $lead['id'] ) );

		Installer::activate();
	}

	public function test_uninstall_removes_tables_options_transients_and_jobs(): void {
		$queries = array();
		add_filter(
			'query',
			static function ( string $query ) use ( &$queries ): string {
				$queries[] = $query;
				return $query;
			}
		);
		( new Rate_Limiter() )->consume( 'site', 10 );
		set_transient( 'af_estimates_notices_1', array( 'x' ) );
		update_user_meta( 1, Notices::META, array( 'x' ) );
		set_transient( Lead_Repository::NEW_COUNT_TRANSIENT, 3 );
		set_transient( 'other_plugin_value', 'kept' );

		Installer::uninstall();

		$drops = array_values( array_filter( $queries, static fn( string $query ): bool => str_contains( $query, 'DROP' ) ) );
		$this->assertCount( 3, $drops );
		$this->assertStringContainsString( Schema::events_table(), $drops[0] );
		$this->assertStringContainsString( Schema::leads_table(), $drops[1] );
		$this->assertStringContainsString( Schema::rate_limits_table(), $drops[2] );

		foreach ( Installer::OPTIONS as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}

		wp_cache_flush();
		$this->assertFalse( get_transient( 'af_estimates_notices_1' ) );
		$this->assertSame( 'kept', get_transient( 'other_plugin_value' ) );
		$this->assertFalse( wp_next_scheduled( Retention::HOOK ) );
		$this->assertFalse( get_transient( Lead_Repository::NEW_COUNT_TRANSIENT ) );
		$this->assertSame( '', get_user_meta( 1, Notices::META, true ) );
		$role = get_role( 'administrator' );
		$this->assertInstanceOf( \WP_Role::class, $role );
		$this->assertFalse( $role->has_cap( Admin::CAPABILITY ) );

		Installer::activate();
		$role = get_role( 'administrator' );
		$this->assertInstanceOf( \WP_Role::class, $role );
		$this->assertTrue( $role->has_cap( Admin::CAPABILITY ) );
	}

	public function test_the_uninstall_file_removes_the_data_when_wordpress_runs_it(): void {
		update_option( Settings::API_KEY_OPTION, 'stored' );
		$drops = array();
		add_filter(
			'query',
			static function ( string $query ) use ( &$drops ): string {
				if ( str_contains( $query, 'DROP' ) ) {
					$drops[] = $query;
				}
				return $query;
			}
		);
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'af-estimates/af-estimates.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, as it defines it before running uninstall.php.
		}

		require dirname( __DIR__, 2 ) . '/uninstall.php';

		$this->assertStringContainsString( Schema::leads_table(), implode( "\n", $drops ) );
		$this->assertStringContainsString( Schema::events_table(), implode( "\n", $drops ) );
		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertFalse( get_option( Settings::API_KEY_OPTION ) );
		$this->assertFalse( get_option( Price_Book::OPTION ) );
		$this->assertFalse( wp_next_scheduled( Retention::HOOK ) );

		Installer::activate();
	}

	public function test_the_uninstall_file_does_nothing_outside_wordpress(): void {
		$output = array();
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( dirname( __DIR__, 2 ) . '/uninstall.php' ) . ' 2>&1', $output, $status );

		$this->assertSame( 0, $status );
		$this->assertSame( array(), $output );
	}

	public function test_an_upgrade_puts_back_what_went_missing(): void {
		wp_clear_scheduled_hook( Retention::HOOK );
		delete_option( Settings::OPTION );
		get_role( 'administrator' )?->remove_cap( Admin::CAPABILITY );
		update_option( Schema::VERSION_OPTION, '1' );

		Installer::maybe_upgrade();

		$this->assertNotFalse( wp_next_scheduled( Retention::HOOK ) );
		$this->assertIsArray( get_option( Settings::OPTION ) );
		$this->assertTrue( get_role( 'administrator' )?->has_cap( Admin::CAPABILITY ) );
	}

	public function test_the_schema_version_is_autoloaded(): void {
		global $wpdb;

		update_option( Schema::VERSION_OPTION, '1' );
		Installer::maybe_upgrade();

		$this->assertContains( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Schema::VERSION_OPTION ) ), array( 'yes', 'on', 'auto-on' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_references_count_per_year_and_restart_each_year(): void {
		$leads = new Lead_Repository();
		$year  = wp_date( 'Y' );

		$first  = $this->make_lead();
		$second = $this->make_lead();
		$older  = $this->make_lead( array( 'created_at' => '2025-06-01 12:00:00' ) );

		$this->assertSame( 'AF-' . $year . '-0001', $first['reference'] );
		$this->assertSame( 'AF-' . $year . '-0002', $second['reference'] );
		$this->assertSame( 'AF-2025-0001', $older['reference'] );
		$this->assertSame( $second['id'], $leads->find_by_reference( $second['reference'] )['id'] ?? null );
	}

	public function test_a_reference_taken_by_a_parallel_request_moves_to_the_next_number(): void {
		global $wpdb;

		$year     = wp_date( 'Y' );
		$parallel = null;
		$racer    = function ( string $query ) use ( &$parallel ): string {
			if ( null === $parallel && str_starts_with( $query, 'INSERT INTO `' . Schema::leads_table() . '`' ) ) {
				$parallel = false;
				$parallel = $this->make_lead( array( 'name' => 'Parallel Visitor' ) );
			}

			return $query;
		};

		$suppressed = $wpdb->suppress_errors( true );
		add_filter( 'query', $racer );
		$lead = $this->make_lead();
		remove_filter( 'query', $racer );
		$wpdb->suppress_errors( $suppressed );

		$this->assertIsArray( $parallel );
		$this->assertSame( 'AF-' . $year . '-0001', $parallel['reference'] );
		$this->assertSame( 'AF-' . $year . '-0002', $lead['reference'] );
		$this->assertSame( 'Jordan Reyes', $lead['name'] );
	}

	public function test_any_other_insert_failure_is_not_retried(): void {
		global $wpdb;

		$inserts = 0;
		$breaker = static function ( string $query ) use ( &$inserts ): string {
			if ( str_starts_with( $query, 'INSERT INTO `' . Schema::leads_table() . '`' ) ) {
				++$inserts;
				return str_replace( '`' . Schema::leads_table() . '`', '`missing_table`', $query );
			}

			return $query;
		};

		$suppressed = $wpdb->suppress_errors( true );
		add_filter( 'query', $breaker );

		try {
			$this->make_lead();
			$this->fail( 'The lead should not be saved.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'could not be saved', $e->getMessage() );
		} finally {
			remove_filter( 'query', $breaker );
			$wpdb->suppress_errors( $suppressed );
		}

		$this->assertSame( 1, $inserts );
	}

	public function test_references_go_past_9999(): void {
		$this->make_lead( array( 'created_at' => '2024-03-01 12:00:00' ) );
		global $wpdb;
		$wpdb->update( Schema::leads_table(), array( 'reference' => 'AF-2024-9999' ), array( 'reference' => 'AF-2024-0001' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$this->assertSame( 'AF-2024-10000', $this->make_lead( array( 'created_at' => '2024-03-02 12:00:00' ) )['reference'] );
	}

	public function test_visitor_tokens_are_random_and_only_their_hash_matches(): void {
		$token = Visitor_Token::generate();
		$hash  = Visitor_Token::hash( $token );

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', $token );
		$this->assertNotSame( $token, Visitor_Token::generate() );
		$this->assertNotSame( $token, $hash );
		$this->assertTrue( Visitor_Token::matches( $token, $hash ) );
		$this->assertFalse( Visitor_Token::matches( strrev( $token ), $hash ) );
		$this->assertFalse( Visitor_Token::matches( '', $hash ) );
		$this->assertFalse( Visitor_Token::matches( $token, '' ) );
	}

	public function test_visitor_hashes_hide_the_address(): void {
		$hash = Visitor_Token::visitor_hash( '203.0.113.7' );

		$this->assertStringNotContainsString( '203.0.113.7', $hash );
		$this->assertSame( $hash, Visitor_Token::visitor_hash( '203.0.113.7' ) );
		$this->assertNotSame( $hash, Visitor_Token::visitor_hash( '203.0.113.8' ) );
	}

	public function test_the_rate_limiter_uses_a_sliding_hour(): void {
		$now     = 1_800_000_000;
		$limiter = new Rate_Limiter(
			static function () use ( &$now ): int {
				return $now;
			}
		);

		$this->assertSame( 0, $limiter->consume( 'v_test', 2 ) );
		$now += 600;
		$this->assertSame( 0, $limiter->consume( 'v_test', 2 ) );

		$this->assertSame( 3000, $limiter->consume( 'v_test', 2 ) );
		$this->assertSame( 2, $limiter->count( 'v_test' ), 'A refused request is not counted.' );

		$now += 3000;
		$this->assertSame( 0, $limiter->consume( 'v_test', 2 ) );
		$this->assertSame( 2, $limiter->count( 'v_test' ), 'The first hit has left the window.' );

		$this->assertSame( 0, $limiter->consume( 'v_other', 2 ), 'Buckets are separate.' );
	}

	/**
	 * Runs a second limiter in the middle of the first one's queries, the way a parallel request would.
	 *
	 * @param string $moment insert: before the first one's increment; count: between its increment and its count.
	 * @return array<string, int> Seconds to wait for each request; 0 when it went ahead.
	 */
	private function race_two_requests( string $moment ): array {
		$limiter = new Rate_Limiter();
		$results = array();
		$raced   = false;

		$racer = static function ( string $query ) use ( &$raced, &$results, $limiter, $moment ): string {
			$is_moment = 'insert' === $moment ? str_starts_with( $query, 'INSERT INTO ' . Schema::rate_limits_table() ) : str_starts_with( $query, 'SELECT slot, hits' );

			if ( ! $raced && $is_moment ) {
				$raced            = true;
				$results['other'] = $limiter->consume( 'race', 1 );
			}

			return $query;
		};

		add_filter( 'query', $racer );
		$results['first'] = $limiter->consume( 'race', 1 );
		remove_filter( 'query', $racer );

		$this->assertTrue( $raced );

		return $results;
	}

	/**
	 * Where the parallel request lands.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function race_provider(): array {
		return array(
			'before the increment'           => array( 'insert' ),
			'between increment and counting' => array( 'count' ),
		);
	}

	/**
	 * Parallel requests never get past the limit together.
	 *
	 * @dataProvider race_provider
	 *
	 * @param string $moment Where the second request runs.
	 */
	public function test_parallel_requests_cannot_both_take_the_last_slot( string $moment ): void {
		$results = $this->race_two_requests( $moment );

		$this->assertCount( 1, array_filter( $results, static fn( int $retry_after ): bool => 0 === $retry_after ) );
		$this->assertSame( 1, ( new Rate_Limiter() )->count( 'race' ) );
	}

	public function test_the_purge_prunes_spent_rate_limit_slots(): void {
		global $wpdb;

		$now = time() - 2 * DAY_IN_SECONDS;
		( new Rate_Limiter( static fn(): int => $now ) )->consume( 'old', 5 );
		( new Rate_Limiter() )->consume( 'fresh', 5 );

		Plugin::instance()->run_retention_purge();

		$buckets = $wpdb->get_col( 'SELECT bucket FROM ' . Schema::rate_limits_table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( array( 'fresh' ), $buckets );
	}

	public function test_reply_by_skips_weekends(): void {
		update_option( 'timezone_string', 'America/Los_Angeles' );
		$friday = new \DateTimeImmutable( '2026-12-11 16:00:00', new \DateTimeZone( 'America/Los_Angeles' ) );

		$this->assertSame( '2026-12-14T12:00:00-08:00', Working_Days::reply_by( 1, $friday ) );
		$this->assertSame( '2026-12-15T12:00:00-08:00', Working_Days::reply_by( 2, $friday ) );
		$this->assertSame( '2026-12-15T12:00:00-08:00', Working_Days::reply_by( 1, $friday->modify( '+3 days' ) ) );
	}

	public function test_the_privacy_tools_are_registered(): void {
		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );

		$this->assertArrayHasKey( 'af-estimates', $exporters );
		$this->assertArrayHasKey( 'af-estimates', $erasers );
	}

	public function test_export_lists_the_persons_leads(): void {
		$this->make_lead( array( 'phone' => '(253) 555-0199' ) );
		$this->make_lead( array( 'email' => 'someone@example.com' ) );

		$export = Plugin::instance()->privacy()->export( 'jordan@example.com' );

		$this->assertTrue( $export['done'] );
		$this->assertCount( 1, $export['data'] );
		$this->assertSame( Privacy::GROUP_ID, $export['data'][0]['group_id'] );

		$fields = array_column( $export['data'][0]['data'], 'value', 'name' );
		$this->assertSame( 'Jordan Reyes', $fields['Name'] );
		$this->assertSame( '(253) 555-0199', $fields['Phone'] );
		$this->assertSame( 'Kitchen', $fields['Project'] );
		$this->assertSame( '$30,300–$42,700', $fields['Estimate'] );
		$this->assertArrayHasKey( 'Consent given', $fields );
	}

	public function test_export_pages_through_many_leads(): void {
		for ( $i = 0; $i < Privacy::PER_PAGE + 1; $i++ ) {
			$this->make_lead();
		}

		$this->assertFalse( Plugin::instance()->privacy()->export( 'jordan@example.com', 1 )['done'] );
		$this->assertCount( 1, Plugin::instance()->privacy()->export( 'jordan@example.com', 2 )['data'] );
	}

	public function test_erase_removes_the_persons_leads_and_their_history(): void {
		$lead  = $this->make_lead();
		$other = $this->make_lead( array( 'email' => 'someone@example.com' ) );
		( new Event_Repository() )->add( $lead['id'], 'email', array( 'kind' => 'owner_notice' ) );

		$result = Plugin::instance()->privacy()->erase( 'jordan@example.com' );

		$this->assertTrue( $result['items_removed'] );
		$this->assertTrue( $result['done'] );
		$this->assertNull( ( new Lead_Repository() )->find( $lead['id'] ) );
		$this->assertSame( array(), ( new Event_Repository() )->for_lead( $lead['id'] ) );
		$this->assertNotNull( ( new Lead_Repository() )->find( $other['id'] ) );
		$this->assertFalse( Plugin::instance()->privacy()->erase( 'nobody@example.com' )['items_removed'] );
	}

	public function test_the_policy_text_names_the_retention_period(): void {
		global $wp_actions;

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		set_current_screen( 'dashboard' );

		// Core only takes policy text during or after admin_init.
		$ran_admin_init           = $wp_actions['admin_init'] ?? null;
		$wp_actions['admin_init'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored below.

		Plugin::instance()->privacy()->add_policy_content();

		if ( null === $ran_admin_init ) {
			unset( $wp_actions['admin_init'] );
		}

		$content = \WP_Privacy_Policy_Content::get_suggested_policy_text();
		$ours    = array_values( array_filter( $content, static fn( array $section ): bool => str_contains( $section['plugin_name'], 'Finch Estimates' ) ) );

		$this->assertCount( 1, $ours );
		$this->assertStringContainsString( '12 months', $ours[0]['policy_text'] );
		$this->assertStringContainsString( 'Claude API', $ours[0]['policy_text'] );
	}

	public function test_the_purge_deletes_only_leads_past_the_retention_period(): void {
		$old    = $this->make_lead( array( 'created_at' => gmdate( 'Y-m-d H:i:s', (int) strtotime( '-13 months' ) ) ) );
		$recent = $this->make_lead( array( 'created_at' => gmdate( 'Y-m-d H:i:s', (int) strtotime( '-11 months' ) ) ) );
		( new Event_Repository() )->add( $old['id'], 'email', array() );

		do_action( Retention::HOOK );

		$this->assertNull( ( new Lead_Repository() )->find( $old['id'] ) );
		$this->assertSame( array(), ( new Event_Repository() )->for_lead( $old['id'] ) );
		$this->assertNotNull( ( new Lead_Repository() )->find( $recent['id'] ) );
	}

	public function test_the_purge_follows_the_setting(): void {
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), array( 'retention_months' => 6 ) ) );
		$lead = $this->make_lead( array( 'created_at' => gmdate( 'Y-m-d H:i:s', (int) strtotime( '-7 months' ) ) ) );

		$this->assertSame( 1, ( new Retention( new Lead_Repository(), new Settings( \AlderFinch\Estimates\Secret_Box::from_site_salts() ) ) )->purge() );
		$this->assertNull( ( new Lead_Repository() )->find( $lead['id'] ) );
	}

	public function test_delete_after(): void {
		$this->assertSame( strtotime( '2027-03-05 10:00:00 UTC' ), Retention::delete_after( '2026-03-05 10:00:00', 12 ) );
	}
}
