<?php
/**
 * The estimate REST API.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Http;

use AlderFinch\Estimates\Request_Validator;
use AlderFinch\Estimates\Estimate_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wp-json/af-estimates/v1.
 *
 * Visitors are anonymous and the estimate page may be served from a page cache, so a nonce printed into the page
 * would go stale and lock visitors out. Anonymous requests therefore carry no nonce; they are guarded by the
 * honeypot, the hourly limits and a same-site check on the Origin (or Referer) header, which a browser always sets
 * on a cross-site POST. A logged-in user's request still carries X-WP-Nonce, and core's cookie check plus
 * check_request() verify it, so a logged-in session cannot be used from another site.
 *
 * Every REST request fires rest_api_init, the block editor's included, so the estimate flow is only built when one of
 * these routes runs. A request's fields are checked once: the result of the validate step is handed to the callback.
 *
 * @phpstan-import-type Visitor_Request from Request_Validator
 */
final class Rest_Controller {

	public const REST_NAMESPACE    = 'af-estimates/v1';
	public const REFERENCE_PATTERN = 'AF-\d{4}-\d{4,6}';

	/**
	 * Builds the estimate flow on first use.
	 *
	 * @var \Closure(): Estimate_Service
	 */
	private \Closure $factory;

	/**
	 * The estimate flow, once built.
	 *
	 * @var Estimate_Service|null
	 */
	private ?Estimate_Service $service = null;

	/**
	 * Checks the estimate fields.
	 *
	 * @var Request_Validator
	 */
	private Request_Validator $validator;

	/**
	 * Checked fields of the requests validated so far, by request.
	 *
	 * @var \WeakMap<\WP_REST_Request<array<string, mixed>>, Visitor_Request>
	 */
	private \WeakMap $checked;

	/**
	 * Creates the controller.
	 *
	 * @param \Closure(): Estimate_Service $factory   Builds the estimate flow.
	 * @param Request_Validator            $validator Checks the estimate fields.
	 */
	public function __construct( \Closure $factory, Request_Validator $validator ) {
		$this->factory   = $factory;
		$this->validator = $validator;
		$this->checked   = new \WeakMap();
	}

	/**
	 * The estimate flow.
	 */
	private function service(): Estimate_Service {
		if ( null === $this->service ) {
			$this->service = ( $this->factory )();
		}

		return $this->service;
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
				'permission_callback' => array( $this, 'check_request' ),
				'validate_callback'   => array( $this, 'validate_estimate_request' ),
				'args'                => $this->validator->rest_args(),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/estimates/(?P<reference>' . self::REFERENCE_PATTERN . ')/answers',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'answer_questions' ),
				'permission_callback' => array( $this, 'check_request' ),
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
				'permission_callback' => array( $this, 'check_request' ),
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
	 * Allows a request from this site: refuses a bad X-WP-Nonce, and a browser request whose Origin (or, without
	 * one, Referer) is another site.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function check_request( \WP_REST_Request $request ): bool|\WP_Error {
		$nonce = (string) $request->get_header( 'X-WP-Nonce' );

		if ( '' !== $nonce && false === wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error(
				'af_bad_nonce',
				__( 'This page has been open for a while. Reload it and try again.', 'af-estimates' ),
				array( 'status' => 403 )
			);
		}

		if ( ! self::is_same_site( $request ) ) {
			return new \WP_Error(
				'af_bad_origin',
				__( 'Send the estimate form from this website.', 'af-estimates' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Whether the request's Origin, or Referer when there is no Origin, is this site. A request with neither (a
	 * server-to-server call) passes; browsers always send Origin on a cross-site POST.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public static function is_same_site( \WP_REST_Request $request ): bool {
		$origin = (string) $request->get_header( 'Origin' );
		$source = '' !== $origin ? $origin : (string) $request->get_header( 'Referer' );

		if ( '' === $source ) {
			return true;
		}

		$host = wp_parse_url( $source, PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}

		$own = array_filter(
			array(
				wp_parse_url( home_url(), PHP_URL_HOST ),
				wp_parse_url( site_url(), PHP_URL_HOST ),
			),
			'is_string'
		);

		return in_array( strtolower( $host ), array_map( 'strtolower', $own ), true );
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

		$checked = $this->validator->validate( $params );

		if ( null === $checked['values'] ) {
			return Estimate_Service::invalid( $checked['errors'] )->to_rest_error();
		}

		$this->checked[ $request ] = $checked['values'];

		return true;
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

		return Estimate_Service::invalid( array( 'answers' => __( 'Choose one of the listed answers for each question.', 'af-estimates' ) ) )->to_rest_error();
	}

	/**
	 * POST /estimates.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function create_estimate( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->service()->process( $request->get_params(), self::visitor_key(), $this->checked[ $request ] ?? null )->to_rest();
	}

	/**
	 * POST /estimates/{reference}/answers.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function answer_questions( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->service()->answer( (string) $request['reference'], $request->get_params(), self::visitor_key() )->to_rest();
	}

	/**
	 * POST /estimates/{reference}/email.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function resend_email( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->service()->resend_email( (string) $request['reference'], $request->get_params() )->to_rest();
	}

	/**
	 * The visitor's limit key: see Visitor_Address.
	 */
	public static function visitor_key(): string {
		return Visitor_Address::key( $_SERVER );
	}
}
