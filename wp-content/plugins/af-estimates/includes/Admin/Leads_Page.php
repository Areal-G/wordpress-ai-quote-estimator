<?php
/**
 * Estimates → Leads.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Admin;

use AlderFinch\Estimates\Money;
use AlderFinch\Estimates\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * The leads list with its summary cards, the single lead page and the delete confirmation, all under
 * admin.php?page=af-estimates so the Leads menu item stays highlighted.
 */
final class Leads_Page {

	public const BULK_NONCE = 'bulk-leads';

	/**
	 * The plugin's services.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Creates the page.
	 *
	 * @param Plugin $plugin The plugin's services.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Runs before the page is drawn. The list form posts, as core's list tables do, so a bulk delete never travels in
	 * a URL: a bulk action is run and the browser is sent back to the list; a search or filter is turned into the
	 * list's GET address, so it can be bookmarked and reloaded.
	 */
	public function load(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'POST' !== $method ) {
			return;
		}

		$table  = $this->table();
		$action = $table->current_action();

		if ( false === $action || ! in_array( $action, array( 'mark_contacted', 'resend_webhook', 'delete' ), true ) ) {
			wp_safe_redirect( Admin::url( Admin::LEADS_PAGE, rawurlencode_deep( self::list_args() ) ) );
			exit;
		}

		Admin::authorize( self::BULK_NONCE );

