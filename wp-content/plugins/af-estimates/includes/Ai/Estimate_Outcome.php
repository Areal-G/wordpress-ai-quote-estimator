<?php
/**
 * What the estimator returns.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Either an answer that Output_Validator has checked, or the reason there is none, plus the call details. Unlike
 * Claude_Result, which only says whether the API answered, an outcome is never "ok" with unchecked output.
 *
 * @phpstan-import-type Output from Output_Validator
 * @phpstan-import-type Meta from Claude_Result
 */
final class Estimate_Outcome {

	/**
	 * The checked answer, or null when there is none.
	 *
	 * @var Output|null
	 */
	private ?array $output;

	/**
	 * Call details: model, duration, tokens, request id, HTTP status and error code.
	 *
	 * @var Meta
	 */
	private array $meta;

	/**
	 * Use checked() or failed().
	 *
	 * @param Output|null $output The checked answer, or null.
	 * @param Meta        $meta   Call details.
	 */
	private function __construct( ?array $output, array $meta ) {
		$this->output = $output;
		$this->meta   = $meta;
	}

	/**
	 * An answer the plugin checked and trimmed.
	 *
	 * @param Output $output Checked answer.
	 * @param Meta   $meta   Call details.
	 */
	public static function checked( array $output, array $meta ): self {
		$meta['error'] = '';

		return new self( $output, $meta );
	}

	/**
	 * No usable answer.
	 *
	 * @param string $error One of the Claude_Result error constants.
	 * @param Meta   $meta  Call details known so far.
	 */
	public static function failed( string $error, array $meta ): self {
		$meta['error'] = $error;

		return new self( null, $meta );
	}

	/**
	 * Whether there is a checked answer.
	 */
	public function is_ok(): bool {
		return null !== $this->output;
	}

	/**
	 * The checked answer, or null when there is none.
	 *
	 * @return Output|null
	 */
	public function output(): ?array {
		return $this->output;
	}

	/**
	 * Why there is no answer, or an empty string.
	 */
	public function error(): string {
		return $this->meta['error'];
	}

	/**
	 * Call details.
	 *
	 * @return Meta
	 */
	public function meta(): array {
		return $this->meta;
	}
}
