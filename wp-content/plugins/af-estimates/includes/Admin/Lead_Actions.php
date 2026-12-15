<?php
/**
 * Form and link handlers for leads.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Admin;

use AlderFinch\Estimates\Csv;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Labels;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Handlers on admin-post.php: status and notes, mark contacted, resend the webhook, delete, and the CSV and personal
 * data downloads. Each one checks the capability and its nonce first, and redirects back with a notice.
 *
 * @phpstan-import-type Lead from Lead_Repository
 * @phpstan-import-type Query from Lead_Repository
 */
final class Lead_Actions {

	public const SAVE         = 'af_estimates_save_lead';
	public const CONTACTED    = 'af_estimates_mark_contacted';
	public const QUEUE_RESEND = 'af_estimates_queue_webhook';
	public const RESEND_NOW   = 'af_estimates_resend_webhook';
	public const DELETE       = 'af_estimates_delete_lead';
	public const EXPORT_CSV   = 'af_estimates_export_leads';
	public const EXPORT_DATA  = 'af_estimates_export_person';

	public const MAX_NOTES = 5000;

	/**
	 * The plugin's services.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Creates the handlers.
	 *
	 * @param Plugin $plugin The plugin's services.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers the admin-post.php actions.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::SAVE, array( $this, 'save' ) );
		add_action( 'admin_post_' . self::CONTACTED, array( $this, 'mark_contacted' ) );
		add_action( 'admin_post_' . self::QUEUE_RESEND, array( $this, 'queue_resend' ) );
		add_action( 'admin_post_' . self::RESEND_NOW, array( $this, 'resend_now' ) );
		add_action( 'admin_post_' . self::DELETE, array( $this, 'delete' ) );
		add_action( 'admin_post_' . self::EXPORT_CSV, array( $this, 'export_csv' ) );
		add_action( 'admin_post_' . self::EXPORT_DATA, array( $this, 'export_person' ) );
	}

	/**
	 * Saves the status and notes from the lead page.
	 */
	public function save(): void {
		$lead   = $this->authorized_lead( self::SAVE );
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in Admin::authorize().
		$notes  = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in Admin::authorize().

		if ( ! in_array( $status, Lead_Repository::STATUSES, true ) ) {
			Notices::add( esc_html__( 'Choose a status from the list.', 'af-estimates' ), 'error' );
			$this->redirect( self::lead_url( $lead['id'] ) );
		}

		if ( mb_strlen( $notes ) > self::MAX_NOTES ) {
			/* translators: %s: maximum number of characters. */
			Notices::add( esc_html( sprintf( __( 'Keep the notes to %s characters or fewer.', 'af-estimates' ), number_format_i18n( self::MAX_NOTES ) ) ), 'error' );
			$this->redirect( self::lead_url( $lead['id'] ) );
		}

		$this->set_status( $lead, $status );
		$this->plugin->leads()->update( $lead['id'], array( 'notes' => $notes ) );

		Notices::add( esc_html__( 'Lead saved.', 'af-estimates' ) );
		$this->redirect( self::lead_url( $lead['id'] ) );
	}

	/**
	 * The "Mark contacted" row action.
	 */
	public function mark_contacted(): void {
		$lead = $this->authorized_lead( self::CONTACTED );
		$this->set_status( $lead, 'contacted' );

		/* translators: %s: visitor's name. */
		Notices::add( esc_html( sprintf( __( '%s marked as contacted.', 'af-estimates' ), $lead['name'] ) ) );
		$this->redirect( $this->list_url() );
	}

	/**
	 * The "Resend" row action: schedules a fresh send.
	 */
	public function queue_resend(): void {
		$lead = $this->authorized_lead( self::QUEUE_RESEND );

		if ( 'not_a_job' === $lead['status'] ) {
			Notices::add( esc_html__( 'Leads marked “Not a job” are not sent to the webhook.', 'af-estimates' ), 'error' );
		} else {
			$this->plugin->webhooks()->queue( $lead['id'] );
			/* translators: %s: visitor's name. */
			Notices::add( esc_html( sprintf( __( '%s will be sent to the webhook again in a moment.', 'af-estimates' ), $lead['name'] ) ) );
		}

		$this->redirect( $this->list_url() );
	}