		$ids     = isset( $_REQUEST['lead'] ) ? array_values( array_map( 'absint', (array) wp_unslash( $_REQUEST['lead'] ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked in Admin::authorize().
		$actions = new Lead_Actions( $this->plugin );
		$done    = 0;

		if ( 'delete' === $action ) {
			$done = $this->plugin->leads()->delete( $ids );
		} else {
			foreach ( $ids as $id ) {
				$lead = $this->plugin->leads()->find( $id );

				if ( null === $lead ) {
					continue;
				}

				if ( 'mark_contacted' === $action ) {
					$actions->set_status( $lead, 'contacted' );
					++$done;
				} elseif ( 'not_a_job' !== $lead['status'] ) {
					$this->plugin->webhooks()->queue( $lead['id'] );
					++$done;
				}
			}
		}

		$messages = array(
			/* translators: %s: number of leads. */
			'mark_contacted' => _n( '%s lead marked as contacted.', '%s leads marked as contacted.', $done, 'af-estimates' ),
			/* translators: %s: number of leads. */
			'resend_webhook' => _n( '%s lead will be sent to the webhook again.', '%s leads will be sent to the webhook again.', $done, 'af-estimates' ),
			/* translators: %s: number of leads. */
			'delete'         => _n( '%s lead deleted.', '%s leads deleted.', $done, 'af-estimates' ),
		);

		Notices::add( esc_html( sprintf( $messages[ $action ], number_format_i18n( $done ) ) ) );

		wp_safe_redirect( Admin::url( Admin::LEADS_PAGE, rawurlencode_deep( self::list_args() ) ) );
		exit;
	}

	/**
	 * The list's search, filters, sort and page from the posted form, as query arguments.
	 *
	 * @return array<string, string|int>
	 */
	private static function list_args(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only choosing which list to show.
		$args = array(
			'status'       => isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '',
			'project_type' => isset( $_REQUEST['project_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['project_type'] ) ) : '',
			'webhook'      => isset( $_REQUEST['webhook'] ) ? sanitize_key( wp_unslash( $_REQUEST['webhook'] ) ) : '',
			's'            => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '',
			'orderby'      => isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : '',
			'order'        => isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : '',
			'paged'        => isset( $_REQUEST['paged'] ) ? absint( $_REQUEST['paged'] ) : 0,
		);
		// phpcs:enable

		return array_filter( $args );
	}

	/**
	 * Draws the list, a lead, or the delete confirmation.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage estimates.', 'af-estimates' ), '', array( 'response' => 403 ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Choosing what to show; nothing changes.
		$lead_id = isset( $_GET['lead'] ) ? absint( $_GET['lead'] ) : 0;
		$confirm = isset( $_GET['confirm'] ) ? sanitize_key( wp_unslash( $_GET['confirm'] ) ) : '';
		// phpcs:enable

		if ( $lead_id > 0 ) {
			( new Lead_Page( $this->plugin ) )->render( $lead_id, 'delete' === $confirm );
			return;
		}

		$this->render_list();
	}

	/**
	 * The list with its cards.
	 */
	private function render_list(): void {
		$table = $this->table();
		$table->prepare_items();

		$query  = Leads_List_Table::query_from_request();
		$stats  = ( new Lead_Stats( $this->plugin->leads() ) )->compute();
		$export = Admin::action_url(
			Lead_Actions::EXPORT_CSV,
			array_filter(
				array(
					'status'       => $query['status'] ?? '',
					'project_type' => $query['project_type'] ?? '',
					'webhook'      => $query['webhook_status'] ?? '',
					's'            => $query['search'] ?? '',
				)
			)
		);
		?>
		<div class="wrap af-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Leads', 'af-estimates' ); ?></h1>
			<a href="<?php echo esc_url( $export ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'af-estimates' ); ?></a>
			<hr class="wp-header-end">
			<?php Notices::render(); ?>

			<?php $this->render_cards( $stats ); ?>

			<?php $table->views(); ?>
			<form method="post" class="af-leads-form" action="
			<?php
			echo esc_url(
				Admin::url(
					Admin::LEADS_PAGE,
					array_filter(
						array(
							'orderby' => $query['orderby'] ?? '',
							'order'   => $query['order'] ?? '',
						)
					)
				)
			);
			?>
																">
				<?php if ( '' !== ( $query['status'] ?? '' ) ) : ?>
					<input type="hidden" name="status" value="<?php echo esc_attr( $query['status'] ); ?>">
				<?php endif; ?>
				<?php $table->search_box( __( 'Search leads', 'af-estimates' ), 'af-leads' ); ?>
				<?php $table->display(); ?>
			</form>
			<?php // The row action buttons post this form, each with its own address and nonce. ?>
			<form method="post" id="af-row-action" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden></form>
		</div>
		<?php
	}

	/**
	 * The four summary cards.
	 *
	 * @param array{leads: int, visits: int, visit_percent: int, median_low: int|null, median_high: int|null, delivered: int, retrying: int} $stats Numbers.
	 */
	private function render_cards( array $stats ): void {
		$webhook_set = '' !== $this->plugin->settings()->webhook_url();
		?>
		<ul class="af-cards">
			<li class="af-card">
				<span class="af-card__label"><?php esc_html_e( 'Leads this month', 'af-estimates' ); ?></span>
				<span class="af-card__value"><?php echo esc_html( number_format_i18n( $stats['leads'] ) ); ?></span>
			</li>
			<li class="af-card">
				<span class="af-card__label"><?php esc_html_e( 'Site visits booked', 'af-estimates' ); ?></span>
				<span class="af-card__value">
					<?php echo esc_html( number_format_i18n( $stats['visits'] ) ); ?>
					<?php /* translators: %d: percent. */ ?>
					<span class="af-card__note"><?php echo esc_html( sprintf( __( '%d%% of leads', 'af-estimates' ), $stats['visit_percent'] ) ); ?></span>
				</span>
			</li>
			<li class="af-card">
				<span class="af-card__label"><?php esc_html_e( 'Typical estimate', 'af-estimates' ); ?></span>
				<span class="af-card__value">
					<?php
					echo esc_html(
						null !== $stats['median_low'] && null !== $stats['median_high']
							? Money::short_range( $stats['median_low'], $stats['median_high'] )
							: __( 'None yet', 'af-estimates' )
					);
					?>
				</span>
			</li>
			<li class="af-card">
				<span class="af-card__label"><?php esc_html_e( 'Sent to webhook', 'af-estimates' ); ?></span>
				<span class="af-card__value">
					<?php
					/* translators: 1: leads delivered, 2: leads this month. */
					echo esc_html( sprintf( __( '%1$s of %2$s', 'af-estimates' ), number_format_i18n( $stats['delivered'] ), number_format_i18n( $stats['leads'] ) ) );
					?>
					<?php if ( ! $webhook_set ) : ?>
						<span class="af-card__note"><?php esc_html_e( 'no webhook set', 'af-estimates' ); ?></span>
					<?php elseif ( $stats['retrying'] > 0 ) : ?>
						<?php /* translators: %s: number of leads still being sent. */ ?>
						<span class="af-card__note af-card__note--alert"><?php echo esc_html( sprintf( __( '%s retrying', 'af-estimates' ), number_format_i18n( $stats['retrying'] ) ) ); ?></span>
					<?php endif; ?>
				</span>
			</li>
		</ul>
		<?php
	}

	/**
	 * The list table.
	 */
	private function table(): Leads_List_Table {
		return new Leads_List_Table( $this->plugin->leads(), $this->plugin->events(), $this->plugin->price_book() );
	}
}
