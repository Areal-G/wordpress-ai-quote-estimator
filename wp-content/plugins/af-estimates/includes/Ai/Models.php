<?php
/**
 * The Claude models the owner can choose from.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Model ids, prices per million tokens and whether the server-side fallback applies to the model.
 *
 * @phpstan-type Model_Entry array{input: float, output: float, fallbacks: bool, as_of: string}
 */
final class Models {

	public const DEFAULT_MODEL = 'claude-opus-5-5';

	/**
	 * Typical tokens for one estimate, used for the cost hint on the settings page.
	 */
	private const TYPICAL_INPUT_TOKENS  = 3000;
	private const TYPICAL_OUTPUT_TOKENS = 1200;

	/**
	 * The date the list prices below were last checked (Y-m-d).
	 */
	public const PRICES_AS_OF = '2026-12-01';

	/**
	 * Dollars per million input and output tokens. Haiku has no server-side fallback model, so the request
	 * leaves the fallback out for it.
	 */
	private const CATALOGUE = array(
		'claude-opus-5-5'   => array(
			'input'     => 4.0,
			'output'    => 20.0,
			'fallbacks' => true,
		),
		'claude-sonnet-5-5' => array(
			'input'     => 2.0,
			'output'    => 10.0,
			'fallbacks' => true,
		),
		'claude-haiku-5-5'  => array(
			'input'     => 0.10,
			'output'    => 0.50,
			'fallbacks' => false,
		),
	);

	/**
	 * Model ids in the order the settings page lists them.
	 *
	 * @return list<string>
	 */
	public static function ids(): array {
		return array_keys( self::catalogue() );
	}

	/**
	 * Whether the id is one of the listed models.
	 *
	 * @param string $model Model id.
	 */
	public static function is_known( string $model ): bool {
		return isset( self::catalogue()[ $model ] );
	}

	/**
	 * The option text for the model select.
	 *
	 * @param string $model Model id.
	 */
	public static function label( string $model ): string {
		$notes = array(
			'claude-opus-5-5'   => __( 'best estimates', 'af-estimates' ),
			'claude-sonnet-5-5' => __( 'faster, costs less', 'af-estimates' ),
			'claude-haiku-5-5'  => __( 'fastest, costs least', 'af-estimates' ),
		);

		return isset( $notes[ $model ] ) ? sprintf( '%s (%s)', $model, $notes[ $model ] ) : $model;
	}

	/**
	 * Whether requests to this model ask for the server-side fallback on a refusal.
	 *
	 * @param string $model Model id.
	 */
	public static function supports_fallbacks( string $model ): bool {
		return self::catalogue()[ $model ]['fallbacks'] ?? false;
	}

	/**
	 * Cost of one call in dollars, or null for a model with no known price.
	 *
	 * @param string $model         Model id that answered.
	 * @param int    $input_tokens  Input tokens.
	 * @param int    $output_tokens Output tokens.
	 */
	public static function cost( string $model, int $input_tokens, int $output_tokens ): ?float {
		$prices = self::catalogue()[ $model ] ?? null;

		if ( null === $prices ) {
			return null;
		}

		return ( $input_tokens * $prices['input'] + $output_tokens * $prices['output'] ) / 1000000;
	}

	/**
	 * Cost of a typical estimate with this model, for the settings page.
	 *
	 * @param string $model Model id.
	 */
	public static function typical_cost( string $model ): ?float {
		return self::cost( $model, self::TYPICAL_INPUT_TOKENS, self::TYPICAL_OUTPUT_TOKENS );
	}

	/**
	 * The date the model's list price was last checked, or null for a model with no known price.
	 *
	 * @param string $model Model id.
	 */
	public static function prices_as_of( string $model ): ?string {
		return self::catalogue()[ $model ]['as_of'] ?? null;
	}

	/**
	 * The models on offer, after the af_estimates_models filter. Entries with a missing or negative price are left out,
	 * so a bad filter can't make the cost hint or the per-lead cost wrong.
	 *
	 * @return array<string, Model_Entry>
	 */
	private static function catalogue(): array {
		$defaults = array();

		foreach ( self::CATALOGUE as $id => $entry ) {
			$defaults[ $id ] = $entry + array( 'as_of' => self::PRICES_AS_OF );
		}

		/**
		 * Filters the models the settings page offers and the prices the costs are worked out with.
		 *
		 * @param array<string, array{input: float, output: float, fallbacks: bool, as_of: string}> $models Dollars per
		 *        million input and output tokens, whether the server-side fallback applies, and the date (Y-m-d) the
		 *        prices were checked, keyed by model id.
		 */
		$filtered = apply_filters( 'af_estimates_models', $defaults );
		$models   = array();

		foreach ( is_array( $filtered ) ? $filtered : $defaults as $id => $entry ) {
			if ( ! is_string( $id ) || '' === $id || ! is_array( $entry ) ) {
				continue;
			}

			$input  = $entry['input'] ?? null;
			$output = $entry['output'] ?? null;

			if ( ! is_numeric( $input ) || ! is_numeric( $output ) || $input < 0 || $output < 0 ) {
				continue;
			}

			$as_of = $entry['as_of'] ?? '';

			$models[ $id ] = array(
				'input'     => (float) $input,
				'output'    => (float) $output,
				'fallbacks' => true === ( $entry['fallbacks'] ?? false ),
				'as_of'     => is_string( $as_of ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $as_of ) ? $as_of : self::PRICES_AS_OF,
			);
		}

		return array() !== $models ? $models : $defaults;
	}
}