	/**
	 * The "Resend now" button on the lead page: sends and reports the answer.
	 */
	public function resend_now(): void {
		$lead   = $this->authorized_lead( self::RESEND_NOW );
		$result = 'not_a_job' === $lead['status'] ? null : $this->plugin->webhooks()->resend_now( $lead['id'] );

		if ( null === $result ) {
			Notices::add( esc_html__( 'Nothing was sent: add a webhook URL in Estimates → Settings, and check the lead is not marked “Not a job”.', 'af-estimates' ), 'error' );
		} elseif ( $result['ok'] ) {
			/* translators: 1: HTTP status and reason, 2: milliseconds. */
			Notices::add( sprintf( esc_html__( 'Sent. The webhook answered %1$s in %2$s ms.', 'af-estimates' ), '<strong>' . esc_html( $result['status'] . ' ' . $result['reason'] ) . '</strong>', esc_html( number_format_i18n( $result['duration_ms'] ) ) ) );
		} else {
			Notices::add( self::failure_html( $result ) . ' ' . esc_html__( 'It will be retried automatically.', 'af-estimates' ), 'error' );
		}

		$this->redirect( self::lead_url( $lead['id'] ) );
	}

	/**
	 * Deletes a lead after the confirmation screen.
	 */
	public function delete(): void {
		$lead = $this->authorized_lead( self::DELETE );
		$this->plugin->leads()->delete( array( $lead['id'] ) );

		/* translators: %s: visitor's name. */
		Notices::add( esc_html( sprintf( __( 'The lead from %s was deleted.', 'af-estimates' ), $lead['name'] ) ) );
		$this->redirect( Admin::url( Admin::LEADS_PAGE ) );
	}

	/**
	 * Downloads the leads that match the list's filters as CSV.
	 */
	public function export_csv(): void {
		Admin::authorize( self::EXPORT_CSV, false );

		Csv::download( 'leads-' . wp_date( 'Y-m-d' ) . '.csv', $this->leads_csv( Leads_List_Table::query_from_request() ) );
	}

