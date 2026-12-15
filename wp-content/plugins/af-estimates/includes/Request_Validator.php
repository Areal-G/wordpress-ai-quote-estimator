<?php
/**
 * Checks a visitor's estimate request.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

/**
 * The rules for an estimate request, with a message per field that the form shows next to that field. Used by the
 * REST route and by Estimate_Service::submit(), so both apply exactly the same rules.
 *
 * @phpstan-type Visitor_Request array{
 *     project_type: string,
 *     description: string,
 *     home_built: string,
 *     start: string,
 *     zip: string,
 *     finish: string,
 *     name: string,
 *     email: string,
 *     phone: string
 * }
 */
final class Request_Validator {

	public const MIN_DESCRIPTION = 30;
	public const MAX_DESCRIPTION = 2000;
	public const MAX_NAME        = 120;
	public const MAX_NAME_WORDS  = 6;
	public const MAX_PHONE       = 30;
	public const MAX_EMAIL       = 190;

	/**
	 * Project type slugs from the price book.
	 *
	 * @var list<string>
	 */
	private array $project_types;

	/**
	 * Creates a validator.
	 *
	 * @param list<string> $project_types Project type slugs from the price book.
	 */
	public function __construct( array $project_types ) {
		$this->project_types = $project_types;
	}

	/**
	 * Checks and cleans the request. Returns the clean values, or null with one message per field to fix.
	 *
	 * @param array<mixed> $params Submitted fields.
	 * @return array{values: Visitor_Request|null, errors: array<string, string>}
	 */
	public function validate( array $params ): array {
		$errors = array();

		$project_type = $this->choice( $params['project_type'] ?? null, $this->project_types );
		if ( null === $project_type ) {
			$errors['project_type'] = __( 'Choose the kind of project.', 'af-estimates' );
		}

		$raw_description = is_string( $params['description'] ?? null ) ? $params['description'] : '';
		$description     = trim( sanitize_textarea_field( $raw_description ) );
		if ( mb_strlen( $description ) < self::MIN_DESCRIPTION ) {
			$errors['description'] = __( "Add a little more: what's changing and roughly how big the room is.", 'af-estimates' );
		} elseif ( mb_strlen( $raw_description ) > self::MAX_DESCRIPTION ) {
			/* translators: %s: maximum number of characters. */
			$errors['description'] = sprintf( __( 'Keep the description to %s characters or fewer.', 'af-estimates' ), number_format_i18n( self::MAX_DESCRIPTION ) );
		}

		$home_built = $this->choice( $params['home_built'] ?? null, array_keys( Labels::home_built() ) );
		if ( null === $home_built ) {
			$errors['home_built'] = __( 'Choose when the home was built, or “Not sure”.', 'af-estimates' );
		}

		$start = $this->choice( $params['start'] ?? null, array_keys( Labels::start() ) );
		if ( null === $start ) {
			$errors['start'] = __( "Choose when you'd like to start.", 'af-estimates' );
		}

		$zip = is_string( $params['zip'] ?? null ) ? $params['zip'] : '';
		if ( 1 !== preg_match( '/^\d{5}$/', $zip ) ) {
			$errors['zip'] = __( 'Enter a five-digit ZIP code.', 'af-estimates' );
		}

		$finish = $this->choice( $params['finish'] ?? null, array_keys( Labels::finish() ) );
		if ( null === $finish ) {
			$errors['finish'] = __( 'Choose a finish level.', 'af-estimates' );
		}

		$raw_name = is_string( $params['name'] ?? null ) ? $params['name'] : '';
		$name     = trim( sanitize_text_field( $raw_name ) );
		if ( '' === $name ) {
			$errors['name'] = __( 'Enter your name.', 'af-estimates' );
		} elseif ( mb_strlen( $raw_name ) > self::MAX_NAME ) {
			/* translators: %d: maximum number of characters. */
			$errors['name'] = sprintf( __( 'Keep your name to %d characters or fewer.', 'af-estimates' ), self::MAX_NAME );
		} elseif ( ! self::is_plain_name( $name ) ) {
			$errors['name'] = __( 'Enter just your name, without links or email addresses.', 'af-estimates' );
		}

		$email = is_string( $params['email'] ?? null ) ? $params['email'] : '';
		if ( strlen( $email ) > self::MAX_EMAIL || ! is_email( $email ) ) {
			$errors['email'] = __( 'Enter an email address like name@example.com.', 'af-estimates' );
		}

		$raw_phone = is_string( $params['phone'] ?? null ) ? $params['phone'] : '';
		$phone     = trim( sanitize_text_field( $raw_phone ) );
		if ( isset( $params['phone'] ) && ! is_string( $params['phone'] ) ) {
			$errors['phone'] = __( 'Enter a phone number, or leave it empty.', 'af-estimates' );
		} elseif ( mb_strlen( $raw_phone ) > self::MAX_PHONE ) {
			/* translators: %d: maximum number of characters. */
			$errors['phone'] = sprintf( __( 'Keep the phone number to %d characters or fewer.', 'af-estimates' ), self::MAX_PHONE );
		}

		if ( true !== $this->boolean( $params['consent'] ?? null ) ) {
			$errors['consent'] = __( 'Check the box so we can send your description to our estimating assistant.', 'af-estimates' );
		}

		if ( array() !== $errors || null === $project_type || null === $home_built || null === $start || null === $finish ) {
			return array(
				'values' => null,
				'errors' => $errors,
			);
		}

		return array(
			'values' => array(
				'project_type' => $project_type,
				'description'  => $description,
				'home_built'   => $home_built,
				'start'        => $start,
				'zip'          => $zip,
				'finish'       => $finish,
				'name'         => $name,
				'email'        => sanitize_email( $email ),
				'phone'        => $phone,
			),
			'errors' => array(),
		);
	}

