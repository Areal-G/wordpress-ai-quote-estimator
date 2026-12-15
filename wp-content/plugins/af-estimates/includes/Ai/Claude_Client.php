<?php
/**
 * Calls the Claude Messages API.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * One request to POST /v1/messages through the WordPress HTTP API, so it follows the site's proxy settings, adds
 * no Composer dependency that could clash with another plugin, and can be answered from recorded responses
 * through the pre_http_request filter.
 *
 * @phpstan-import-type Meta from Claude_Result
 */
final class Claude_Client {

	public const DEFAULT_BASE  = 'https://api.anthropic.com';
	public const BASE_CONST    = 'AF_ESTIMATES_API_BASE';
	public const API_VERSION   = '2026-10-21';
	public const FALLBACK_BETA = 'server-side-fallback-2026-07-01';
	public const MAX_TOKENS    = 16000;
	public const TIMEOUT       = 60;
	public const EFFORT        = 'medium';

	/**
	 * API key sent as x-api-key.
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * Model id.
	 *
	 * @var string
	 */
	private string $model;

	/**
	 * API base URL without a trailing slash.
	 *
	 * @var string
	 */
	private string $base_url;

	/**
	 * Creates a client.
	 *
	 * @param string $api_key  API key.
	 * @param string $model    Model id.
	 * @param string $base_url API base URL.
	 */
	public function __construct( string $api_key, string $model, string $base_url = self::DEFAULT_BASE ) {
		$this->api_key  = $api_key;
		$this->model    = $model;
		$this->base_url = untrailingslashit( $base_url );
	}

	/**
	 * Seconds a Messages API request may take.
	 */
	public static function timeout(): int {
		/**
		 * Filters how many seconds a Messages API request may take before the lead is priced by hand.
		 *
		 * @param int $seconds 60 by default.
		 */
		return max( 1, (int) apply_filters( 'af_estimates_api_timeout', self::TIMEOUT ) );
	}

	/**
	 * The base URL: the AF_ESTIMATES_API_BASE constant when defined (the Docker stack points it at a stand-in
	 * server), otherwise the public API.
	 */
	public static function base_url_from_config(): string {
		if ( defined( self::BASE_CONST ) ) {
			$base = constant( self::BASE_CONST );

			if ( is_string( $base ) && false !== filter_var( $base, FILTER_VALIDATE_URL ) ) {
				return $base;
			}
		}

		return self::DEFAULT_BASE;
	}

	/**
	 * The URL and wp_remote_post() arguments for one structured-output request.
	 *
	 * @param string               $system       System prompt.
	 * @param string               $user_message The user message.
	 * @param array<string, mixed> $schema       JSON schema the answer must follow.
	 * @return array{url: string, args: array{timeout: int, headers: array<string, string>, body: string}}
	 */
	public function build_request( string $system, string $user_message, array $schema ): array {
		$headers = array(
			'x-api-key'         => $this->api_key,
			'anthropic-version' => self::API_VERSION,
			'content-type'      => 'application/json',
		);

		$body = array(
			'model'         => $this->model,
			'max_tokens'    => self::MAX_TOKENS,
			'system'        => $system,
			'messages'      => array(
				array(
					'role'    => 'user',
					'content' => $user_message,
				),
			),
			'output_config' => array(
				'effort' => self::EFFORT,
				'format' => array(
					'type'   => 'json_schema',
					'schema' => $schema,
				),
			),
		);

		// A declined request is retried on a fallback model inside the same call; Haiku has no fallback model.
		if ( Models::supports_fallbacks( $this->model ) ) {
			$headers['anthropic-beta'] = self::FALLBACK_BETA;
			$body['fallbacks']         = 'default';
		}

		return array(
			'url'  => $this->base_url . '/v1/messages',
			'args' => array(
				'timeout' => self::timeout(),
				'headers' => $headers,
				'body'    => (string) wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			),
		);
	}

	/**
	 * Sends the request and returns the decoded JSON answer, or why there is none.
	 *
	 * @param string               $system       System prompt.
	 * @param string               $user_message The user message.
	 * @param array<string, mixed> $schema       JSON schema the answer must follow.
	 */
	public function send( string $system, string $user_message, array $schema ): Claude_Result {
		$request  = $this->build_request( $system, $user_message, $schema );
		$started  = microtime( true );
		$response = wp_remote_post( $request['url'], $request['args'] );
		$meta     = Claude_Result::empty_meta( $this->model );

		$meta['duration_ms'] = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			// Transports word their errors differently, so a failure that used up nearly all the allowed time is the timeout.
			$timed_out = $meta['duration_ms'] >= 0.9 * $request['args']['timeout'] * 1000;

			return Claude_Result::failure( $timed_out ? Claude_Result::TIMEOUT : Claude_Result::CONNECTION, $meta );
		}

		$meta['http_status'] = (int) wp_remote_retrieve_response_code( $response );
		$request_id          = wp_remote_retrieve_header( $response, 'request-id' );
		$meta['request_id']  = substr( sanitize_text_field( is_array( $request_id ) ? (string) reset( $request_id ) : $request_id ), 0, 100 );

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_array( $data ) ) {
			$meta = $this->read_meta( $data, $meta );
		}

		if ( 200 !== $meta['http_status'] ) {
			return Claude_Result::failure( Claude_Result::HTTP_ERROR, $meta );
		}

		if ( ! is_array( $data ) ) {
			return Claude_Result::failure( Claude_Result::INVALID_OUTPUT, $meta );
		}

		$stop_reason = $data['stop_reason'] ?? '';

		if ( 'refusal' === $stop_reason ) {
			return Claude_Result::failure( Claude_Result::REFUSAL, $meta );
		}

		if ( 'max_tokens' === $stop_reason ) {
			return Claude_Result::failure( Claude_Result::MAX_TOKENS, $meta );
		}

		$text   = $this->answer_text( $data );
		$output = null === $text ? null : json_decode( $text, true );

		if ( 'end_turn' !== $stop_reason || ! is_array( $output ) ) {
			return Claude_Result::failure( Claude_Result::INVALID_OUTPUT, $meta );
		}

		return Claude_Result::success( $output, $meta );
	}

	/**
	 * Reads the model that answered (a fallback model may have taken over) and the token counts.
	 *
	 * @param array<mixed> $data Decoded response.
	 * @param Meta         $meta Details so far.
	 * @return Meta
	 */
	private function read_meta( array $data, array $meta ): array {
		if ( isset( $data['model'] ) && is_string( $data['model'] ) && '' !== $data['model'] ) {
			$meta['model'] = substr( sanitize_text_field( $data['model'] ), 0, 100 );
		}

		$usage = isset( $data['usage'] ) && is_array( $data['usage'] ) ? $data['usage'] : array();

		$meta['input_tokens']  = isset( $usage['input_tokens'] ) && is_int( $usage['input_tokens'] ) ? $usage['input_tokens'] : 0;
		$meta['output_tokens'] = isset( $usage['output_tokens'] ) && is_int( $usage['output_tokens'] ) ? $usage['output_tokens'] : 0;

		return $meta;
	}

	/**
	 * The text of the answer. Thinking blocks come first and are skipped.
	 *
	 * @param array<mixed> $data Decoded response.
	 */
	private function answer_text( array $data ): ?string {
		$content = isset( $data['content'] ) && is_array( $data['content'] ) ? $data['content'] : array();

		foreach ( $content as $block ) {
			if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) && isset( $block['text'] ) && is_string( $block['text'] ) ) {
				return $block['text'];
			}
		}

		return null;
	}
}
