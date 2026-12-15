<?php
/**
 * Activation, upgrades, deactivation and removal.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

use AlderFinch\Estimates\Admin\Admin;
use AlderFinch\Estimates\Admin\Notices;
use AlderFinch\Estimates\Admin\Price_Book_Page;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Data\Schema;
use AlderFinch\Estimates\Http\Webhook_Dispatcher;
use AlderFinch\Estimates\Pricing\Price_Book;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and removes the plugin's tables, options, capability and scheduled jobs.
 */
final class Installer {

	/**
	 * Every transient the plugin sets starts with this.
	 */
	public const TRANSIENT_PREFIX = 'af_estimates_';

	/**
	 * Options the plugin owns, deleted on uninstall.
	 */
	public const OPTIONS = array(
		Settings::OPTION,
		Settings::API_KEY_OPTION,
		Settings::WEBHOOK_SECRET_OPTION,
		Price_Book::OPTION,
		Price_Book::LAST_VALID_OPTION,
		Schema::VERSION_OPTION,
	);

	/**
	 * User meta the plugin owns: one-time notices and a refused form's values.
	 */
	public const USER_META = array( Notices::META, Price_Book_Page::FORM_META );

	/**
	 * Activation: tables, the price book from data/price-book.json, default settings, the capability and the daily
	 * purge.
	 */
	public static function activate(): void {
		self::create_tables();
		self::ensure_setup();
	}

	/**
	 * Runs on every load; does its work only when the stored schema version is older than the code's: updates the
	 * tables, moves old settings and puts back anything that went missing (options, capability, the daily purge).
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( Schema::VERSION_OPTION ) !== Schema::VERSION ) {
			self::create_tables();
			self::encrypt_webhook_secret();
			self::ensure_setup();
		}
	}

	/**
	 * The options, capability and daily purge the plugin needs. Leaves anything already there alone.
	 */
	public static function ensure_setup(): void {
		add_option( Price_Book::OPTION, Price_Book::bundled()->to_array(), '', false );
		add_option( Settings::OPTION, Settings::defaults(), '', false );

		$administrator = get_role( 'administrator' );

		if ( null !== $administrator && ! $administrator->has_cap( Admin::CAPABILITY ) ) {
			$administrator->add_cap( Admin::CAPABILITY );
		}

		if ( false === wp_next_scheduled( Retention::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Retention::HOOK );
		}
	}

	/**
	 * Moves a webhook secret saved in plain text by an older version into its encrypted option. Those versions sent
	 * the secret in X-Webhook-Secret, so the site keeps that mode until the owner switches to signed requests.
	 */
	public static function encrypt_webhook_secret(): void {
		$stored = get_option( Settings::OPTION );

		if ( ! is_array( $stored ) || ! array_key_exists( 'webhook_secret', $stored ) ) {
			return;
		}

		$secret = is_string( $stored['webhook_secret'] ) ? $stored['webhook_secret'] : '';

		if ( '' !== $secret && ! isset( $stored['webhook_auth'] ) ) {
			$stored['webhook_auth'] = Settings::WEBHOOK_AUTH_HEADER;
		}

		update_option( Settings::OPTION, Plugin::instance()->settings()->store_secrets( $stored ) );
	}

	/**
	 * Deactivation: stops the scheduled jobs. Data stays until the plugin is deleted.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Retention::HOOK );
		wp_unschedule_hook( Webhook_Dispatcher::HOOK );
		wp_unschedule_hook( Mailer::HOOK );
	}

	/**
	 * Deleting the plugin: on every site of a network, its tables (rate-limit counters included), options,
	 * transients, capability and scheduled jobs; then the user meta, which the sites share.
	 */
	public static function uninstall(): void {
		if ( is_multisite() ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::uninstall_site();
				restore_current_blog();
			}
		} else {
			self::uninstall_site();
		}

		foreach ( self::USER_META as $key ) {
			delete_metadata( 'user', 0, $key, '', true );
		}
	}

	/**
	 * Removes the plugin's data from the current site.
	 */
	private static function uninstall_site(): void {
		global $wpdb;

		self::deactivate();

		foreach ( array( Schema::events_table(), Schema::leads_table(), Schema::rate_limits_table() ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Removing the plugin's own tables.
		}

		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}

		// The known transient through the API, so an object cache drops it too; then any left in the table.
		delete_transient( Lead_Repository::NEW_COUNT_TRANSIENT );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Transients have no delete-by-prefix API.
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . self::TRANSIENT_PREFIX ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::TRANSIENT_PREFIX ) . '%'
			)
		);

		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( Admin::CAPABILITY );
		}
	}

	/**
	 * Creates or updates the tables and records the schema version.
	 */
	private static function create_tables(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( Schema::statements() );
		// Autoloaded: maybe_upgrade() reads it on every request.
		update_option( Schema::VERSION_OPTION, Schema::VERSION, true );
	}
}
