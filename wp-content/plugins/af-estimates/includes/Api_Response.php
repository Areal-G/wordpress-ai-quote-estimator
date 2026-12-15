<?php
/**
 * An answer to a visitor request.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

/**
 * The HTTP status and JSON body for a request, shared by the REST controller and the PHP API.
 * Errors use the same body shape as a WP_Error sent through the REST API: code, message and data.
 */
final class Api_Response {

	/**
	 * HTTP status.
	 *
	 * @var int<100, 599>
	 */
	private int $status;

	/**
	 * JSON body.
	 *
	 * @var array<string, mixed>
	 */
	private array $body;

	/**
	 * Use ok() or error().
	 *
	 * @param int<100, 599>        $status HTTP status.
	 * @param array<string, mixed> $body   JSON body.
	 */
	private function __construct( int $status, array $body ) {
		$this->status = $status;
		$this->body   = $body;
	}

	/**
	 * A 200 answer.
	 *
	 * @param array<string, mixed> $body JSON body.
	 */
	public static function ok( array $body ): self {
		return new self( 200, $body );
	}

	/**
	 * An error answer.
	 *
	 * @param string               $code    Machine-readable code, such as af_rate_limited.
	 * @param string               $message What happened, for the visitor.
	 * @param int<100, 599>        $status  HTTP status.
	 * @param array<string, mixed> $data    Extra data, such as params or retry_after.
	 */
	public static function error( string $code, string $message, int $status, array $data = array() ): self {
		return new self(
			$status,
			array(
				'code'    => $code,
				'message' => $message,
				'data'    => array( 'status' => $status ) + $data,
			)
		);
	}

	/**
	 * Whether this is an error.
	 */
	public function is_error(): bool {
		return $this->status >= 400;
	}

	/**
	 * HTTP status.
	 *
	 * @return int<100, 599>
	 */
	public function status(): int {
		return $this->status;
	}

	/**
	 * JSON body.
	 *
	 * @return array<string, mixed>
	 */
	public function body(): array {
		return $this->body;
	}

	/**
	 * The answer as a REST response; errors become a WP_Error so the REST server formats them as usual.
	 */
	public function to_rest(): \WP_REST_Response|\WP_Error {
		return $this->is_error() ? $this->to_rest_error() : new \WP_REST_Response( $this->body, $this->status );
	}

	/**
	 * The answer as a WP_Error with the same code, message and data.
	 */
	public function to_rest_error(): \WP_Error {
		$data = is_array( $this->body['data'] ?? null ) ? $this->body['data'] : array( 'status' => $this->status );

		return new \WP_Error( (string) ( $this->body['code'] ?? 'af_error' ), (string) ( $this->body['message'] ?? '' ), $data );
	}
}
