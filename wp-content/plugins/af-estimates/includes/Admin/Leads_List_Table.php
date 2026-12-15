<?php
/**
 * The leads list.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Admin;

use AlderFinch\Estimates\Data\Event_Repository;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Http\Webhook_Dispatcher;
use AlderFinch\Estimates\Labels;
use AlderFinch\Estimates\Money;
use AlderFinch\Estimates\Pricing\Price_Book;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Leads with status views, search, project type and webhook filters, sorting and bulk actions.
 *
 * @phpstan-import-type Lead from Lead_Repository
 * @phpstan-import-type Query from Lead_Repository
 */
final class Leads_List_Table extends \WP_List_Table {

	public const PER_PAGE = 20;

	/**
	 * Stores leads.
	 *
	 * @var Lead_Repository
	 */
	private Lead_Repository $leads;

	/**
	 * Stores webhook attempts.
	 *
	 * @var Event_Repository
	 */
	private Event_Repository $events;

	/**
	 * Project type names.
	 *
	 * @var Price_Book
	 */
	private Price_Book $book;

	/**
	 * Leads per status, plus "all".
	 *
	 * @var array<string, int>
	 */
	private array $counts = array();

	/**
	 * Creates the table.
	 *
	 * @param Lead_Repository  $leads  Stores leads.
	 * @param Event_Repository $events Stores webhook attempts.
	 * @param Price_Book       $book   Project type names.
	 */
	public function __construct( Lead_Repository $leads, Event_Repository $events, Price_Book $book ) {
		parent::__construct(
			array(
				'singular' => 'lead',
				'plural'   => 'leads',
				'ajax'     => false,
			)
		);

		$this->leads  = $leads;
		$this->events = $events;
		$this->book   = $book;
	}

	/**
	 * The filters, search and order in the current request.
	 *
	 * @return Query
	 */
	public static function query_from_request(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$query = array(
			'status'         => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'project_type'   => isset( $_GET['project_type'] ) ? sanitize_key( wp_unslash( $_GET['project_type'] ) ) : '',
			'webhook_status' => isset( $_GET['webhook'] ) ? sanitize_key( wp_unslash( $_GET['webhook'] ) ) : '',
			'search'         => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'orderby'        => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created_at',
			'order'          => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc',
		);
		// phpcs:enable

		return $query;
	}

