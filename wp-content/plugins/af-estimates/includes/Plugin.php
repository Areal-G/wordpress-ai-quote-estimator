<?php
/**
 * Wires the plugin together.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

use AlderFinch\Estimates\Admin\Admin;
use AlderFinch\Estimates\Ai\Estimator;
use AlderFinch\Estimates\Data\Event_Repository;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Http\Rest_Controller;
use AlderFinch\Estimates\Http\Webhook_Dispatcher;
use AlderFinch\Estimates\Pricing\Price_Book;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the plugin's services and registers its hooks. Storage and settings are built once; services that read the
 * price book are built on each call (the book itself is read once per request and again only after it is saved), so a
 * price book saved earlier in the same request is always the one used.
 */
final class Plugin {

	/**
	 * The one instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * The owner's settings.
	 *
	 * @var Settings|null
	 */
	private ?Settings $settings = null;

	/**
	 * Lead storage.
	 *
	 * @var Lead_Repository|null
	 */
	private ?Lead_Repository $leads = null;

	/**
	 * Lead history storage.
	 *
	 * @var Event_Repository|null
	 */
	private ?Event_Repository $events = null;

	/**
	 * The plugin, created on first use.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Runs on plugins_loaded: upgrades the tables when needed and registers the hooks.
	 */
	public static function boot(): void {
		Installer::maybe_upgrade();
		self::instance()->register_hooks();
	}

	/**
	 * Registers every hook the plugin uses.
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( Webhook_Dispatcher::HOOK, array( $this, 'run_webhook_attempt' ), 10, 2 );
		add_action( Mailer::HOOK, array( $this, 'run_email_job' ), 10, 2 );
		add_action( Retention::HOOK, array( $this, 'run_retention_purge' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_privacy_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_privacy_eraser' ) );
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
		add_filter( 'pre_update_option_' . Settings::OPTION, array( $this->settings(), 'store_secrets' ) );
		add_action( 'add_option_' . Price_Book::OPTION, array( Price_Book::class, 'saved' ), 10, 2 );
		add_action( 'update_option_' . Price_Book::OPTION, array( Price_Book::class, 'saved' ), 10, 2 );
		add_action( 'delete_option_' . Price_Book::OPTION, array( Price_Book::class, 'flush' ) );

		if ( is_admin() ) {
			( new Admin( $this ) )->register();
		}
	}

	/**
	 * Registers the estimate request block when it has been built.
	 */
	public function register_block(): void {
		$block_dir = PLUGIN_DIR . '/build/estimate-request';

		if ( is_dir( $block_dir ) ) {
			register_block_type( $block_dir );
		}
	}

	/**
	 * Registers the REST routes.
	 */
	public function register_routes(): void {
		( new Rest_Controller( fn(): Estimate_Service => $this->estimate_service(), $this->request_validator() ) )->register_routes();
	}

	/**
	 * WP-Cron callback for one webhook attempt.
	 *
	 * @param int|string $lead_id Lead id.
	 * @param int|string $attempt Attempt number.
	 */
	public function run_webhook_attempt( int|string $lead_id, int|string $attempt = 1 ): void {
		$this->webhooks()->attempt( (int) $lead_id, max( 1, (int) $attempt ) );
	}

	/**
	 * WP-Cron callback that sends a new lead's emails.
	 *
	 * @param int|string $lead_id Lead id.
	 * @param bool       $visitor Whether the visitor's email was allowed when the lead was saved.
	 */
	public function run_email_job( int|string $lead_id, bool $visitor = true ): void {
		$lead = $this->leads()->find( (int) $lead_id );

		if ( null !== $lead && 'not_a_job' !== $lead['status'] ) {
			$this->mailer()->send_all( $lead, $visitor );
		}
	}

	/**
	 * WP-Cron callback for the daily purge: old leads and spent rate-limit slots.
	 */
	public function run_retention_purge(): void {
		( new Retention( $this->leads(), $this->settings() ) )->purge();
		( new Rate_Limiter() )->prune();
	}

	/**
	 * Adds the personal data exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Registered exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_privacy_exporter( array $exporters ): array {
		return $this->privacy()->register_exporter( $exporters );
	}

	/**
	 * Adds the personal data eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Registered erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_privacy_eraser( array $erasers ): array {
		return $this->privacy()->register_eraser( $erasers );
	}

	/**
	 * Suggests the privacy policy section.
	 */
	public function add_privacy_policy_content(): void {
		$this->privacy()->add_policy_content();
	}

	/**
	 * The owner's settings.
	 */
	public function settings(): Settings {
		if ( null === $this->settings ) {
			$this->settings = new Settings( Secret_Box::from_site_salts() );
		}

		return $this->settings;
	}

	/**
	 * The price book as currently saved.
	 */
	public function price_book(): Price_Book {
		return Price_Book::load();
	}

	/**
	 * Lead storage.
	 */
	public function leads(): Lead_Repository {
		if ( null === $this->leads ) {
			$this->leads = new Lead_Repository( $this->events() );
		}

		return $this->leads;
	}

	/**
	 * Lead history storage.
	 */
	public function events(): Event_Repository {
		if ( null === $this->events ) {
			$this->events = new Event_Repository();
		}

		return $this->events;
	}

	/**
	 * Emails about leads.
	 */
	public function mailer(): Mailer {
		return new Mailer( $this->settings(), $this->price_book(), $this->events() );
	}

	/**
	 * The webhook dispatcher.
	 */
	public function webhooks(): Webhook_Dispatcher {
		return new Webhook_Dispatcher( $this->settings(), $this->leads(), $this->events(), $this->price_book() );
	}

	/**
	 * The estimate flow behind the REST routes.
	 */
	public function estimate_service(): Estimate_Service {
		$book = $this->price_book();

		return new Estimate_Service(
			$this->settings(),
			$book,
			$this->leads(),
			new Rate_Limiter(),
			new Estimator( $this->settings(), $book ),
			$this->webhooks(),
			$this->mailer()
		);
	}

	/**
	 * Checks estimate request fields against the current project types.
	 */
	public function request_validator(): Request_Validator {
		return new Request_Validator( array_keys( $this->price_book()->project_types() ) );
	}

	/**
	 * Personal data tools.
	 */
	public function privacy(): Privacy {
		return new Privacy( $this->leads(), $this->price_book(), $this->settings() );
	}
}