	/**
	 * The fields as a JSON schema, for the REST route's args (shown by OPTIONS requests). validate() runs first, as
	 * the route's validate_callback, and enforces at least these rules, so a visitor always gets its per-field
	 * messages rather than the REST API's generic ones.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function rest_args(): array {
		return array(
			'project_type' => array(
				'description' => __( 'Kind of project.', 'af-estimates' ),
				'type'        => 'string',
				'enum'        => $this->project_types,
			),
			'description'  => array(
				'description' => __( 'What the visitor wants done.', 'af-estimates' ),
				'type'        => 'string',
				'minLength'   => self::MIN_DESCRIPTION,
				'maxLength'   => self::MAX_DESCRIPTION,
			),
			'home_built'   => array(
				'description' => __( 'When the home was built.', 'af-estimates' ),
				'type'        => 'string',
				'enum'        => array_keys( Labels::home_built() ),
			),
			'start'        => array(
				'description' => __( 'When the visitor would like to start.', 'af-estimates' ),
				'type'        => 'string',
				'enum'        => array_keys( Labels::start() ),
			),
			'zip'          => array(
				'description' => __( 'Five-digit ZIP code of the home.', 'af-estimates' ),
				'type'        => 'string',
				'pattern'     => '^\d{5}$',
			),
			'finish'       => array(
				'description' => __( 'Finish level.', 'af-estimates' ),
				'type'        => 'string',
				'enum'        => array_keys( Labels::finish() ),
			),
			'name'         => array(
				'description' => __( "Visitor's name.", 'af-estimates' ),
				'type'        => 'string',
				'maxLength'   => self::MAX_NAME,
			),
			'email'        => array(
				'description' => __( "Visitor's email address.", 'af-estimates' ),
				'type'        => 'string',
				'format'      => 'email',
			),
			'phone'        => array(
				'description' => __( "Visitor's phone number (optional).", 'af-estimates' ),
				'type'        => 'string',
				'maxLength'   => self::MAX_PHONE,
			),
			'consent'      => array(
				'description' => __( 'Agreement to send the description to the estimating service. Must be true.', 'af-estimates' ),
				'type'        => 'boolean',
			),
			'website'      => array(
				'description' => __( 'Leave empty. Filled only by spam bots.', 'af-estimates' ),
				'type'        => 'string',
			),
		);
	}

	/**
	 * Whether a name looks like a name: no link, web or email address, and not a sentence. The name is quoted in
	 * the emails the site sends, so a "name" carrying a link would turn the form into a way to mail anyone a link
	 * from this site.
	 *
	 * @param string $name Trimmed name.
	 */
	public static function is_plain_name( string $name ): bool {
		if ( 1 === preg_match( '~(://|www\.|@|\.(com|net|org|info|biz|io|co|ru|xyz|top|link|click|site|online|shop)\b)~i', $name ) ) {
			return false;
		}

		$words = preg_split( '/\s+/u', $name );

		return is_array( $words ) && count( $words ) <= self::MAX_NAME_WORDS;
	}

	/**
	 * A value from a fixed list, or null.
	 *
	 * @param mixed        $value   Submitted value.
	 * @param list<string> $choices Allowed values.
	 */
	private function choice( mixed $value, array $choices ): ?string {
		return is_string( $value ) && in_array( $value, $choices, true ) ? $value : null;
	}

	/**
	 * True for true, "true" or "1"; false for anything else.
	 *
	 * @param mixed $value Submitted value.
	 */
	private function boolean( mixed $value ): bool {
		return true === $value || ( is_string( $value ) && in_array( strtolower( $value ), array( 'true', '1' ), true ) ) || 1 === $value;
	}
}
