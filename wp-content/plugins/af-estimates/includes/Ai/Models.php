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
 */
final class Models {

	public const DEFAULT_MODEL = 'claude-opus-5-5';

	/**
	 * Typical tokens for one estimate, used for the cost hint on the settings page.
	 */
	private const TYPICAL_INPUT_TOKENS  = 3000;
	private const TYPICAL_OUTPUT_TOKENS = 1200;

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
		return array_keys( self::CATALOGUE );
	}

	/**
	 * Whether the id is one of the listed models.
	 *
	 * @param string $model Model id.
	 */
	public static function is_known( string $model ): bool {
		return isset( self::CATALOGUE[ $model ] );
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
		return self::CATALOGUE[ $model ]['fallbacks'] ?? false;
	}

	/**
	 * Cost of one call in dollars, or null for a model with no known price.
	 *
	 * @param string $model         Model id that answered.
	 * @param int    $input_tokens  Input tokens.
	 * @param int    $output_tokens Output tokens.
	 */
	public static function cost( string $model, int $input_tokens, int $output_tokens ): ?float {
		if ( ! isset( self::CATALOGUE[ $model ] ) ) {
			return null;
		}

		$prices = self::CATALOGUE[ $model ];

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
}