	/**
	 * Loads the page of leads to show.
	 */
	public function prepare_items(): void {
		$query  = self::query_from_request();
		$result = $this->leads->search(
			$query + array(
				'per_page' => self::PER_PAGE,
				'page'     => $this->get_pagenum(),
			)
		);

		$this->items  = $result['rows'];
		$this->counts = $this->leads->status_counts();

		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => self::PER_PAGE,
				'total_pages' => (int) ceil( $result['total'] / self::PER_PAGE ),
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'name' );
	}

	/**
	 * Columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'       => '<input type="checkbox" />',
			'name'     => __( 'Name', 'af-estimates' ),
			'project'  => __( 'Project', 'af-estimates' ),
			'estimate' => __( 'Estimate', 'af-estimates' ),
			'status'   => __( 'Status', 'af-estimates' ),
			'webhook'  => __( 'Webhook', 'af-estimates' ),
			'received' => __( 'Received', 'af-estimates' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	protected function get_sortable_columns(): array {
		return array(
			'name'     => array( 'name', false ),
			'estimate' => array( 'estimate_low', true ),
			'status'   => array( 'status', false ),
			'received' => array( 'created_at', true ),
		);
	}

	/**
	 * Status views with counts.
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		$current = self::query_from_request()['status'] ?? '';
		$labels  = array( 'all' => __( 'All', 'af-estimates' ) ) + Labels::statuses();
		$views   = array();

		foreach ( $labels as $status => $label ) {
			$is_current = 'all' === $status ? '' === $current : $current === $status;
			$url        = 'all' === $status ? Admin::url( Admin::LEADS_PAGE ) : Admin::url( Admin::LEADS_PAGE, array( 'status' => $status ) );

			$views[ $status ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$is_current ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $this->counts[ $status ] ?? 0 ) )
			);
		}

		return $views;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions(): array {
		return array(
			'mark_contacted' => __( 'Mark contacted', 'af-estimates' ),
			'resend_webhook' => __( 'Resend webhook', 'af-estimates' ),
			'delete'         => __( 'Delete', 'af-estimates' ),
		);
	}

	/**
	 * Project type and webhook filters above the table.
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}

		$query = self::query_from_request();
		?>
		<div class="alignleft actions">
			<label for="af-filter-project-type" class="screen-reader-text"><?php esc_html_e( 'Project type', 'af-estimates' ); ?></label>
			<select name="project_type" id="af-filter-project-type">
				<option value=""><?php esc_html_e( 'All project types', 'af-estimates' ); ?></option>
				<?php foreach ( $this->book->project_types() as $slug => $label ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $query['project_type'] ?? '', $slug ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label for="af-filter-webhook" class="screen-reader-text"><?php esc_html_e( 'Webhook', 'af-estimates' ); ?></label>
			<select name="webhook" id="af-filter-webhook">
				<option value=""><?php esc_html_e( 'Any webhook status', 'af-estimates' ); ?></option>
				<?php foreach ( Labels::webhook_statuses() as $status => $label ) : ?>
					<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $query['webhook_status'] ?? '', $status ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'af-estimates' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	/**
	 * The message when no lead matches.
	 */
	public function no_items(): void {
		esc_html_e( 'No leads match. New requests from the estimate form show up here.', 'af-estimates' );
	}

	/**
	 * Checkbox column.
	 *
	 * @param Lead $item Lead.
	 */
	protected function column_cb( $item ): string {
		return sprintf(
			'<label class="screen-reader-text" for="af-lead-%1$d">%2$s</label><input type="checkbox" id="af-lead-%1$d" name="lead[]" value="%1$d" />',
			$item['id'],
			/* translators: %s: visitor's name. */
			esc_html( sprintf( __( 'Select %s', 'af-estimates' ), $item['name'] ) )
		);
	}

	/**
	 * Name column with row actions.
	 *
	 * @param Lead $item Lead.
	 */
	protected function column_name( array $item ): string {
		// Every row has the same actions, so each names its lead for screen reader and voice users.
		$whose   = sprintf( '<span class="screen-reader-text"> %s</span>', esc_html( $item['name'] . ' ' . $item['reference'] ) );
		$actions = array(
			'view' => sprintf( '<a href="%s">%s%s</a>', esc_url( Lead_Actions::lead_url( $item['id'] ) ), esc_html__( 'View', 'af-estimates' ), $whose ),
		);

		if ( 'contacted' !== $item['status'] ) {
			$actions['contacted'] = self::action_button( Lead_Actions::CONTACTED, $item['id'], __( 'Mark contacted', 'af-estimates' ), $whose );
		}

		if ( 'not_a_job' !== $item['status'] ) {
			$actions['resend'] = self::action_button( Lead_Actions::QUEUE_RESEND, $item['id'], __( 'Resend', 'af-estimates' ), $whose );
		}

		$actions['delete'] = sprintf(
			'<a href="%s" class="af-delete-link">%s%s</a>',
			esc_url(
				Admin::url(
					Admin::LEADS_PAGE,
					array(
						'lead'    => $item['id'],
						'confirm' => 'delete',
					)
				)
			),
			esc_html__( 'Delete', 'af-estimates' ),
			$whose
		);

		return sprintf(
			'<a class="row-title" href="%1$s">%2$s</a>%3$s',
			esc_url( Lead_Actions::lead_url( $item['id'] ) ),
			esc_html( $item['name'] ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * A row action that changes the lead: a button that posts the page's row action form to admin-post.php, with the
	 * lead's own nonce.
	 *
	 * @param string $action  Lead action.
	 * @param int    $lead_id Lead id.
	 * @param string $label   Button text.
	 * @param string $whose   Screen reader text naming the lead (HTML).
	 */
	private static function action_button( string $action, int $lead_id, string $label, string $whose ): string {
		return sprintf(
			'<button type="submit" form="af-row-action" class="button-link" formaction="%1$s">%2$s%3$s</button>',
			esc_url( Admin::action_url( $action, array( 'lead' => $lead_id ), Lead_Actions::nonce_action( $action, $lead_id ) ) ),
			esc_html( $label ),
			$whose
		);
	}

	/**
	 * Project column: type and a short summary.
	 *
	 * @param Lead $item Lead.
	 */
	protected function column_project( array $item ): string {
		return sprintf(
			'%1$s<span class="af-subline">%2$s</span>',
			esc_html( $this->book->project_type_label( $item['project_type'] ) ),
			esc_html( self::summary( $item ) )
		);
	}

	/**
	 * Estimate column.
	 *
	 * @param Lead $item Lead.
	 */
	protected function column_estimate( array $item ): string {
		if ( 'ai' === $item['pricing'] && null !== $item['estimate_low'] && null !== $item['estimate_high'] ) {
			return '<span class="af-amount">' . esc_html( Money::range( $item['estimate_low'], $item['estimate_high'] ) ) . '</span>';
		}

		if ( 'by_hand' === $item['pricing'] ) {
			return sprintf(
				'<span class="af-by-hand">%1$s</span><span class="af-subline">%2$s</span>',
				esc_html__( 'Price by hand', 'af-estimates' ),
				esc_html( self::by_hand_reason( $item ) )
			);
		}

		return '<span class="af-muted">' . esc_html__( 'Not priced', 'af-estimates' ) . '</span>';
	}

	/**
	 * Status column.
	 *
	 * @param Lead $item Lead.
	 */
	protected function column_status( array $item ): string {
		return self::status_pill( $item['status'] );
	}

	/**
	 * Webhook column.
	 *
	 * @param Lead $item Lead.
	 */
	protected function column_webhook( array $item ): string {
		$status = $item['webhook_status'];

		if ( 'not_sent' === $status || 'pending' === $status ) {
			return '<span class="af-muted">' . esc_html( Labels::of( Labels::webhook_statuses(), $status ) ) . '</span>';
		}

		if ( 'delivered' === $status ) {
			return '<span class="af-webhook af-webhook--ok">' . esc_html__( 'Delivered', 'af-estimates' ) . '</span>';
		}

		$last   = $this->events->latest( $item['id'], 'webhook_attempt' );
		$detail = array();

		if ( null !== $last ) {
			$code     = (int) ( $last['data']['status'] ?? 0 );
			$detail[] = $code > 0
				/* translators: %d: HTTP status code. */
				? sprintf( __( 'HTTP %d', 'af-estimates' ), $code )
				: __( 'No answer', 'af-estimates' );

			$next = (string) ( $last['data']['next_retry_at'] ?? '' );
			if ( 'retrying' === $status && '' !== $next ) {
				/* translators: %s: time of the next try. */
				$detail[] = sprintf( __( 'next at %s', 'af-estimates' ), wp_date( (string) get_option( 'time_format' ), (int) strtotime( $next . ' UTC' ) ) );
			}
		}

		$label = 'retrying' === $status
			/* translators: 1: retry number, 2: number of retries. */
			? sprintf( __( 'Failed, retry %1$d of %2$d', 'af-estimates' ), $item['webhook_attempts'], count( Webhook_Dispatcher::RETRY_MINUTES ) )
			/* translators: %d: number of tries. */
			: sprintf( __( 'Failed after %d tries', 'af-estimates' ), $item['webhook_attempts'] );

		return sprintf(
			'<span class="af-webhook af-webhook--failed">%1$s</span><span class="af-subline">%2$s</span>',
			esc_html( $label ),
			esc_html( implode( ' · ', $detail ) )
		);
	}

	/**
	 * Received column: date and time in the site's time zone.
	 *
	 * @param Lead $item Lead.
	 */
	protected function column_received( array $item ): string {
		$timestamp = (int) strtotime( $item['created_at'] . ' UTC' );

		return sprintf(
			'<time datetime="%1$s">%2$s<span class="af-subline">%3$s</span></time>',
			esc_attr( gmdate( 'c', $timestamp ) ),
			esc_html( (string) wp_date( 'M j, Y', $timestamp ) ),
			esc_html( (string) wp_date( (string) get_option( 'time_format' ), $timestamp ) )
		);
	}

	/**
	 * A short line about the job: the assistant's summary, or the start of the description.
	 *
	 * @param Lead $lead Lead.
	 */
	public static function summary( array $lead ): string {
		$estimate = Lead_Repository::decode( $lead['estimate'] );
		$summary  = is_string( $estimate['summary'] ?? null ) ? $estimate['summary'] : '';

		if ( '' !== $summary ) {
			return $summary;
		}

		$excerpt = wp_html_excerpt( $lead['description'], 40, '…' );

		return 'not_a_job' === $lead['status'] ? '“' . $excerpt . '”' : $excerpt;
	}

	/**
	 * Why a lead is priced by hand, in the owner's words.
	 *
	 * @param Lead $lead Lead.
	 */
	public static function by_hand_reason( array $lead ): string {
		$meta  = Lead_Repository::decode( $lead['ai_meta'] );
		$error = is_string( $meta['error'] ?? null ) ? $meta['error'] : '';

		if ( 'unavailable' === $lead['pricing_reason'] && '' !== $error ) {
			return Labels::of( Labels::assistant_errors(), $error );
		}

		return Labels::of( Labels::pricing_reasons(), $lead['pricing_reason'] );
	}

	/**
	 * A coloured status label.
	 *
	 * @param string $status Lead status.
	 */
	public static function status_pill( string $status ): string {
		return sprintf(
			'<span class="af-pill af-pill--%1$s">%2$s</span>',
			esc_attr( str_replace( '_', '-', $status ) ),
			esc_html( Labels::of( Labels::statuses(), $status ) )
		);
	}
}
