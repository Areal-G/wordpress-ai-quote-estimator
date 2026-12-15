<?php
/**
 * Estimates → Settings.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Admin;

use AlderFinch\Estimates\Ai\Models;
use AlderFinch\Estimates\Money;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Secret_Box;
use AlderFinch\Estimates\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The settings form, saved through the Settings API with Settings::sanitize() as its sanitize callback, and the
 * "Send a test lead" button.
 */
final class Settings_Page {

	public const GROUP     = 'af_estimates';
	public const TEST_LEAD = 'af_estimates_send_test_lead';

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
	 * Registers the test-lead handler and lets the plugin's admins save the option through options.php.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::TEST_LEAD, array( $this, 'send_test_lead' ) );
		add_filter( 'option_page_capability_' . self::GROUP, static fn(): string => Admin::SETTINGS_CAPABILITY );
	}

	/**
	 * Registers the setting with its sanitize callback.
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this->plugin->settings(), 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sends a test lead to the saved webhook and reports the answer.
	 */
	public function send_test_lead(): void {
		Admin::authorize( self::TEST_LEAD, true, Admin::SETTINGS_CAPABILITY );

		$result = $this->plugin->webhooks()->send_test();

		if ( null === $result ) {
			Notices::add( esc_html__( 'Add a webhook URL and save the settings, then send a test lead.', 'af-estimates' ), 'error' );
		} elseif ( $result['ok'] ) {
			Notices::add(
				sprintf(
					/* translators: 1: HTTP status and reason, such as 202 Accepted, 2: milliseconds. */
					esc_html__( 'Test lead sent. The webhook answered %1$s in %2$s ms.', 'af-estimates' ),
					'<strong>' . esc_html( $result['status'] . ' ' . $result['reason'] ) . '</strong>',
					esc_html( number_format_i18n( $result['duration_ms'] ) )
				)
			);
		} else {
			Notices::add( esc_html__( 'The test lead was not accepted.', 'af-estimates' ) . ' ' . Lead_Actions::failure_html( $result ), 'error' );
		}

		wp_safe_redirect( Admin::url( Admin::SETTINGS_PAGE ) );
		exit;
	}

	/**
	 * Draws the page.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin::SETTINGS_CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage estimates.', 'af-estimates' ), '', array( 'response' => 403 ) );
		}

		$settings   = $this->plugin->settings();
		$values     = $settings->all();
		$name       = static fn( string $field ): string => Settings::OPTION . '[' . $field . ']';
		$has_secret = '' !== $settings->webhook_secret();
		?>
		<div class="wrap af-admin af-settings">
			<h1><?php esc_html_e( 'Estimate settings', 'af-estimates' ); ?></h1>
			<?php
			$this->render_messages();
			Notices::render();
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="af-test-lead-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::TEST_LEAD ); ?>">
				<?php wp_nonce_field( self::TEST_LEAD ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" novalidate>
				<?php settings_fields( self::GROUP ); ?>

				<h2><?php esc_html_e( 'Estimating assistant', 'af-estimates' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="af-api-key"><?php esc_html_e( 'Claude API key', 'af-estimates' ); ?></label></th>
						<td><?php $this->render_api_key_field( $settings, $name( 'api_key' ) ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="af-model"><?php esc_html_e( 'Model', 'af-estimates' ); ?></label></th>
						<td>
							<select id="af-model" name="<?php echo esc_attr( $name( 'model' ) ); ?>" <?php $this->describe( 'model', 'af-model-description' ); ?>>
								<?php foreach ( Models::ids() as $model ) : ?>
									<option value="<?php echo esc_attr( $model ); ?>" <?php selected( $values['model'], $model ); ?>><?php echo esc_html( Models::label( $model ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description" id="af-model-description">
								<?php
								$cost  = Models::typical_cost( $values['model'] );
								$as_of = (string) Models::prices_as_of( $values['model'] );
								/* translators: 1: cost, such as "about $0.04"; 2: date, such as "Dec 1, 2026". */
								echo esc_html( null !== $cost ? sprintf( __( 'Each estimate costs %1$s with this model, at the list price as of %2$s.', 'af-estimates' ), Money::cost( $cost ), mysql2date( 'M j, Y', $as_of ) ) : '' );
								?>
							</p>
							<?php $this->render_error( 'model' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-business"><?php esc_html_e( 'About your business', 'af-estimates' ); ?></label></th>
						<td>
							<textarea id="af-business" class="large-text" rows="4" name="<?php echo esc_attr( $name( 'business' ) ); ?>" maxlength="<?php echo esc_attr( (string) Settings::MAX_BUSINESS_LENGTH ); ?>" <?php $this->describe( 'business', 'af-business-description' ); ?>><?php echo esc_textarea( $values['business'] ); ?></textarea>
							<p class="description" id="af-business-description">
								<?php
								/* translators: %d: maximum number of characters. */
								echo esc_html( sprintf( __( 'Read by the assistant before every estimate. It never sees your other site content. Up to %d characters.', 'af-estimates' ), Settings::MAX_BUSINESS_LENGTH ) );
								?>
							</p>
							<?php $this->render_error( 'business' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-service-area"><?php esc_html_e( 'Service area', 'af-estimates' ); ?></label></th>
						<td>
							<input type="text" id="af-service-area" class="regular-text" name="<?php echo esc_attr( $name( 'service_area' ) ); ?>" value="<?php echo esc_attr( Settings::format_service_area( $values['service_area'] ) ); ?>" <?php $this->describe( 'service_area', 'af-service-area-description' ); ?>>
							<p class="description" id="af-service-area-description"><?php esc_html_e( 'ZIP prefixes, separated by commas. Requests from elsewhere are saved but not priced. Leave empty to price every ZIP.', 'af-estimates' ); ?></p>
							<?php $this->render_error( 'service_area' ); ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Where leads go', 'af-estimates' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="af-webhook-url"><?php esc_html_e( 'Webhook URL', 'af-estimates' ); ?></label></th>
						<td>
							<input type="url" id="af-webhook-url" class="regular-text code" name="<?php echo esc_attr( $name( 'webhook_url' ) ); ?>" value="<?php echo esc_attr( $values['webhook_url'] ); ?>" <?php $this->describe( 'webhook_url', 'af-webhook-url-description' ); ?> placeholder="https://">
							<p class="description" id="af-webhook-url-description"><?php esc_html_e( 'Works with the n8n AI lead qualifier, or any CRM that accepts JSON. Failed sends retry 5 times over 2 hours.', 'af-estimates' ); ?></p>
							<?php $this->render_error( 'webhook_url' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-webhook-secret"><?php esc_html_e( 'Shared secret', 'af-estimates' ); ?></label></th>
						<td>
							<input type="password" id="af-webhook-secret" class="regular-text code" name="<?php echo esc_attr( $name( 'webhook_secret' ) ); ?>" value="" autocomplete="new-password" spellcheck="false" <?php $this->describe( 'webhook_secret', 'af-webhook-secret-description' ); ?>>
							<p class="description" id="af-webhook-secret-description">
								<?php
								echo esc_html(
									$has_secret
										? __( 'A secret is saved and stored encrypted. Leave this empty to keep it.', 'af-estimates' )
										: __( '8 to 200 characters, no spaces. Stored encrypted. Without one, leads are sent unsigned.', 'af-estimates' )
								);
								?>
							</p>
							<?php $this->render_error( 'webhook_secret' ); ?>
							<?php if ( $has_secret ) : ?>
								<p><label><input type="checkbox" name="<?php echo esc_attr( $name( 'clear_webhook_secret' ) ); ?>" value="1"> <?php esc_html_e( 'Remove the saved secret', 'af-estimates' ); ?></label></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-webhook-auth"><?php esc_html_e( 'How the webhook checks leads', 'af-estimates' ); ?></label></th>
						<td>
							<select id="af-webhook-auth" name="<?php echo esc_attr( $name( 'webhook_auth' ) ); ?>" <?php $this->describe( 'webhook_auth', 'af-webhook-auth-description' ); ?>>
								<option value="<?php echo esc_attr( Settings::WEBHOOK_AUTH_SIGNED ); ?>" <?php selected( $values['webhook_auth'], Settings::WEBHOOK_AUTH_SIGNED ); ?>><?php esc_html_e( 'Signed (HMAC)', 'af-estimates' ); ?></option>
								<option value="<?php echo esc_attr( Settings::WEBHOOK_AUTH_HEADER ); ?>" <?php selected( $values['webhook_auth'], Settings::WEBHOOK_AUTH_HEADER ); ?>><?php esc_html_e( 'Shared secret header (n8n Header Auth)', 'af-estimates' ); ?></option>
							</select>
							<p class="description" id="af-webhook-auth-description">
								<?php
								echo wp_kses(
									__( '<strong>Signed</strong> sends <code>X-Webhook-Timestamp</code> and <code>X-Signature: sha256=…</code>, an HMAC-SHA256 of the timestamp, a dot and the body. The secret itself never leaves the site. <strong>Shared secret header</strong> sends the secret in <code>X-Webhook-Secret</code>, for n8n’s Header Auth credential, and only over https.', 'af-estimates' ),
									array(
										'code'   => array(),
										'strong' => array(),
									)
								);
								?>
							</p>
							<?php $this->render_error( 'webhook_auth' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-notify-email"><?php esc_html_e( 'Email new leads to', 'af-estimates' ); ?></label></th>
						<td>
							<input type="email" id="af-notify-email" class="regular-text" name="<?php echo esc_attr( $name( 'notify_email' ) ); ?>" value="<?php echo esc_attr( $values['notify_email'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" <?php $this->describe( 'notify_email', 'af-notify-email-description' ); ?>>
							<p class="description" id="af-notify-email-description"><?php esc_html_e( 'Leave empty to use the site’s admin email.', 'af-estimates' ); ?></p>
							<?php $this->render_error( 'notify_email' ); ?>
						</td>
					</tr>
				</table>
				<p class="af-test-lead">
					<button type="submit" form="af-test-lead-form" class="button" aria-describedby="af-test-lead-description"><?php esc_html_e( 'Send a test lead', 'af-estimates' ); ?></button>
					<span class="description" id="af-test-lead-description"><?php esc_html_e( 'Uses the saved URL and secret. Save changes first.', 'af-estimates' ); ?></span>
				</p>

				<h2><?php esc_html_e( 'On the estimate form', 'af-estimates' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="af-phone"><?php esc_html_e( 'Phone for visitors', 'af-estimates' ); ?></label></th>
						<td>
							<input type="tel" id="af-phone" class="regular-text" name="<?php echo esc_attr( $name( 'phone' ) ); ?>" value="<?php echo esc_attr( $values['phone'] ); ?>" <?php $this->describe( 'phone', 'af-phone-description' ); ?>>
							<p class="description" id="af-phone-description"><?php esc_html_e( 'Shown when the form can’t give an estimate, so visitors can call instead.', 'af-estimates' ); ?></p>
							<?php $this->render_error( 'phone' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-booking-url"><?php esc_html_e( 'Booking page', 'af-estimates' ); ?></label></th>
						<td>
							<input type="url" id="af-booking-url" class="regular-text code" name="<?php echo esc_attr( $name( 'booking_url' ) ); ?>" value="<?php echo esc_attr( $values['booking_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/about/#visit' ) ); ?>" <?php $this->describe( 'booking_url', 'af-booking-url-description' ); ?>>
							<p class="description" id="af-booking-url-description"><?php esc_html_e( 'Where “Book a site visit” goes. Leave empty for the About page.', 'af-estimates' ); ?></p>
							<?php $this->render_error( 'booking_url' ); ?>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Limits and privacy', 'af-estimates' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="af-visitor-limit"><?php esc_html_e( 'Estimates per visitor', 'af-estimates' ); ?></label></th>
						<td>
							<input type="number" id="af-visitor-limit" class="small-text" min="1" max="100" step="1" name="<?php echo esc_attr( $name( 'visitor_limit' ) ); ?>" value="<?php echo esc_attr( (string) $values['visitor_limit'] ); ?>" <?php $this->describe( 'visitor_limit', 'af-visitor-limit-unit' ); ?>>
							<span id="af-visitor-limit-unit"><?php esc_html_e( 'per hour', 'af-estimates' ); ?></span>
							<?php $this->render_error( 'visitor_limit' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-site-limit"><?php esc_html_e( 'Estimates for the whole site', 'af-estimates' ); ?></label></th>
						<td>
							<input type="number" id="af-site-limit" class="small-text" min="1" max="10000" step="1" name="<?php echo esc_attr( $name( 'site_limit' ) ); ?>" value="<?php echo esc_attr( (string) $values['site_limit'] ); ?>" <?php $this->describe( 'site_limit', 'af-site-limit-unit' ); ?>>
							<span id="af-site-limit-unit"><?php esc_html_e( 'per hour, then new requests are saved and priced by hand', 'af-estimates' ); ?></span>
							<?php $this->render_error( 'site_limit' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-retention-months"><?php esc_html_e( 'Keep leads for', 'af-estimates' ); ?></label></th>
						<td>
							<select id="af-retention-months" name="<?php echo esc_attr( $name( 'retention_months' ) ); ?>" <?php $this->describe( 'retention_months', 'af-retention-months-description' ); ?>>
								<?php foreach ( Settings::RETENTION_CHOICES as $months ) : ?>
									<?php /* translators: %d: number of months. */ ?>
									<option value="<?php echo esc_attr( (string) $months ); ?>" <?php selected( $values['retention_months'], $months ); ?>><?php echo esc_html( sprintf( _n( '%d month', '%d months', $months, 'af-estimates' ), $months ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description" id="af-retention-months-description"><?php esc_html_e( 'Old leads are deleted daily. Also hooked into Tools › Export and Erase Personal Data.', 'af-estimates' ); ?></p>
							<?php $this->render_error( 'retention_months' ); ?>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save changes', 'af-estimates' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * The API key field: who supplies the key, and an input when one can be entered.
	 *
	 * @param Settings $settings The settings.
	 * @param string   $name     Field name.
	 */
	private function render_api_key_field( Settings $settings, string $name ): void {
		$source  = $settings->api_key_source();
		$replace = isset( $_GET['replace-key'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows the key input.
		$hint    = $settings->api_key_hint();

		if ( 'constant' === $source ) {
			/* translators: %s: last four characters of the key. */
			echo '<p><strong>' . esc_html( '' !== $hint ? sprintf( __( 'Set in wp-config.php, ending in %s', 'af-estimates' ), $hint ) : __( 'Set in wp-config.php', 'af-estimates' ) ) . '</strong></p>';
			echo '<p class="description">' . wp_kses( __( '<code>AF_ESTIMATES_API_KEY</code> in wp-config.php is in use and wins over this field.', 'af-estimates' ), array( 'code' => array() ) ) . '</p>';
			return;
		}

		if ( 'saved' === $source && ! $replace ) {
			printf(
				'<p id="af-api-key"><strong>%1$s</strong> <a class="button" href="%2$s">%3$s</a></p>',
				/* translators: %s: last four characters of the key. */
				esc_html( '' !== $hint ? sprintf( __( 'Saved, ending in %s', 'af-estimates' ), $hint ) : __( 'Saved', 'af-estimates' ) ),
				esc_url( Admin::url( Admin::SETTINGS_PAGE, array( 'replace-key' => 1 ) ) . '#af-api-key' ),
				esc_html__( 'Replace key', 'af-estimates' )
			);
		} else {
			if ( 'unreadable' === $source ) {
				echo '<p class="af-field-warning">' . esc_html__( 'The saved key can’t be read because the site’s security keys changed. Enter it again.', 'af-estimates' ) . '</p>';
			}

			printf(
				'<input type="password" id="af-api-key" class="regular-text code" name="%s" value="" autocomplete="off" spellcheck="false" %s>',
				esc_attr( $name ),
				$this->describe_attributes( 'api_key', 'af-api-key-description' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in describe_attributes().
			);
		}

		echo '<p class="description" id="af-api-key-description">' . wp_kses( __( 'Stored encrypted. You can also set <code>AF_ESTIMATES_API_KEY</code> in wp-config.php, which wins over this field.', 'af-estimates' ), array( 'code' => array() ) ) . '</p>';

		if ( ! Secret_Box::salts_in_config() ) {
			echo '<p class="af-field-warning">' . wp_kses( __( 'This site’s security keys aren’t set in wp-config.php, so WordPress keeps them in the database next to the encrypted key. Add them to wp-config.php, or set <code>AF_ESTIMATES_API_KEY</code> there instead.', 'af-estimates' ), array( 'code' => array() ) ) . '</p>';
		}

		$this->render_error( 'api_key' );
	}

	/**
	 * The settings messages: "Settings saved", and one notice that links each rejected field, so a screen reader
	 * user can jump to it. Each field also shows its own message.
	 */
	private function render_messages(): void {
		$fields = array();

		foreach ( get_settings_errors() as $error ) {
			if ( Settings::OPTION === $error['setting'] && str_starts_with( $error['code'], 'af_estimates_' ) ) {
				$fields[ substr( $error['code'], strlen( 'af_estimates_' ) ) ] = $error['message'];
				continue;
			}

			$type = in_array( $error['type'], array( 'success', 'updated' ), true ) ? 'success' : ( 'warning' === $error['type'] ? 'warning' : 'error' );
			printf( '<div class="notice notice-%1$s is-dismissible"><p><strong>%2$s</strong></p></div>', esc_attr( $type ), wp_kses_post( $error['message'] ) );
		}

		if ( array() === $fields ) {
			return;
		}
		?>
		<div class="notice notice-error" role="alert">
			<p><strong><?php esc_html_e( 'Some settings were not saved. The rest were.', 'af-estimates' ); ?></strong></p>
			<ul>
				<?php foreach ( $fields as $field => $message ) : ?>
					<li><a href="#<?php echo esc_attr( self::field_id( $field ) ); ?>"><?php echo esc_html( $message ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * The saved-settings error for one field, or empty.
	 *
	 * @param string $field Settings key.
	 */
	private function error_for( string $field ): string {
		foreach ( get_settings_errors( Settings::OPTION ) as $error ) {
			if ( 'af_estimates_' . $field === $error['code'] ) {
				return (string) $error['message'];
			}
		}

		return '';
	}

	/**
	 * Prints aria-describedby (the description and any error) and aria-invalid for a field.
	 *
	 * @param string $field       Settings key.
	 * @param string $description Id of the field's description.
	 */
	private function describe( string $field, string $description ): void {
		echo $this->describe_attributes( $field, $description ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in describe_attributes().
	}

	/**
	 * The aria-describedby and aria-invalid attributes for a field, escaped.
	 *
	 * @param string $field       Settings key.
	 * @param string $description Id of the field's description.
	 */
	private function describe_attributes( string $field, string $description ): string {
		if ( '' === $this->error_for( $field ) ) {
			return 'aria-describedby="' . esc_attr( $description ) . '"';
		}

		return 'aria-describedby="' . esc_attr( $description . ' ' . self::field_id( $field ) . '-error' ) . '" aria-invalid="true"';
	}

	/**
	 * The field's error message under it, when the last save rejected it.
	 *
	 * @param string $field Settings key.
	 */
	private function render_error( string $field ): void {
		$message = $this->error_for( $field );

		if ( '' !== $message ) {
			printf( '<p class="af-field-error" id="%1$s-error">%2$s</p>', esc_attr( self::field_id( $field ) ), esc_html( $message ) );
		}
	}

	/**
	 * The input id for a settings key: api_key becomes af-api-key.
	 *
	 * @param string $field Settings key.
	 */
	private static function field_id( string $field ): string {
		return 'af-' . str_replace( '_', '-', $field );
	}
}
