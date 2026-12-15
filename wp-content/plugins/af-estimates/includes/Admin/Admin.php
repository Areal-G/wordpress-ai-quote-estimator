<?php
/**
 * The plugin's admin screens.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Admin;

use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Pricing\Price_Book;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the Estimates menu (Leads, Price book, Settings), its stylesheet and the form handlers.
 */
final class Admin {

	/**
	 * Working the leads and the price book. Administrators get it on activation; give it to an office role to let
	 * staff work the leads without making them administrators.
	 */
	public const CAPABILITY = 'manage_af_estimates';

	/**
	 * The settings hold the API key and the webhook secret, so they stay with the site's administrators.
	 */
	public const SETTINGS_CAPABILITY = 'manage_options';

	public const LEADS_PAGE    = 'af-estimates';
	public const PRICE_BOOK    = 'af-estimates-price-book';
	public const SETTINGS_PAGE = 'af-estimates-settings';
	public const STYLE_HANDLE  = 'af-estimates-admin';

	/**
	 * The plugin's services.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Hook suffixes of the plugin's pages, for loading the stylesheet only there.
	 *
	 * @var list<string>
	 */
	private array $hooks = array();

	/**
	 * Creates the admin.
	 *
	 * @param Plugin $plugin The plugin's services.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers the admin hooks.
	 */
	public function register(): void {
		$leads      = new Leads_Page( $this->plugin );
		$lead       = new Lead_Actions( $this->plugin );
		$settings   = new Settings_Page( $this->plugin );
		$price_book = new Price_Book_Page( $this->plugin );

		add_action(
			'admin_menu',
			function () use ( $leads, $settings, $price_book ): void {
				$this->add_menu( $leads, $settings, $price_book );
			}
		);
		add_action( 'admin_init', array( $settings, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_style' ) );
		add_action( 'admin_notices', array( $this, 'price_book_notice' ) );

		$lead->register();
		$settings->register();
		$price_book->register();
	}

	/**
	 * Adds the menu and its pages.
	 *
	 * @param Leads_Page      $leads      Leads list and lead page.
	 * @param Settings_Page   $settings   Settings page.
	 * @param Price_Book_Page $price_book Price book page.
	 */
	private function add_menu( Leads_Page $leads, Settings_Page $settings, Price_Book_Page $price_book ): void {
		// The count is cached and only read for users who see the menu.
		$new_count = current_user_can( self::CAPABILITY ) ? $this->plugin->leads()->new_count() : 0;
		$bubble    = '';

		if ( $new_count > 0 ) {
			$bubble = sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
				$new_count,
				esc_html( number_format_i18n( $new_count ) ),
				/* translators: %s: number of new leads. */
				esc_html( sprintf( _n( '%s new lead', '%s new leads', $new_count, 'af-estimates' ), number_format_i18n( $new_count ) ) )
			);
		}

		$this->hooks[] = (string) add_menu_page(
			__( 'Leads', 'af-estimates' ),
			esc_html__( 'Estimates', 'af-estimates' ) . $bubble,
			self::CAPABILITY,
			self::LEADS_PAGE,
			array( $leads, 'render' ),
			'dashicons-media-text',
			26
		);

		$this->hooks[] = (string) add_submenu_page( self::LEADS_PAGE, __( 'Leads', 'af-estimates' ), __( 'Leads', 'af-estimates' ), self::CAPABILITY, self::LEADS_PAGE, array( $leads, 'render' ) );
		$this->hooks[] = (string) add_submenu_page( self::LEADS_PAGE, __( 'Price book', 'af-estimates' ), __( 'Price book', 'af-estimates' ), self::CAPABILITY, self::PRICE_BOOK, array( $price_book, 'render' ) );
		$this->hooks[] = (string) add_submenu_page( self::LEADS_PAGE, __( 'Estimate settings', 'af-estimates' ), __( 'Settings', 'af-estimates' ), self::SETTINGS_CAPABILITY, self::SETTINGS_PAGE, array( $settings, 'render' ) );

		add_action( 'load-' . $this->hooks[0], array( $leads, 'load' ) );
		add_action( 'load-' . $this->hooks[2], array( $price_book, 'load' ) );
	}

	/**
	 * Warns the plugin's admins, on every admin screen, when the saved price book can't be read and estimates are
	 * using a fallback.
	 */
	public function price_book_notice(): void {
		if ( ! current_user_can( self::CAPABILITY ) || ! Price_Book::is_damaged() ) {
			return;
		}

		$fallback = is_array( get_option( Price_Book::LAST_VALID_OPTION ) )
			? __( 'Estimates are using the last price book that was saved without problems.', 'af-estimates' )
			: __( 'Estimates are using the price book that came with the plugin.', 'af-estimates' );

		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'The saved price book can’t be read.', 'af-estimates' ),
			esc_html( $fallback ),
			esc_url( self::url( self::PRICE_BOOK ) ),
			esc_html__( 'Open the price book and save it to fix this.', 'af-estimates' )
		);
	}

	/**
	 * Loads the admin stylesheet on the plugin's pages.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_style( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, $this->hooks, true ) ) {
			return;
		}

		wp_enqueue_style( self::STYLE_HANDLE, plugins_url( 'assets/admin.css', \AlderFinch\Estimates\PLUGIN_FILE ), array(), \AlderFinch\Estimates\VERSION );
	}

	/**
	 * URL of a plugin page.
	 *
	 * @param string                    $page Page slug.
	 * @param array<string, string|int> $args Extra query arguments.
	 */
	public static function url( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * URL of an admin-post.php action with its nonce.
	 *
	 * @param string                    $action       Action name.
	 * @param array<string, string|int> $args         Extra query arguments.
	 * @param string                    $nonce_action Nonce action, when it is not the action name (a lead's actions are tied
	 *                                                to the lead).
	 */
	public static function action_url( string $action, array $args = array(), string $nonce_action = '' ): string {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => $action ), $args ), admin_url( 'admin-post.php' ) ), '' !== $nonce_action ? $nonce_action : $action );
	}

	/**
	 * Stops the request unless the user may manage estimates, the nonce matches and, for anything that changes data,
	 * the request is a POST.
	 *
	 * @param string $nonce_action Nonce action.
	 * @param bool   $changes_data Whether the handler changes data; downloads pass false.
	 * @param string $capability   Capability the handler needs.
	 */
	public static function authorize( string $nonce_action, bool $changes_data = true, string $capability = self::CAPABILITY ): void {
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'You are not allowed to manage estimates.', 'af-estimates' ), '', array( 'response' => 403 ) );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( $changes_data && 'POST' !== $method ) {
			wp_die( esc_html__( 'Send this from the button on the page.', 'af-estimates' ), '', array( 'response' => 405 ) );
		}

		check_admin_referer( $nonce_action );
	}
}