	/**
	 * The leads matching a query as CSV text, one row per lead, read in pages so a long list stays light.
	 *
	 * @param Query $query Filters and order.
	 */
	public function leads_csv( array $query ): string {
		$book              = $this->plugin->price_book();
		$query['page']     = 1;
		$query['per_page'] = 200;
		$lines             = array(
			Csv::line(
				array(
					__( 'Reference', 'af-estimates' ),
					__( 'Received', 'af-estimates' ),
					__( 'Name', 'af-estimates' ),
					__( 'Email', 'af-estimates' ),
					__( 'Phone', 'af-estimates' ),
					__( 'ZIP', 'af-estimates' ),
					__( 'Project', 'af-estimates' ),
					__( 'Description', 'af-estimates' ),
					__( 'Estimate low', 'af-estimates' ),
					__( 'Estimate high', 'af-estimates' ),
					__( 'Pricing', 'af-estimates' ),
					__( 'Status', 'af-estimates' ),
					__( 'Webhook', 'af-estimates' ),
					__( 'Notes', 'af-estimates' ),
				)
			),
		);

		do {
			$rows  = $this->plugin->leads()->search( $query )['rows'];
			$count = count( $rows );

			foreach ( $rows as $lead ) {
				$lines[] = Csv::line(
					array(
						$lead['reference'],
						Privacy::local_time( $lead['created_at'] ),
						$lead['name'],
						$lead['email'],
						$lead['phone'],
						$lead['zip'],
						$book->project_type_label( $lead['project_type'] ),
						$lead['description'],
						null === $lead['estimate_low'] ? '' : (string) $lead['estimate_low'],
						null === $lead['estimate_high'] ? '' : (string) $lead['estimate_high'],
						$lead['pricing'],
						Labels::of( Labels::statuses(), $lead['status'] ),
						Labels::of( Labels::webhook_statuses(), $lead['webhook_status'] ),
						$lead['notes'],
					)
				);
			}

			++$query['page'];
		} while ( $count === $query['per_page'] );

		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Downloads every lead from the lead's email address as JSON, with the same fields as the personal data export.
	 */
	public function export_person(): void {
		$lead    = $this->authorized_lead( self::EXPORT_DATA, false );
		$privacy = $this->plugin->privacy();
		$export  = array();

		foreach ( $this->plugin->leads()->find_by_email( $lead['email'], 1000 ) as $row ) {
			$fields = array();

			foreach ( $privacy->export_fields( $row ) as $field ) {
				$fields[ $field['name'] ] = $field['value'];
			}

			$export[] = $fields;
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'estimate-requests-' . $lead['reference'] . '.json' ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download, not HTML.
		exit;
	}

	/**
	 * Changes a lead's status and logs the change.
	 *
	 * @param Lead   $lead   The lead.
	 * @param string $status New status.
	 */
	public function set_status( array $lead, string $status ): void {
		if ( $lead['status'] === $status || ! in_array( $status, Lead_Repository::STATUSES, true ) ) {
			return;
		}

		$this->plugin->leads()->update( $lead['id'], array( 'status' => $status ) );
		$this->plugin->events()->add(
			$lead['id'],
			'status_change',
			array(
				'from' => $lead['status'],
				'to'   => $status,
				'by'   => wp_get_current_user()->display_name,
			)
		);
	}

	/**
	 * The lead page URL.
	 *
	 * @param int $lead_id Lead id.
	 */
	public static function lead_url( int $lead_id ): string {
		return Admin::url( Admin::LEADS_PAGE, array( 'lead' => $lead_id ) );
	}

	/**
	 * A failed webhook result as notice HTML.
	 *
	 * @param array{ok: bool, status: int, reason: string, duration_ms: int, error: string} $result Result.
	 */
	public static function failure_html( array $result ): string {
		if ( 0 === $result['status'] ) {
			/* translators: %s: error message. */
			return esc_html( sprintf( __( 'The webhook couldn’t be reached: %s', 'af-estimates' ), $result['error'] ) );
		}

		return sprintf(
			/* translators: 1: HTTP status and reason, 2: milliseconds. */
			esc_html__( 'The webhook answered %1$s in %2$s ms.', 'af-estimates' ),
			'<strong>' . esc_html( $result['status'] . ' ' . $result['reason'] ) . '</strong>',
			esc_html( number_format_i18n( $result['duration_ms'] ) )
		);
	}

	/**
	 * The nonce action for one lead's action, so a nonce taken from one lead's page can't act on another lead.
	 *
	 * @param string $action  One of the class constants.
	 * @param int    $lead_id Lead id.
	 */
	public static function nonce_action( string $action, int $lead_id ): string {
		return $action . '_' . $lead_id;
	}

	/**
	 * Checks the user, the method and the lead's own nonce, then returns the lead, or a 404 page.
	 *
	 * @param string $action       One of the class constants.
	 * @param bool   $changes_data Whether the action changes data (POST only).
	 * @return Lead
	 */
	private function authorized_lead( string $action, bool $changes_data = true ): array {
		$id = isset( $_REQUEST['lead'] ) ? absint( $_REQUEST['lead'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked next, for this id.

		Admin::authorize( self::nonce_action( $action, $id ), $changes_data );

		$lead = $this->plugin->leads()->find( $id );

		if ( null === $lead ) {
			wp_die( esc_html__( 'That lead no longer exists.', 'af-estimates' ), '', array( 'response' => 404 ) );
		}

		return $lead;
	}

	/**
	 * Back to the list the user came from, or the leads page.
	 */
	private function list_url(): string {
		$referer = wp_get_referer();

		return false !== $referer && str_contains( $referer, 'page=' . Admin::LEADS_PAGE ) ? $referer : Admin::url( Admin::LEADS_PAGE );
	}

	/**
	 * Redirects within the admin and ends the request.
	 *
	 * @param string $url Where to go.
	 */
	private function redirect( string $url ): never {
		wp_safe_redirect( $url );
		exit;
	}
}
