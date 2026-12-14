<?php
/**
 * The outcome of one Messages API call.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Either the model's decoded answer or the reason there is none, plus what the call cost and how long it took.
 *
 * @phpstan-import-type Output from Output_Validator
 * @phpstan-type Meta array{
 *     model: string,
 *     duration_ms: int,
 *     input_tokens: int,
 *     output_tokens: int,
 *     request_id: string,
 *     http_status: int,
 *     error: string
 * }
 */
final class Claude_Result {

	public const NO_KEY         = 'no_key';
	public const TIMEOUT        = 'timeout';
	public const CONNECTION     = 'connection';
	public const HTTP_ERROR     = 'http_error';
	public const REFUSAL        = 'refusal';
	public const MAX_TOKENS     = 'max_tokens';
	public const INVALID_OUTPUT = 'invalid_output';

	/**
	 * The decoded answer, or null on failure.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $output;

	/**
	 * Call details: model, duration, tokens, request id, HTTP status and error code.
	 *
	 * @var Meta
	 */
	private array $meta;

	/**
	 * The answer after Output_Validator checked it; null until then.
	 *
	 * @var Output|null
	 */
	private ?array $checked = null;

	/**
	 * Use success() or failure().
	 *
	 * @param array<string, mixed>|null $output The decoded answer, or null on failure.
	 * @param Meta                      $meta   Call details.
	 */
	private function __construct( ?array $output, array $meta ) {
		$this->output = $output;
		$this->meta   = $meta;
	}

	/**
	 * A usable answer.
	 *
	 * @param array<string, mixed> $output Decoded answer.
	 * @param Meta                 $meta   Call details.
	 */
	public static function success( array $output, array $meta ): self {
		$meta['error'] = '';

		return new self( $output, $meta );
	}

	/**
	 * No usable answer.
	 *
	 * @param string $error One of the class constants.
	 * @param Meta   $meta  Call details known so far.
	 */
	public static function failure( string $error, array $meta ): self {
		$meta['error'] = $error;

		return new self( null, $meta );
	}

	/**
	 * Empty call details, for failures before or without a response.
	 *
	 * @param string $model Model that was asked.
	 * @return Meta
	 */
	public static function empty_meta( string $model ): array {
		return array(
			'model'         => $model,
			'duration_ms'   => 0,
			'input_tokens'  => 0,
			'output_tokens' => 0,
			'request_id'    => '',
			'http_status'   => 0,
			'error'         => '',
		);
	}

	/**
	 * Whether there is a usable answer.
	 */
	public function is_ok(): bool {
		return null !== $this->output;
	}

	/**
	 * The decoded answer; empty when there is none.
	 *
	 * @return array<string, mixed>
	 */
	public function output(): array {
		return $this->output ?? array();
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

	/**
	 * The same call details with the checked answer, after the plugin checks and trims the model's output.
	 *
	 * @param Output $output Checked answer.
	 */
	public function with_output( array $output ): self {
		$result          = self::success( $output, $this->meta );
		$result->checked = $output;

		return $result;
	}

	/**
	 * The checked answer, or null when the call failed or the answer was not checked.
	 *
	 * @return Output|null
	 */
	public function checked(): ?array {
		return $this->checked;
	}
}
