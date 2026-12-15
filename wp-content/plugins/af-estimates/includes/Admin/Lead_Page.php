<?php
/**
 * One lead.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Admin;

use AlderFinch\Estimates\Ai\Models;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Http\Webhook_Dispatcher;
use AlderFinch\Estimates\Labels;
use AlderFinch\Estimates\Money;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Retention;

defined( 'ABSPATH' ) || exit;

/**
 * What the visitor asked for, the estimate with its price-book keys, the webhook log with the signed payload, the
 * AI call, status and notes, and the privacy tools.
 *
 * @phpstan-import-type Lead from Lead_Repository
 * @phpstan-import-type Event from \AlderFinch\Estimates\Data\Event_Repository
 */
final class Lead_Page {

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
	 * Draws the lead, or the delete confirmation.
	 *
	 * @param int  $lead_id        Lead id.
	 * @param bool $confirm_delete Whether to ask before deleting.
	 */
	public function render( int $lead_id, bool $confirm_delete = false ): void {
		$lead = $this->plugin->leads()->find( $lead_id );

		if ( null === $lead ) {
			?>
			<div class="wrap af-admin">
				<h1><?php esc_html_e( 'Lead not found', 'af-estimates' ); ?></h1>
				<p><?php esc_html_e( 'That lead no longer exists. It may have been deleted, or removed after the retention period.', 'af-estimates' ); ?></p>
				<p><a href="<?php echo esc_url( Admin::url( Admin::LEADS_PAGE ) ); ?>"><?php esc_html_e( '← All leads', 'af-estimates' ); ?></a></p>
			</div>
			<?php
			return;
		}

		if ( $confirm_delete ) {
			$this->render_delete_confirmation( $lead );
			return;
		}

		$book     = $this->plugin->price_book();
		$received = (int) strtotime( $lead['created_at'] . ' UTC' );
		?>
		<div class="wrap af-admin af-lead">
			<p class="af-back"><a href="<?php echo esc_url( Admin::url( Admin::LEADS_PAGE ) ); ?>"><?php esc_html_e( '← All leads', 'af-estimates' ); ?></a></p>
			<h1 class="af-lead__title">
				<?php echo esc_html( $lead['name'] ); ?>
				<span class="af-lead__reference"><?php echo esc_html( $lead['reference'] ); ?></span>
				<?php echo Leads_List_Table::status_pill( $lead['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in status_pill(). ?>
			</h1>
			<p class="af-lead__meta">
				<?php
				echo esc_html(
					implode(
						' · ',
						array(
							$book->project_type_label( $lead['project_type'] ),
							/* translators: %s: date and time. */
							sprintf( __( 'received %s', 'af-estimates' ), wp_date( 'M j, Y, ' . (string) get_option( 'time_format' ), $received ) ),
						)
					)
				);
				?>
			</p>
			<?php Notices::render(); ?>

			<div class="af-lead__layout">
				<div class="af-lead__main">
					<?php
					$this->render_request( $lead );
					$this->render_estimate( $lead );
					$this->render_webhook( $lead );
					?>
				</div>
				<div class="af-lead__aside">
					<?php
					$this->render_status_form( $lead );
					$this->render_ai_call( $lead );
					$this->render_privacy( $lead );
					?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * "What they asked for".
	 *
	 * @param Lead $lead Lead.
	 */
	private function render_request( array $lead ): void {
		$answers = Lead_Repository::decode( $lead['answers'] );
		$rows    = array(
			__( 'ZIP', 'af-estimates' )        => $lead['zip'],
			__( 'Home built', 'af-estimates' ) => Labels::of( Labels::home_built(), $lead['home_built'] ),
			__( 'Start', 'af-estimates' )      => Labels::of( Labels::start(), $lead['start_window'] ),
			__( 'Finishes', 'af-estimates' )   => Labels::of( Labels::finish(), $lead['finish'] ),
		);
		?>
		<section class="af-box" aria-labelledby="af-request-heading">
			<h2 class="af-box__header" id="af-request-heading"><?php esc_html_e( 'What they asked for', 'af-estimates' ); ?></h2>
			<div class="af-box__body">
				<blockquote class="af-quote"><?php echo nl2br( esc_html( $lead['description'] ) ); ?></blockquote>
				<table class="af-kv">
					<tr>
						<th scope="row"><?php esc_html_e( 'Email', 'af-estimates' ); ?></th>
						<td><a href="<?php echo esc_url( 'mailto:' . $lead['email'] ); ?>"><?php echo esc_html( $lead['email'] ); ?></a></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Phone', 'af-estimates' ); ?></th>
						<td>
							<?php if ( '' !== $lead['phone'] ) : ?>
								<a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $lead['phone'] ) ); ?>"><?php echo esc_html( $lead['phone'] ); ?></a>
							<?php else : ?>
								<span class="af-muted"><?php esc_html_e( 'Not given', 'af-estimates' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
					<?php foreach ( $rows as $label => $value ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( (string) $label ); ?></th>
							<td><?php echo esc_html( $value ); ?></td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Answers', 'af-estimates' ); ?></th>
						<td>
							<?php if ( array() === $answers ) : ?>
								<span class="af-muted"><?php esc_html_e( 'None', 'af-estimates' ); ?></span>
							<?php else : ?>
								<ul class="af-plain-list">
									<?php foreach ( $answers as $question => $answer ) : ?>
										<li><?php echo esc_html( (string) $question ); ?> <strong><?php echo esc_html( is_scalar( $answer ) ? (string) $answer : '' ); ?></strong></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>
		</section>
		<?php
	}

	/**
	 * "Estimate" with the price-book lines and the three lists.
	 *
	 * @param Lead $lead Lead.
	 */
	private function render_estimate( array $lead ): void {
		$estimate = Lead_Repository::decode( $lead['estimate'] );
		$priced   = 'ai' === $lead['pricing'] && null !== $lead['estimate_low'] && null !== $lead['estimate_high'] && array() !== $estimate;
		?>
		<section class="af-box" aria-labelledby="af-estimate-heading">
			<h2 class="af-box__header af-box__header--split" id="af-estimate-heading">
				<span><?php esc_html_e( 'Estimate', 'af-estimates' ); ?></span>
				<?php if ( $priced ) : ?>
					<span class="af-amount"><?php echo esc_html( Money::range( (int) $lead['estimate_low'], (int) $lead['estimate_high'], ' – ' ) ); ?></span>
				<?php elseif ( 'by_hand' === $lead['pricing'] ) : ?>
					<span class="af-by-hand"><?php esc_html_e( 'Price by hand', 'af-estimates' ); ?></span>
				<?php else : ?>
					<span class="af-muted"><?php esc_html_e( 'Not priced', 'af-estimates' ); ?></span>
				<?php endif; ?>
			</h2>
			<div class="af-box__body">
				<?php if ( ! $priced ) : ?>
					<p>
						<?php
						if ( 'by_hand' === $lead['pricing'] ) {
							/* translators: %s: reason. */
							echo esc_html( sprintf( __( 'No estimate was shown to the visitor (%s). They were told someone would price it by hand and reply.', 'af-estimates' ), Leads_List_Table::by_hand_reason( $lead ) ) );
						} else {
							esc_html_e( 'The assistant judged that this request isn’t a remodelling job, so it wasn’t priced or sent to the webhook.', 'af-estimates' );
						}
						?>
					</p>
				<?php else : ?>
					<?php $this->render_estimate_table( $estimate ); ?>
					<p class="af-note"><?php esc_html_e( 'Claude picked the items and amounts from the visitor’s words. The plugin took every price from the price book and did the sums, so a price can’t be invented.', 'af-estimates' ); ?></p>
					<?php $this->render_estimate_lists( $estimate, $lead ); ?>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * The priced lines.
	 *
	 * @param array<string, mixed> $estimate Stored estimate.
	 */
	private function render_estimate_table( array $estimate ): void {
		$items      = is_array( $estimate['items'] ?? null ) ? $estimate['items'] : array();
		$management = is_array( $estimate['management'] ?? null ) ? $estimate['management'] : array();
		$totals     = array(
			array(
				__( 'Subtotal', 'af-estimates' ),
				(int) ( $estimate['subtotal_low'] ?? 0 ),
				(int) ( $estimate['subtotal_high'] ?? 0 ),
			),
			array(
				/* translators: %d: percent. */
				sprintf( __( 'Project management (%d%%)', 'af-estimates' ), (int) ( $management['percent'] ?? 0 ) ),
				(int) ( $management['low'] ?? 0 ),
				(int) ( $management['high'] ?? 0 ),
			),
			array(
				/* translators: %s: rounding step, such as $100. */
				sprintf( __( 'Total, rounded to %s', 'af-estimates' ), Money::format( (int) ( $estimate['round_to'] ?? 1 ) ) ),
				(int) ( $estimate['low'] ?? 0 ),
				(int) ( $estimate['high'] ?? 0 ),
			),
		);
		?>
		<table class="af-table af-table--estimate">
			<caption class="screen-reader-text"><?php esc_html_e( 'Price book items in this estimate', 'af-estimates' ); ?></caption>
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Price book item', 'af-estimates' ); ?></th>
					<th scope="col" class="af-num"><?php esc_html_e( 'Qty', 'af-estimates' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Unit', 'af-estimates' ); ?></th>
					<th scope="col" class="af-num"><?php esc_html_e( 'Low', 'af-estimates' ); ?></th>
					<th scope="col" class="af-num"><?php esc_html_e( 'High', 'af-estimates' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $items as $item ) : ?>
					<?php
					if ( ! is_array( $item ) ) {
						continue;
					}
					?>
					<tr>
						<th scope="row">
							<?php echo esc_html( (string) ( $item['label'] ?? '' ) ); ?>
							<code class="af-key"><?php echo esc_html( (string) ( $item['key'] ?? '' ) ); ?></code>
							<?php if ( '' !== (string) ( $item['note'] ?? '' ) ) : ?>
								<span class="af-subline"><?php echo esc_html( (string) $item['note'] ); ?></span>
							<?php endif; ?>
						</th>
						<td class="af-num"><?php echo esc_html( number_format_i18n( (int) ( $item['quantity'] ?? 0 ) ) ); ?></td>
						<td><?php echo esc_html( Labels::of( Labels::units(), (string) ( $item['unit'] ?? '' ) ) ); ?></td>
						<td class="af-num"><?php echo esc_html( Money::format( (int) ( $item['low'] ?? 0 ) ) ); ?></td>
						<td class="af-num"><?php echo esc_html( Money::format( (int) ( $item['high'] ?? 0 ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<tfoot>
				<?php foreach ( $totals as $index => $total ) : ?>
					<tr<?php echo 2 === $index ? ' class="af-total"' : ''; ?>>
						<th scope="row" colspan="3"><?php echo esc_html( $total[0] ); ?></th>
						<td class="af-num"><?php echo esc_html( Money::format( $total[1] ) ); ?></td>
						<td class="af-num"><?php echo esc_html( Money::format( $total[2] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tfoot>
		</table>
		<?php
	}

	/**
	 * Assumed / Not included / Open questions.
	 *
	 * @param array<string, mixed> $estimate Stored estimate.
	 * @param Lead                 $lead     Lead, for the answers given.
	 */
	private function render_estimate_lists( array $estimate, array $lead ): void {
		$answers     = Lead_Repository::decode( $lead['answers'] );
		$assumptions = array();
		$excluded    = array();
		$questions   = array();

		foreach ( is_array( $estimate['assumptions'] ?? null ) ? $estimate['assumptions'] : array() as $line ) {
			if ( is_string( $line ) ) {
				$assumptions[] = $line;
			}
		}

		foreach ( is_array( $estimate['not_included'] ?? null ) ? $estimate['not_included'] : array() as $row ) {
			if ( is_array( $row ) ) {
				$price      = isset( $row['low'], $row['high'] ) ? ': ' . Money::unit_range( (int) $row['low'], (int) $row['high'] ) : '';
				$excluded[] = (string) ( $row['label'] ?? '' ) . $price;
			}
		}

		foreach ( is_array( $estimate['questions'] ?? null ) ? $estimate['questions'] : array() as $row ) {
			if ( is_array( $row ) && is_string( $row['question'] ?? null ) ) {
				$answer      = $answers[ $row['question'] ] ?? null;
				$questions[] = $row['question'] . ( is_string( $answer ) ? ' ' . sprintf( /* translators: %s: the visitor's answer. */ __( 'Answered: %s', 'af-estimates' ), $answer ) : '' );
			}
		}

		$columns = array(
			__( 'Assumed', 'af-estimates' )        => $assumptions,
			__( 'Not included', 'af-estimates' )   => $excluded,
			__( 'Open questions', 'af-estimates' ) => $questions,
		);
		?>
		<div class="af-columns">
			<?php foreach ( $columns as $heading => $lines ) : ?>
				<div>
					<h3><?php echo esc_html( (string) $heading ); ?></h3>
					<?php if ( array() === $lines ) : ?>
						<p class="af-muted"><?php esc_html_e( 'None', 'af-estimates' ); ?></p>
					<?php else : ?>
						<ul class="af-bullet-list">
							<?php foreach ( $lines as $line ) : ?>
								<li><?php echo esc_html( $line ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * "Sent to webhook": the attempts, the payload and "Resend now".
	 *
	 * @param Lead $lead Lead.
	 */
	private function render_webhook( array $lead ): void {
		$attempts = $this->plugin->events()->for_lead( $lead['id'], 'webhook_attempt' );
		$latest   = array() === $attempts ? null : $attempts[ count( $attempts ) - 1 ];
		$can_send = 'not_a_job' !== $lead['status'] && '' !== $this->plugin->settings()->webhook_url();
		?>
		<section class="af-box" aria-labelledby="af-webhook-heading">
			<div class="af-box__header af-box__header--split">
				<h2 id="af-webhook-heading"><?php esc_html_e( 'Sent to webhook', 'af-estimates' ); ?></h2>
				<?php if ( $can_send ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( Lead_Actions::RESEND_NOW ); ?>">
						<input type="hidden" name="lead" value="<?php echo esc_attr( (string) $lead['id'] ); ?>">
						<?php wp_nonce_field( Lead_Actions::nonce_action( Lead_Actions::RESEND_NOW, $lead['id'] ) ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Resend now', 'af-estimates' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
			<div class="af-box__body">
				<p class="af-webhook-state"><?php echo esc_html( $this->webhook_state( $lead, $latest ) ); ?></p>

				<?php if ( array() !== $attempts ) : ?>
					<table class="af-table">
						<caption class="screen-reader-text"><?php esc_html_e( 'Webhook attempts', 'af-estimates' ); ?></caption>
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'When', 'af-estimates' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Endpoint', 'af-estimates' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Result', 'af-estimates' ); ?></th>
								<th scope="col" class="af-num"><?php esc_html_e( 'Time', 'af-estimates' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $attempts as $event ) : ?>
								<?php
								$status = (int) ( $event['data']['status'] ?? 0 );
								$result = $status > 0
									? trim( $status . ' ' . (string) ( $event['data']['reason'] ?? '' ) )
									/* translators: %s: connection error. */
									: sprintf( __( 'No answer: %s', 'af-estimates' ), (string) ( $event['data']['error'] ?? '' ) );
								?>
								<tr>
									<td><?php echo esc_html( (string) wp_date( 'M j, ' . (string) get_option( 'time_format' ), (int) strtotime( $event['created_at'] . ' UTC' ) ) ); ?></td>
									<td><code class="af-break"><?php echo esc_html( (string) ( $event['data']['url'] ?? '' ) ); ?></code></td>
									<td class="<?php echo esc_attr( $status >= 200 && $status < 300 ? 'af-webhook--ok' : 'af-webhook--failed' ); ?>"><?php echo esc_html( $result ); ?></td>
									<?php /* translators: %s: milliseconds. */ ?>
									<td class="af-num"><?php echo esc_html( sprintf( __( '%s ms', 'af-estimates' ), number_format_i18n( (int) ( $event['data']['duration_ms'] ?? 0 ) ) ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<?php
				if ( 'not_a_job' !== $lead['status'] ) {
					$this->render_payload( $lead, $latest );
				}
				?>
			</div>
		</section>
		<?php
	}

	/**
	 * The sentence about where the webhook stands. It starts with the state's name.
	 *
	 * @param Lead       $lead   Lead.
	 * @param Event|null $latest The last attempt.
	 */
	private function webhook_state( array $lead, ?array $latest ): string {
		$status = (int) ( $latest['data']['status'] ?? 0 );
		$answer = $status > 0
			/* translators: %d: HTTP status code. */
			? sprintf( __( 'HTTP %d', 'af-estimates' ), $status )
			: __( 'no answer', 'af-estimates' );

		switch ( $lead['webhook_status'] ) {
			case 'delivered':
				/* translators: %s: HTTP status, such as HTTP 202. */
				return sprintf( __( 'Delivered: the webhook answered %s.', 'af-estimates' ), $answer );

			case 'retrying':
				$next = (string) ( $latest['data']['next_retry_at'] ?? '' );
				$time = '' !== $next ? (string) wp_date( (string) get_option( 'time_format' ), (int) strtotime( $next . ' UTC' ) ) : '';

				return sprintf(
					/* translators: 1: tries so far, 2: most tries, 3: HTTP status or "no answer", 4: time of the next try. */
					__( 'Retrying: try %1$d of %2$d got %3$s. Next try at %4$s.', 'af-estimates' ),
					$lead['webhook_attempts'],
					Webhook_Dispatcher::max_attempts(),
					$answer,
					$time
				);

			case 'failed':
				/* translators: 1: number of tries, 2: HTTP status or "no answer". */
				return sprintf( __( 'Failed after %1$d tries. The last one got %2$s. Use Resend now once the webhook is working.', 'af-estimates' ), $lead['webhook_attempts'], $answer );

			case 'pending':
				return __( 'Waiting to send. The first try runs within a minute of the lead arriving.', 'af-estimates' );

			default:
				return 'not_a_job' === $lead['status']
					? __( 'Not sent: requests that aren’t a job stay here.', 'af-estimates' )
					: __( 'Not sent: no webhook URL was set. Add one in Estimates → Settings, then use Resend now.', 'af-estimates' );
		}
	}

	/**
	 * The payload this lead sends, rebuilt from the lead (the history keeps only a hash of each body, not a second
	 * copy of the visitor's details), and how the last send proved itself.
	 *
	 * @param Lead       $lead   Lead.
	 * @param Event|null $latest The last attempt.
	 */
	private function render_payload( array $lead, ?array $latest ): void {
		$webhooks  = $this->plugin->webhooks();
		$body      = $webhooks->body( $webhooks->payload( $lead ) );
		$pretty    = (string) wp_json_encode( json_decode( $body, true ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$auth      = is_string( $latest['data']['auth'] ?? null ) ? $latest['data']['auth'] : '';
		$auth_text = array(
			'signed' => __( 'Last send: signed with X-Webhook-Timestamp and X-Signature (HMAC-SHA256 of the timestamp, a dot and the body).', 'af-estimates' ),
			'header' => __( 'Last send: the shared secret in X-Webhook-Secret.', 'af-estimates' ),
			'none'   => __( 'Last send: no shared secret was set, so nothing proved where it came from.', 'af-estimates' ),
		);
		?>
		<details class="af-payload">
			<summary><?php esc_html_e( 'Payload (n8n lead qualifier format)', 'af-estimates' ); ?></summary>
			<?php if ( isset( $auth_text[ $auth ] ) ) : ?>
				<p class="af-subline"><?php echo esc_html( $auth_text[ $auth ] ); ?></p>
			<?php endif; ?>
			<?php // Focusable, so keyboard users can scroll a payload longer than the box. ?>
			<pre class="af-code" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Payload JSON', 'af-estimates' ); ?>"><?php echo esc_html( $pretty ); ?></pre>
			<p class="af-subline"><?php esc_html_e( 'Sent as one line of JSON, built from the lead as it is now.', 'af-estimates' ); ?></p>
		</details>
		<?php
	}

	/**
	 * The status and notes form.
	 *
	 * @param Lead $lead Lead.
	 */
	private function render_status_form( array $lead ): void {
		?>
		<section class="af-box" aria-labelledby="af-status-heading">
			<h2 class="af-box__header" id="af-status-heading"><?php esc_html_e( 'Status', 'af-estimates' ); ?></h2>
			<form class="af-box__body af-stack" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( Lead_Actions::SAVE ); ?>">
				<input type="hidden" name="lead" value="<?php echo esc_attr( (string) $lead['id'] ); ?>">
				<?php wp_nonce_field( Lead_Actions::nonce_action( Lead_Actions::SAVE, $lead['id'] ) ); ?>
				<p>
					<label for="af-lead-status"><?php esc_html_e( 'Where is this lead?', 'af-estimates' ); ?></label>
					<select id="af-lead-status" name="status">
						<?php foreach ( Labels::statuses() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $lead['status'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="af-lead-notes"><?php esc_html_e( 'Notes for the team', 'af-estimates' ); ?></label>
					<textarea id="af-lead-notes" name="notes" rows="5" maxlength="<?php echo esc_attr( (string) Lead_Actions::MAX_NOTES ); ?>"><?php echo esc_textarea( $lead['notes'] ); ?></textarea>
				</p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'af-estimates' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/**
	 * The AI call: model, time, tokens, cost and request id.
	 *
	 * @param Lead $lead Lead.
	 */
	private function render_ai_call( array $lead ): void {
		$meta  = Lead_Repository::decode( $lead['ai_meta'] );
		$model = is_string( $meta['model'] ?? null ) ? $meta['model'] : '';
		$error = is_string( $meta['error'] ?? null ) ? $meta['error'] : '';
		?>
		<section class="af-box" aria-labelledby="af-ai-heading">
			<h2 class="af-box__header" id="af-ai-heading"><?php esc_html_e( 'AI call', 'af-estimates' ); ?></h2>
			<div class="af-box__body">
				<?php if ( '' === $model ) : ?>
					<p class="af-muted"><?php echo esc_html( $this->ai_not_called( $lead, $error ) ); ?></p>
				<?php else : ?>
					<?php
					$input  = (int) ( $meta['input_tokens'] ?? 0 );
					$output = (int) ( $meta['output_tokens'] ?? 0 );
					$cost   = Models::cost( $model, $input, $output );
					$rows   = array(
						__( 'Took', 'af-estimates' )   => sprintf( /* translators: %s: seconds. */ __( '%s s', 'af-estimates' ), number_format_i18n( ( (int) ( $meta['duration_ms'] ?? 0 ) ) / 1000, 1 ) ),
						__( 'Tokens', 'af-estimates' ) => sprintf( /* translators: 1: input tokens, 2: output tokens. */ __( '%1$s in · %2$s out', 'af-estimates' ), number_format_i18n( $input ), number_format_i18n( $output ) ),
						__( 'Cost', 'af-estimates' )   => null !== $cost ? Money::cost( $cost ) : __( 'Unknown model price', 'af-estimates' ),
					);

					if ( '' !== $error ) {
						$rows[ __( 'Result', 'af-estimates' ) ] = Labels::of( Labels::assistant_errors(), $error );
					}
					?>
					<table class="af-kv">
						<tr>
							<th scope="row"><?php esc_html_e( 'Model', 'af-estimates' ); ?></th>
							<td><code><?php echo esc_html( $model ); ?></code></td>
						</tr>
						<?php foreach ( $rows as $label => $value ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( (string) $label ); ?></th>
								<td><?php echo esc_html( $value ); ?></td>
							</tr>
						<?php endforeach; ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Request', 'af-estimates' ); ?></th>
							<td><code class="af-break"><?php echo esc_html( (string) ( $meta['request_id'] ?? '' ) ); ?></code></td>
						</tr>
					</table>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * Why there is no AI call to show.
	 *
	 * @param Lead   $lead  Lead.
	 * @param string $error Error code from the call, if any.
	 */
	private function ai_not_called( array $lead, string $error ): string {
		if ( 'by_hand' === $lead['pricing'] && 'unavailable' !== $lead['pricing_reason'] ) {
			/* translators: %s: reason. */
			return sprintf( __( 'The assistant wasn’t asked: %s.', 'af-estimates' ), Leads_List_Table::by_hand_reason( $lead ) );
		}

		return '' !== $error ? Labels::of( Labels::assistant_errors(), $error ) : __( 'The assistant wasn’t asked.', 'af-estimates' );
	}

	/**
	 * Kept-until date, export and delete.
	 *
	 * @param Lead $lead Lead.
	 */
	private function render_privacy( array $lead ): void {
		$until  = Retention::delete_after( $lead['created_at'], $this->plugin->settings()->retention_months() );
		$delete = Admin::url(
			Admin::LEADS_PAGE,
			array(
				'lead'    => $lead['id'],
				'confirm' => 'delete',
			)
		);
		?>
		<section class="af-box" aria-labelledby="af-privacy-heading">
			<h2 class="af-box__header" id="af-privacy-heading"><?php esc_html_e( 'Privacy', 'af-estimates' ); ?></h2>
			<div class="af-box__body">
				<?php /* translators: %s: date. */ ?>
				<p><?php echo esc_html( sprintf( __( 'Kept until %s, then deleted.', 'af-estimates' ), wp_date( 'M j, Y', $until ) ) ); ?></p>
				<p><a href="<?php echo esc_url( Admin::action_url( Lead_Actions::EXPORT_DATA, array( 'lead' => $lead['id'] ), Lead_Actions::nonce_action( Lead_Actions::EXPORT_DATA, $lead['id'] ) ) ); ?>"><?php esc_html_e( 'Export this person’s data', 'af-estimates' ); ?></a></p>
				<p>
					<a class="af-delete-link" href="<?php echo esc_url( $delete ); ?>">
						<?php esc_html_e( 'Delete lead', 'af-estimates' ); ?>
					</a>
				</p>
			</div>
		</section>
		<?php
	}

	/**
	 * Asks before deleting a lead.
	 *
	 * @param Lead $lead Lead.
	 */
	private function render_delete_confirmation( array $lead ): void {
		?>
		<div class="wrap af-admin">
			<h1><?php esc_html_e( 'Delete this lead?', 'af-estimates' ); ?></h1>
			<?php /* translators: 1: visitor's name, 2: reference. */ ?>
			<p><?php echo esc_html( sprintf( __( 'The request from %1$s (%2$s), its estimate and its history will be deleted. This can’t be undone.', 'af-estimates' ), $lead['name'], $lead['reference'] ) ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( Lead_Actions::DELETE ); ?>">
				<input type="hidden" name="lead" value="<?php echo esc_attr( (string) $lead['id'] ); ?>">
				<?php wp_nonce_field( Lead_Actions::nonce_action( Lead_Actions::DELETE, $lead['id'] ) ); ?>
				<p>
					<button type="submit" class="button button-primary af-button-danger"><?php esc_html_e( 'Delete lead', 'af-estimates' ); ?></button>
					<a class="button" href="<?php echo esc_url( Lead_Actions::lead_url( $lead['id'] ) ); ?>"><?php esc_html_e( 'Keep it', 'af-estimates' ); ?></a>
				</p>
			</form>
		</div>
		<?php
	}
}
