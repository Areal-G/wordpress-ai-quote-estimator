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
 * The API key is kept in its own option, encrypted, so it never round-trips through the settings form and a
 * programmatic update of the other settings cannot re-encrypt it by mistake.
 *
 * @phpstan-type Values array{
 *     model: string,
 *     business: string,
 *     service_area: list<string>,
 *     webhook_url: string,
 *     webhook_secret: string,
 *     notify_email: string,
 *     phone: string,
 *     visitor_limit: int,
 *     site_limit: int,
 *     retention_months: int,
 *     booking_url: string
 * }
 */
final class Settings {

	public const OPTION         = 'af_estimates_settings';
	public const API_KEY_OPTION = 'af_estimates_api_key';
	public const API_KEY_CONST  = 'AF_ESTIMATES_API_KEY';

	public const MAX_BUSINESS_LENGTH = 800;
	public const RETENTION_CHOICES   = array( 3, 6, 12, 24, 36 );

	/**
	 * Encrypts and decrypts the stored API key.
	 *
	 * @var Secret_Box
	 */
	private Secret_Box $box;

	/**
	 * Creates the settings reader.
	 *
	 * @param Secret_Box $box Encrypts and decrypts the stored API key.
	 */
	public function __construct( Secret_Box $box ) {
		$this->box = $box;
	}

	/**
	 * Values used until the owner saves the settings page.
	 *
	 * @return Values
	 */
	public static function defaults(): array {
		return array(
			'model'            => Models::DEFAULT_MODEL,
			'business'         => "Kitchen and bathroom remodels in Pierce County, WA. We don't do roofing, decks or new builds. Typical jobs run $16k to $110k.",
			'service_area'     => array( '984', '983' ),
			'webhook_url'      => '',
			'webhook_secret'   => '',
			'notify_email'     => '',
			'phone'            => '(253) 555-0142',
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
	 * The shared secret sent with every webhook call.
	 */
	public function webhook_secret(): string {
		return $this->all()['webhook_secret'];
	}

	/**
	 * Who gets an email for each new lead: the setting, or the site admin when it is empty.
	 */
	public function notify_email(): string {
		$email = $this->all()['notify_email'];

		return '' !== $email ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Phone number shown to visitors.
	 */
	public function phone(): string {
		return $this->all()['phone'];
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
	 * The last four characters of the key in use, so the owner can tell which key it is.
	 */
	public function api_key_hint(): string {
		$key = $this->api_key();

		return strlen( $key ) > 4 ? substr( $key, -4 ) : '';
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
	 *
	 * @param mixed $input Submitted values.
	 * @return Values
	 */
	public function sanitize( mixed $input ): array {
		$values = $this->all();

		if ( ! is_array( $input ) ) {
			return $values;
		}

		if ( isset( $input['api_key'] ) && is_string( $input['api_key'] ) && '' !== trim( $input['api_key'] ) ) {
			$this->apply_api_key( trim( $input['api_key'] ) );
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
				$this->error( 'webhook_url', __( 'The webhook URL must start with https://, or http:// for a local or Docker host such as http://n8n:5678.', 'af-estimates' ) );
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
	 * Saves a key typed into the form, unless the constant is in charge.
	 *
	 * @param string $api_key Key from the form.
	 */
	private function apply_api_key( string $api_key ): void {
		if ( null !== $this->constant_api_key() ) {
			$this->error( 'api_key', __( 'The key in wp-config.php is in use, so the key you entered was not saved.', 'af-estimates' ) );
			return;
		}

		if ( 1 !== preg_match( '/^[\x21-\x7E]{20,300}$/', $api_key ) ) {
			$this->error( 'api_key', __( 'That doesn’t look like an API key. Copy it again from the Claude Console.', 'af-estimates' ) );
			return;
		}

		$this->save_api_key( $api_key );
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
