<?php
/**
 * The owner's settings.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

use AlderFinch\Estimates\Ai\Models;
use AlderFinch\Estimates\Http\Webhook_Url;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and stores the settings from Estimates → Settings.
 *
 * The API key and the webhook secret are kept in their own options, encrypted, so they never round-trip through the
 * settings form and a database dump alone does not reveal them. A secret that arrives in the settings array (from
 * the form, WP-CLI or a seed script) is moved into its option by store_secrets() before the array is saved.
 *
 * Business details the owner leaves empty (phone, name, email) come from the alder_finch_business_details filter,
 * which the theme fills, so the site has one source for them.
 *
 * @phpstan-type Values array{
 *     model: string,
 *     business: string,
 *     service_area: list<string>,
 *     webhook_url: string,
 *     webhook_auth: string,
 *     notify_email: string,
 *     phone: string,
 *     visitor_limit: int,
 *     site_limit: int,
 *     retention_months: int,
 *     booking_url: string
 * }
 */
final class Settings {

	public const OPTION                = 'af_estimates_settings';
	public const API_KEY_OPTION        = 'af_estimates_api_key';
	public const API_KEY_CONST         = 'AF_ESTIMATES_API_KEY';
	public const WEBHOOK_SECRET_OPTION = 'af_estimates_webhook_secret';
	public const BUSINESS_FILTER       = 'alder_finch_business_details';

	/**
	 * Webhook authentication: an HMAC signature of the timestamp and body (the secret never travels), or the secret
	 * itself in a header, for receivers such as n8n's Header Auth that can only compare a header.
	 */
	public const WEBHOOK_AUTH_SIGNED = 'hmac';
	public const WEBHOOK_AUTH_HEADER = 'header';

	public const MAX_BUSINESS_LENGTH = 800;
	public const RETENTION_CHOICES   = array( 3, 6, 12, 24, 36 );

	/**
	 * Encrypts and decrypts the stored API key and webhook secret.
	 *
	 * @var Secret_Box
	 */
	private Secret_Box $box;

	/**
	 * Creates the settings reader.
	 *
	 * @param Secret_Box $box Encrypts and decrypts the stored API key and webhook secret.
	 */
	public function __construct( Secret_Box $box ) {
		$this->box = $box;
	}

	/**
	 * Values used until the owner saves the settings page. Nothing here describes a particular business: the
	 * service area is open and the business details come from the theme or the settings page.
	 *
	 * @return Values
	 */
	public static function defaults(): array {
		return array(
			'model'            => Models::DEFAULT_MODEL,
			'business'         => '',
			'service_area'     => array(),
			'webhook_url'      => '',
			'webhook_auth'     => self::WEBHOOK_AUTH_SIGNED,
			'notify_email'     => '',
			'phone'            => '',
			'visitor_limit'    => 5,
			'site_limit'       => 60,
			'retention_months' => 12,
			'booking_url'      => '',
		);
	}

	/**
	 * All settings, with defaults filled in.
	 *
	 * @return Values
	 */
	public function all(): array {
		$stored   = get_option( self::OPTION, array() );
		$defaults = self::defaults();

		if ( ! is_array( $stored ) ) {
			return $defaults;
		}

		$values = $defaults;

		foreach ( $defaults as $key => $default ) {
			if ( array_key_exists( $key, $stored ) && gettype( $stored[ $key ] ) === gettype( $default ) ) {
				$values[ $key ] = $stored[ $key ];
			}
		}

		$values['service_area'] = array_values( array_filter( $values['service_area'], 'is_string' ) );

		return $values;
	}

	/**
	 * The model that writes estimates.
	 */
	public function model(): string {
		$model = $this->all()['model'];

		return Models::is_known( $model ) ? $model : Models::DEFAULT_MODEL;
	}

	/**
	 * What the owner tells the assistant about the business.
	 */
	public function business(): string {
		return $this->all()['business'];
	}

	/**
	 * ZIP prefixes the business works in. Empty means every ZIP is priced.
	 *
	 * @return list<string>
	 */
	public function service_area(): array {
		return $this->all()['service_area'];
	}

	/**
	 * Where leads are posted, or an empty string when no webhook is set.
	 */
	public function webhook_url(): string {
		return $this->all()['webhook_url'];
	}

	/**
	 * The shared secret for the webhook, decrypted; empty when none is saved or it can no longer be read.
	 */
	public function webhook_secret(): string {
		$stored = get_option( self::WEBHOOK_SECRET_OPTION, '' );

		return is_string( $stored ) && '' !== $stored ? ( $this->box->decrypt( $stored ) ?? '' ) : '';
	}

