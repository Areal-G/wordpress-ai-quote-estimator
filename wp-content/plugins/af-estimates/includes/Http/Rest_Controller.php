<?php
/**
 * The estimate REST API.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Http;

use AlderFinch\Estimates\Submissions;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wp-json/af-estimates/v1. Visitors are anonymous, so each write checks the wp_rest nonce from
 * the X-WP-Nonce header itself instead of relying on cookie authentication.
 */
final class Rest_Controller {

	public const REST_NAMESPACE    = 'af-estimates/v1';
	public const REFERENCE_PATTERN = 'AF-\d{4}-\d{4,6}';

	/**
	 * Handles the requests.
	 *
	 * @var Submissions
	 */
	private Submissions $submissions;

	/**
	 * Creates the controller.
	 *
	 * @param Submissions $submissions Handles the requests.
	 */
	public function __construct( Submissions $submissions ) {
		$this->submissions = $submissions;
	}

	/**
	 * Registers the routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/estimates',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_estimate' ),
				'permission_callback' => array( $this, 'check_nonce' ),
				'validate_callback'   => array( $this, 'validate_estimate_request' ),
				'args'                => $this->submissions->validator()->rest_args(),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/estimates/(?P<reference>' . self::REFERENCE_PATTERN . ')/answers',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'answer_questions' ),
				'permission_callback' => array( $this, 'check_nonce' ),
				'validate_callback'   => array( $this, 'validate_answers_request' ),
				'args'                => array(
					'token'   => array(
						'description' => __( 'The token returned with the estimate.', 'af-estimates' ),
						'type'        => 'string',
					),
					'answers' => array(
						'description'          => __( 'Chosen option for each question, keyed by the question.', 'af-estimates' ),
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'string' ),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/estimates/(?P<reference>' . self::REFERENCE_PATTERN . ')/email',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'resend_email' ),
				'permission_callback' => array( $this, 'check_nonce' ),
				'args'                => array(
					'token' => array(
						'description' => __( 'The token returned with the estimate.', 'af-estimates' ),
						'type'        => 'string',
					),
				),
			)
		);
	}

	/**
	 * Allows the request only with a valid wp_rest nonce in X-WP-Nonce.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function check_nonce( \WP_REST_Request $request ): bool|\WP_Error {
		$nonce = (string) $request->get_header( 'X-WP-Nonce' );

		if ( '' !== $nonce && false !== wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return true;
		}

		return new \WP_Error(
			'af_bad_nonce',
			__( 'This page has been open for a while. Reload it and try again.', 'af-estimates' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Checks the estimate fields before the REST API's own schema checks, so the visitor gets one message per field.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function validate_estimate_request( \WP_REST_Request $request ): bool|\WP_Error {
		$params = $request->get_params();

		if ( is_string( $params['website'] ?? null ) && '' !== trim( $params['website'] ) ) {
			// The honeypot answer is decided by the callback; nothing else needs checking.
			return true;
		}

		$errors = $this->submissions->validator()->validate( $params )['errors'];

		return array() === $errors ? true : Submissions::invalid( $errors )->to_rest_error();
	}

	/**
	 * Checks that answers is an object of text values; whether they match the questions is checked later.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function validate_answers_request( \WP_REST_Request $request ): bool|\WP_Error {
		$answers = $request->get_param( 'answers' );

		if ( is_array( $answers ) && array() !== $answers && ! array_is_list( $answers ) && array_filter( $answers, 'is_string' ) === $answers ) {
			return true;
		}

		return Submissions::invalid( array( 'answers' => __( 'Choose one of the listed answers for each question.', 'af-estimates' ) ) )->to_rest_error();
	}

	/**
	 * POST /estimates.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function create_estimate( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->submissions->process( $request->get_params(), self::visitor_key() )->to_rest();
	}

	/**
	 * POST /estimates/{reference}/answers.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function answer_questions( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->submissions->answer( (string) $request['reference'], $request->get_params(), self::visitor_key() )->to_rest();
	}

	/**
	 * POST /estimates/{reference}/email.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function resend_email( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->submissions->resend_email( (string) $request['reference'], $request->get_params() )->to_rest();
	}

	/**
	 * The visitor's address. Only REMOTE_ADDR is used: forwarded-for headers are set by the client and would let
	 * anyone choose their own rate-limit bucket. Behind a reverse proxy, the proxy must set REMOTE_ADDR.
	 */
	public static function visitor_key(): string {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return false !== filter_var( $address, FILTER_VALIDATE_IP ) ? $address : 'unknown';
	}
}