	/**
	 * How the webhook proves a lead comes from this site: WEBHOOK_AUTH_SIGNED or WEBHOOK_AUTH_HEADER.
	 */
	public function webhook_auth(): string {
		$auth = $this->all()['webhook_auth'];

		return self::WEBHOOK_AUTH_HEADER === $auth ? $auth : self::WEBHOOK_AUTH_SIGNED;
	}

	/**
	 * Encrypts and stores the webhook secret; an empty string removes it.
	 *
	 * @param string $secret Plain secret.
	 */
	public function save_webhook_secret( string $secret ): void {
		if ( '' === $secret ) {
			delete_option( self::WEBHOOK_SECRET_OPTION );
			return;
		}

		update_option( self::WEBHOOK_SECRET_OPTION, $this->box->encrypt( $secret ), false );
	}

	/**
	 * Who gets an email for each new lead: the setting, or the site admin when it is empty.
	 */
	public function notify_email(): string {
		$email = $this->all()['notify_email'];

		return '' !== $email ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Phone number shown to visitors: the setting, or the business details' phone.
	 */
	public function phone(): string {
		$phone = $this->all()['phone'];

		return '' !== $phone ? $phone : self::business_detail( 'phone' );
	}

	/**
	 * The business name for emails and the assistant: the business details' name, or the site title.
	 */
	public function business_name(): string {
		$name = self::business_detail( 'name' );

		return '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * The business's public email address, from the business details; empty when none is known.
	 */
	public function business_email(): string {
		$email = self::business_detail( 'email' );

		return false !== is_email( $email ) ? $email : '';
	}

	/**
	 * One text value from the alder_finch_business_details filter (filled by the theme), or empty.
	 *
	 * @param string $key Detail name, such as phone, name or email.
	 */
	public static function business_detail( string $key ): string {
		/**
		 * Filters the business's contact details. The alder-finch theme fills it from its own business file.
		 *
		 * @param array<string, mixed> $details Keys such as name, phone and email.
		 */
		$details = apply_filters( 'alder_finch_business_details', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The theme's filter, shared with it by name.
		$value   = is_array( $details ) ? ( $details[ $key ] ?? '' ) : '';

		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Estimates one visitor can ask for per hour.
	 */
	public function visitor_limit(): int {
		return $this->all()['visitor_limit'];
	}

	/**
	 * Estimates the whole site prices per hour before new requests are priced by hand.
	 */
	public function site_limit(): int {
		return $this->all()['site_limit'];
	}

	/**
	 * Months a lead is kept before the daily purge deletes it.
	 */
	public function retention_months(): int {
		return $this->all()['retention_months'];
	}

	/**
	 * Where visitors book a site visit.
	 */
	public function booking_url(): string {
		$url = $this->all()['booking_url'];

		return '' !== $url ? $url : home_url( '/about/#visit' );
	}

	/**
	 * The API key in use: the wp-config.php constant when defined, otherwise the saved key, otherwise empty.
	 */
	public function api_key(): string {
		$constant = $this->constant_api_key();

		if ( null !== $constant ) {
			return $constant;
		}

		$stored = get_option( self::API_KEY_OPTION, '' );

		if ( ! is_string( $stored ) || '' === $stored ) {
			return '';
		}

		return $this->box->decrypt( $stored ) ?? '';
	}

	/**
	 * Where the API key comes from: constant, saved, unreadable (saved with other salts) or none.
	 */
	public function api_key_source(): string {
		if ( null !== $this->constant_api_key() ) {
			return 'constant';
		}

		$stored = get_option( self::API_KEY_OPTION, '' );

		if ( ! is_string( $stored ) || '' === $stored ) {
			return 'none';
		}

		return null === $this->box->decrypt( $stored ) ? 'unreadable' : 'saved';
	}

	/**
	 * The last four characters of the key in use, so the owner can tell which key it is. Empty when the key is short
	 * or ends in punctuation, which would read as a broken hint.
	 */
	public function api_key_hint(): string {
		$key  = $this->api_key();
		$hint = strlen( $key ) > 8 ? substr( $key, -4 ) : '';

		return ctype_alnum( $hint ) ? $hint : '';
	}

	/**
	 * Encrypts and stores a new API key.
	 *
	 * @param string $api_key Plain API key.
	 */
	public function save_api_key( string $api_key ): void {
		update_option( self::API_KEY_OPTION, $this->box->encrypt( $api_key ), false );
	}

	/**
	 * Sanitize callback for the settings form (register_setting). Starts from the saved values and applies each
	 * submitted field that passes its check; a field that fails keeps its saved value and adds a settings error.
	 * A new API key or webhook secret stays in the result under its own key; store_secrets() moves it into its
	 * encrypted option when the settings are saved, so this callback itself writes nothing.
	 *
	 * @param mixed $input Submitted values.
	 * @return array<string, mixed>
	 */
	public function sanitize( mixed $input ): array {
		$values = $this->all();

		if ( ! is_array( $input ) ) {
			return $values;
		}

		if ( isset( $input['api_key'] ) && is_string( $input['api_key'] ) && '' !== trim( $input['api_key'] ) ) {
			$api_key = $this->checked_api_key( trim( $input['api_key'] ) );

			if ( null !== $api_key ) {
				$values['api_key'] = $api_key;
			}
		}

		if ( isset( $input['model'] ) ) {
			$model = is_string( $input['model'] ) ? $input['model'] : '';

			if ( Models::is_known( $model ) ) {
				$values['model'] = $model;
			} else {
				$this->error( 'model', __( 'Choose one of the listed models.', 'af-estimates' ) );
			}
		}

		if ( isset( $input['business'] ) && is_string( $input['business'] ) ) {
			$business = trim( sanitize_textarea_field( $input['business'] ) );

			if ( mb_strlen( $business ) <= self::MAX_BUSINESS_LENGTH ) {
				$values['business'] = $business;
			} else {
				/* translators: %d: maximum number of characters. */
				$this->error( 'business', sprintf( __( 'Keep “About your business” to %d characters or fewer.', 'af-estimates' ), self::MAX_BUSINESS_LENGTH ) );
			}
		}

		if ( isset( $input['service_area'] ) ) {
			$area = $this->parse_service_area( $input['service_area'] );

			if ( null !== $area ) {
				$values['service_area'] = $area;
			} else {
				$this->error( 'service_area', __( 'Enter ZIP prefixes such as 984*, separated by commas.', 'af-estimates' ) );
			}
		}

		if ( isset( $input['webhook_url'] ) && is_string( $input['webhook_url'] ) ) {
			$url = trim( $input['webhook_url'] );

			if ( '' === $url || Webhook_Url::is_allowed( $url ) ) {
				$values['webhook_url'] = $url;
			} else {
				$this->error(
					'webhook_url',
					Webhook_Url::local_allowed()
						? __( 'The webhook URL must start with https://, or http:// for a local or Docker host such as http://n8n:5678.', 'af-estimates' )
						: __( 'Use an https:// address on the public internet. Addresses on this server or its private network are turned off for webhooks.', 'af-estimates' )
				);
			}
		}

		if ( isset( $input['webhook_auth'] ) ) {
			if ( in_array( $input['webhook_auth'], array( self::WEBHOOK_AUTH_SIGNED, self::WEBHOOK_AUTH_HEADER ), true ) ) {
				$values['webhook_auth'] = $input['webhook_auth'];
			} else {
				$this->error( 'webhook_auth', __( 'Choose how the webhook checks that leads come from this site.', 'af-estimates' ) );
			}
		}

		if ( ! empty( $input['clear_webhook_secret'] ) ) {
			$values['webhook_secret'] = '';
		} elseif ( isset( $input['webhook_secret'] ) && is_string( $input['webhook_secret'] ) && '' !== $input['webhook_secret'] ) {
			if ( 1 === preg_match( '/^[\x21-\x7E]{8,200}$/', $input['webhook_secret'] ) ) {
				$values['webhook_secret'] = $input['webhook_secret'];
			} else {
				$this->error( 'webhook_secret', __( 'Use a shared secret of 8 to 200 letters, digits or symbols, with no spaces.', 'af-estimates' ) );
			}
		}

		if ( isset( $input['notify_email'] ) && is_string( $input['notify_email'] ) ) {
			$email = trim( $input['notify_email'] );

			if ( '' === $email || is_email( $email ) ) {
				$values['notify_email'] = sanitize_email( $email );
			} else {
				$this->error( 'notify_email', __( 'Enter an email address like name@example.com for new leads.', 'af-estimates' ) );
			}
		}

		if ( isset( $input['phone'] ) && is_string( $input['phone'] ) ) {
			$phone = sanitize_text_field( $input['phone'] );

			if ( mb_strlen( $phone ) <= 30 ) {
				$values['phone'] = $phone;
			} else {
				$this->error( 'phone', __( 'Keep the phone number to 30 characters or fewer.', 'af-estimates' ) );
			}
		}

		$this->apply_whole_number( $values, $input, 'visitor_limit', 1, 100, __( 'Estimates per visitor must be a whole number from 1 to 100.', 'af-estimates' ) );
		$this->apply_whole_number( $values, $input, 'site_limit', 1, 10000, __( 'Estimates for the whole site must be a whole number from 1 to 10,000.', 'af-estimates' ) );

		if ( isset( $input['retention_months'] ) ) {
			$months = filter_var( $input['retention_months'], FILTER_VALIDATE_INT );

			if ( in_array( $months, self::RETENTION_CHOICES, true ) ) {
				$values['retention_months'] = $months;
			} else {
				$this->error( 'retention_months', __( 'Choose how long to keep leads from the list.', 'af-estimates' ) );
			}
		}

		if ( isset( $input['booking_url'] ) && is_string( $input['booking_url'] ) ) {
			$url = trim( $input['booking_url'] );

			if ( '' === $url || ( false !== filter_var( $url, FILTER_VALIDATE_URL ) && in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) ) {
				$values['booking_url'] = esc_url_raw( $url );
			} else {
				$this->error( 'booking_url', __( 'Enter the full address of your booking page, starting with https://.', 'af-estimates' ) );
			}
		}

		return $values;
	}

	/**
	 * The service area as the settings field shows it, for example "984*, 983*".
	 *
	 * @param list<string> $prefixes ZIP prefixes.
	 */
	public static function format_service_area( array $prefixes ): string {
		return implode( ', ', array_map( static fn( string $prefix ): string => strlen( $prefix ) < 5 ? $prefix . '*' : $prefix, $prefixes ) );
	}

	/**
	 * The constant's key, or null when the constant is not defined or empty.
	 */
	private function constant_api_key(): ?string {
		if ( ! defined( self::API_KEY_CONST ) ) {
			return null;
		}

		$value = constant( self::API_KEY_CONST );

		return is_string( $value ) && '' !== trim( $value ) ? trim( $value ) : null;
	}

	/**
	 * A key typed into the form, or null (with a settings error) when the constant is in charge or it is not a key.
	 *
	 * @param string $api_key Key from the form.
	 */
	private function checked_api_key( string $api_key ): ?string {
		if ( null !== $this->constant_api_key() ) {
			$this->error( 'api_key', __( 'The key in wp-config.php is in use, so the key you entered was not saved.', 'af-estimates' ) );
			return null;
		}

		if ( 1 !== preg_match( '/^[\x21-\x7E]{20,300}$/', $api_key ) ) {
			$this->error( 'api_key', __( 'That doesn’t look like an API key. Copy it again from the Claude Console.', 'af-estimates' ) );
			return null;
		}

		return $api_key;
	}

	/**
	 * Filter on pre_update_option for the settings: moves a new API key or webhook secret out of the array and into
	 * its own encrypted option, so neither is ever stored in plain text.
	 *
	 * @param mixed $value Settings about to be saved.
	 * @return mixed The settings without the secrets.
	 */
	public function store_secrets( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		if ( isset( $value['api_key'] ) && is_string( $value['api_key'] ) && '' !== $value['api_key'] && null === $this->constant_api_key() ) {
			$this->save_api_key( $value['api_key'] );
		}

		if ( isset( $value['webhook_secret'] ) && is_string( $value['webhook_secret'] ) ) {
			$this->save_webhook_secret( $value['webhook_secret'] );
		}

		unset( $value['api_key'], $value['webhook_secret'] );

		return $value;
	}

	/**
	 * Parses "984*, 983*" into prefixes. Returns null when a part is not a ZIP prefix.
	 *
	 * @param mixed $raw Field value: text from the form, or a list when set from code.
	 * @return list<string>|null
	 */
	private function parse_service_area( mixed $raw ): ?array {
		if ( is_array( $raw ) ) {
			$raw = implode( ',', array_filter( $raw, 'is_string' ) );
		}

		if ( ! is_string( $raw ) ) {
			return null;
		}

		$prefixes = array();

		$parts = preg_split( '/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );

		foreach ( false === $parts ? array() : $parts as $part ) {
			$prefix = rtrim( $part, '*' );

			if ( 1 !== preg_match( '/^\d{1,5}$/', $prefix ) ) {
				return null;
			}

			$prefixes[ $prefix ] = $prefix;
		}

		return array_values( $prefixes );
	}

	/**
	 * Applies a whole-number field that must stay within a range.
	 *
	 * @param Values                       $values  Values being built.
	 * @param array<mixed, mixed>          $input   Submitted values.
	 * @param 'visitor_limit'|'site_limit' $key Field name.
	 * @param int                          $min     Smallest allowed value.
	 * @param int                          $max     Largest allowed value.
	 * @param string                       $message Error shown when the value is out of range.
	 */
	private function apply_whole_number( array &$values, array $input, string $key, int $min, int $max, string $message ): void {
		if ( ! isset( $input[ $key ] ) ) {
			return;
		}

		$number = filter_var(
			$input[ $key ],
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => $min,
					'max_range' => $max,
				),
			)
		);

		if ( false === $number ) {
			$this->error( $key, $message );
			return;
		}

		$values[ $key ] = $number;
	}

	/**
	 * Records a message for the settings page.
	 *
	 * @param string $field   Field the message is about.
	 * @param string $message What to fix.
	 */
	private function error( string $field, string $message ): void {
		add_settings_error( self::OPTION, 'af_estimates_' . $field, $message );
	}
}
