<?php
/**
 * Handles estimate requests, follow-up answers and email resends.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

use AlderFinch\Estimates\Ai\Claude_Result;
use AlderFinch\Estimates\Ai\Estimator;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Http\Webhook_Dispatcher;
use AlderFinch\Estimates\Pricing\Price_Book;

defined( 'ABSPATH' ) || exit;

/**
 * The estimate flow behind the REST routes and the PHP API:
 *
 * Honeypot → field checks → visitor limit → lead cap → service area → site limit → model → price book → saved lead →
 * webhook and emails (both scheduled, so the visitor never waits on them).
 *
 * Whenever the assistant cannot price a request, the lead is still saved and the visitor is told a person will
 * price it by hand.
 *
 * @phpstan-import-type Lead from Lead_Repository
 * @phpstan-import-type Visitor_Request from Request_Validator
 * @phpstan-import-type Meta from Claude_Result
 */
final class Estimate_Service {

	public const SITE_BUCKET          = 'site';
	public const LEADS_BUCKET         = 'leads';
	public const EMAIL_RESEND_SECONDS = 10 * MINUTE_IN_SECONDS;
	public const MAX_ANSWER_LENGTH    = 300;

	/**
	 * The owner's settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Where prices come from.
	 *
	 * @var Price_Book
	 */
	private Price_Book $book;

	/**
	 * Stores leads.
	 *
	 * @var Lead_Repository
	 */
	private Lead_Repository $leads;

	/**
	 * Hourly limits.
	 *
	 * @var Rate_Limiter
	 */
	private Rate_Limiter $limiter;

	/**
	 * Asks the model for items and quantities.
	 *
	 * @var Estimator
	 */
	private Estimator $estimator;

	/**
	 * Sends leads to the webhook.
	 *
	 * @var Webhook_Dispatcher
	 */
	private Webhook_Dispatcher $webhooks;

	/**
	 * Sends emails.
	 *
	 * @var Mailer
	 */
	private Mailer $mailer;

	/**
	 * Creates the service.
	 *
	 * @param Settings           $settings  The owner's settings.
	 * @param Price_Book         $book      Where prices come from.
	 * @param Lead_Repository    $leads     Stores leads.
	 * @param Rate_Limiter       $limiter   Hourly limits.
	 * @param Estimator          $estimator Asks the model for items and quantities.
	 * @param Webhook_Dispatcher $webhooks  Sends leads to the webhook.
	 * @param Mailer             $mailer    Sends emails.
	 */
	public function __construct(
		Settings $settings,
		Price_Book $book,
		Lead_Repository $leads,
		Rate_Limiter $limiter,
		Estimator $estimator,
		Webhook_Dispatcher $webhooks,
		Mailer $mailer
	) {
		$this->settings  = $settings;
		$this->book      = $book;
		$this->leads     = $leads;
		$this->limiter   = $limiter;
		$this->estimator = $estimator;
		$this->webhooks  = $webhooks;
		$this->mailer    = $mailer;
	}

	/**
	 * Handles a new request and returns the answer body (the PHP API used by the seed script). Same rules and
	 * answers as the REST route, minus the nonce; errors come back in the REST error shape.
	 *
	 * @param array<mixed> $params      Request fields.
	 * @param string       $visitor_key Identifies the caller for the per-visitor limit.
	 * @return array<string, mixed>
	 */
	public function submit( array $params, string $visitor_key ): array {
		return $this->process( $params, $visitor_key )->body();
	}

	/**
	 * Handles a new estimate request.
	 *
	 * @param array<mixed>         $params      Request fields.
	 * @param string               $visitor_key Identifies the caller for the per-visitor limit.
	 * @param Visitor_Request|null $checked     The fields already checked by the REST route; checked here when null.
	 */
	public function process( array $params, string $visitor_key, ?array $checked = null ): Api_Response {
		if ( '' !== ( is_string( $params['website'] ?? null ) ? trim( $params['website'] ) : '' ) ) {
			// Only bots fill the hidden field. They get the same answer as spam, and nothing is saved or sent.
			return $this->not_a_job_answer();
		}

		if ( null === $checked ) {
			$result = $this->validator()->validate( $params );

			if ( null === $result['values'] ) {
				return self::invalid( $result['errors'] );
			}

			$checked = $result['values'];
		}

		$request      = $checked;
		$visitor_hash = Visitor_Token::visitor_hash( $visitor_key );
		$limited      = $this->visitor_limit( $visitor_hash );

		if ( null !== $limited ) {
			return $limited;
		}

		$busy = $this->lead_limit();

		if ( null !== $busy ) {
			return $busy;
		}

		if ( ! $this->in_service_area( $request['zip'] ) ) {
			return $this->save_for_pricing_by_hand( $request, $visitor_hash, 'outside_area', null );
		}

		// The slot is taken before the call, so parallel requests cannot all spend under the same count.
		if ( $this->limiter->consume( self::SITE_BUCKET, $this->settings->site_limit() ) > 0 ) {
			return $this->save_for_pricing_by_hand( $request, $visitor_hash, 'site_limit', null );
		}

		$result = $this->estimator->estimate( $this->model_request( $request ) );
		$output = $result->checked();

		if ( null === $output ) {
			return $this->save_for_pricing_by_hand( $request, $visitor_hash, 'unavailable', $result->meta() );
		}

		if ( 'needs_detail' === $output['status'] ) {
			return Api_Response::ok(
				array(
					'status'    => 'needs_detail',
					'questions' => $output['questions'],
				)
			);
		}

		if ( 'not_a_job' === $output['status'] ) {
			$this->leads->create(
				$this->lead_columns( $request, $visitor_hash, Visitor_Token::generate() ) + array(
					'status'         => 'not_a_job',
					'pricing'        => 'none',
					'ai_meta'        => $result->meta(),
					'webhook_status' => 'not_sent',
				)
			);

			return $this->not_a_job_answer();
		}

		$estimate = ( new Estimate_Presenter( $this->book ) )->build( $output, $request['project_type'] );

		if ( array() === $estimate['items'] ) {
			$meta          = $result->meta();
			$meta['error'] = Claude_Result::INVALID_OUTPUT;

			return $this->save_for_pricing_by_hand( $request, $visitor_hash, 'unavailable', $meta );
		}

		$token = Visitor_Token::generate();
		$lead  = $this->leads->create(
			$this->lead_columns( $request, $visitor_hash, $token ) + array(
				'pricing'       => 'ai',
				'estimate'      => $estimate,
				'estimate_low'  => $estimate['low'],
				'estimate_high' => $estimate['high'],
				'ai_meta'       => $result->meta(),
			)
		);

		$this->webhooks->queue( $lead['id'] );
		$email_sent = $this->mailer->queue( $lead );

		return Api_Response::ok( ( new Estimate_Presenter( $this->book ) )->answer( $lead, $token, $email_sent ) );
	}

	/**
	 * Re-prices an estimate with the visitor's answers to its follow-up questions.
	 *
	 * @param string       $reference   Lead reference.
	 * @param array<mixed> $params      token and answers (question → chosen option).
	 * @param string       $visitor_key Identifies the caller for the per-visitor limit.
	 */
	public function answer( string $reference, array $params, string $visitor_key ): Api_Response {
		$lead = $this->lead_for_token( $reference, $params['token'] ?? null );

		if ( null === $lead || 'ai' !== $lead['pricing'] ) {
			return self::not_found();
		}

		$answers = $this->checked_answers( $lead, $params['answers'] ?? null );

		if ( null === $answers ) {
			return self::invalid( array( 'answers' => __( 'Choose one of the listed answers for each question.', 'af-estimates' ) ) );
		}

		$limited = $this->visitor_limit( Visitor_Token::visitor_hash( $visitor_key ) );

		if ( null !== $limited ) {
			return $limited;
		}

		$retry_after = $this->limiter->consume( self::SITE_BUCKET, $this->settings->site_limit() );

		if ( $retry_after > 0 ) {
			return Api_Response::error(
				'af_rate_limited',
				__( "We're pricing a lot of requests right now. Try again in a few minutes.", 'af-estimates' ),
				429,
				array(
					'retry_after' => $retry_after,
					'limit'       => $this->settings->site_limit(),
				)
			);
		}

		$answers = array_merge( array_map( 'strval', Lead_Repository::decode( $lead['answers'] ) ), $answers );
		$result  = $this->estimator->estimate( $this->model_request( $this->request_from_lead( $lead ) ), $answers );
		$output  = $result->checked();
		$priced  = null !== $output && 'estimate' === $output['status']
			? ( new Estimate_Presenter( $this->book ) )->build( $output, $lead['project_type'] )
			: null;

		if ( null === $priced || array() === $priced['items'] ) {
			// The earlier estimate stays on the lead; the answers are kept for the person who prices it.
			$this->leads->update(
				$lead['id'],
				array(
					'answers' => $answers,
					'ai_meta' => $result->is_ok() ? array( 'error' => Claude_Result::INVALID_OUTPUT ) + $result->meta() : $result->meta(),
				)
			);

			return Api_Response::ok( $this->by_hand_body( $lead['reference'], 'unavailable', false ) );
		}

		$this->leads->update(
			$lead['id'],
			array(
				'answers'       => $answers,
				'estimate'      => $priced,
				'estimate_low'  => $priced['low'],
				'estimate_high' => $priced['high'],
				'ai_meta'       => $result->meta(),
			)
		);

		$updated = $this->leads->find( $lead['id'] ) ?? $lead;

		return Api_Response::ok( ( new Estimate_Presenter( $this->book ) )->answer( $updated, (string) $params['token'], false, true ) );
	}

	/**
	 * Emails the visitor another copy of their estimate while they wait, at most once every 10 minutes (counted from
	 * the request too, since its own email goes out in the background) and within the address's daily limit.
	 *
	 * @param string       $reference Lead reference.
	 * @param array<mixed> $params    token.
	 */
	public function resend_email( string $reference, array $params ): Api_Response {
		$lead = $this->lead_for_token( $reference, $params['token'] ?? null );

		if ( null === $lead || 'not_a_job' === $lead['status'] ) {
			return self::not_found();
		}

		$last_sent = max( (int) strtotime( $lead['created_at'] . ' UTC' ), $this->mailer->last_visitor_email_time( $lead['id'] ) ?? 0 );

		if ( time() - $last_sent < self::EMAIL_RESEND_SECONDS ) {
			return Api_Response::error(
				'af_rate_limited',
				__( 'We sent a copy a few minutes ago. Check your spam folder, or ask again in a few minutes.', 'af-estimates' ),
				429,
				array( 'retry_after' => $last_sent + self::EMAIL_RESEND_SECONDS - time() )
			);
		}

		if ( $this->mailer->recipient_is_full( $lead['email'] ) ) {
			return Api_Response::error(
				'af_rate_limited',
				__( 'We’ve sent this address all the emails we can for today. Check your spam folder, or call us.', 'af-estimates' ),
				429,
				array( 'retry_after' => DAY_IN_SECONDS )
			);
		}

		if ( ! $this->mailer->send_visitor_copy( $lead ) ) {
			return Api_Response::error(
				'af_email_failed',
				__( "We couldn't send the email just now. Try again in a few minutes.", 'af-estimates' ),
				503
			);
		}

		return Api_Response::ok(
			array(
				'sent'  => true,
				'email' => $lead['email'],
			)
		);
	}

	/**
	 * A 400 answer with one message per field.
	 *
	 * @param array<string, string> $errors Messages keyed by field.
	 */
	public static function invalid( array $errors ): Api_Response {
		return Api_Response::error(
			'af_invalid_request',
			__( 'Some details need another look.', 'af-estimates' ),
			400,
			array( 'params' => $errors )
		);
	}

	/**
	 * The 404 for an unknown reference and for a wrong token alike, so references cannot be probed.
	 */
	public static function not_found(): Api_Response {
		return Api_Response::error( 'af_not_found', __( "We couldn't find that estimate.", 'af-estimates' ), 404 );
	}

	/**
	 * The field validator, built from the price book's project types.
	 */
	public function validator(): Request_Validator {
		return new Request_Validator( array_keys( $this->book->project_types() ) );
	}

	/**
	 * Saves a lead that a person will price, sends it on and tells the visitor when to expect a reply.
	 *
	 * @param Visitor_Request $request      Checked request.
	 * @param string          $visitor_hash Hashed visitor address.
	 * @param string          $reason       unavailable, site_limit or outside_area.
	 * @param Meta|null       $meta         The failed call's details, when there was a call.
	 */
	private function save_for_pricing_by_hand( array $request, string $visitor_hash, string $reason, ?array $meta ): Api_Response {
		$lead = $this->leads->create(
			$this->lead_columns( $request, $visitor_hash, Visitor_Token::generate() ) + array(
				'pricing'        => 'by_hand',
				'pricing_reason' => $reason,
				'ai_meta'        => $meta ?? array(),
			)
		);

		$this->webhooks->queue( $lead['id'] );

		return Api_Response::ok( $this->by_hand_body( $lead['reference'], $reason, $this->mailer->queue( $lead ) ) );
	}

	/**
	 * The price_by_hand answer.
	 *
	 * @param string $reference  Lead reference.
	 * @param string $reason     unavailable, site_limit or outside_area.
	 * @param bool   $email_sent Whether the visitor was emailed a receipt.
	 * @return array<string, mixed>
	 */
	private function by_hand_body( string $reference, string $reason, bool $email_sent ): array {
		return array(
			'status'     => 'price_by_hand',
			'reference'  => $reference,
			'reason'     => $reason,
			'reply_by'   => self::reply_by( $reason ),
			'email_sent' => $email_sent,
		);
	}

	/**
	 * When the team will reply: noon on the next working day, or two working days when outside the area.
	 *
	 * @param string $reason Why the lead is priced by hand.
	 */
	public static function reply_by( string $reason ): string {
		return Working_Days::reply_by( 'outside_area' === $reason ? 2 : 1 );
	}

	/**
	 * The answer for spam and offers.
	 */
	private function not_a_job_answer(): Api_Response {
		return Api_Response::ok(
			array(
				'status'  => 'not_a_job',
				'message' => __( "This form is for renovation estimates. If you have a project in mind, tell us about it and we'll price it.", 'af-estimates' ),
			)
		);
	}

	/**
	 * A 429 when the site has saved its hourly cap of leads, otherwise counts the request and returns null.
	 *
	 * Every saved lead sends two emails, priced or not, so this caps how many emails strangers can make the site
	 * send, even when the estimating limit has already moved requests to pricing by hand. The cap is twice the
	 * site's estimate limit (at least 20) and can be changed with the af_estimates_lead_cap filter.
	 */
	private function lead_limit(): ?Api_Response {
		/**
		 * Filters how many requests the site saves as leads per hour.
		 *
		 * @param int $cap Twice the hourly estimate limit, at least 20.
		 */
		$cap         = max( 1, (int) apply_filters( 'af_estimates_lead_cap', max( 20, 2 * $this->settings->site_limit() ) ) );
		$retry_after = $this->limiter->consume( self::LEADS_BUCKET, $cap );

		if ( 0 === $retry_after ) {
			return null;
		}

		$phone = $this->settings->phone();

		return Api_Response::error(
			'af_busy',
			'' !== $phone
				/* translators: %s: phone number. */
				? sprintf( __( 'We’re getting a lot of requests right now. Try again in a few minutes, or call us at %s.', 'af-estimates' ), $phone )
				: __( 'We’re getting a lot of requests right now. Try again in a few minutes.', 'af-estimates' ),
			429,
			array( 'retry_after' => $retry_after )
		);
	}

	/**
	 * A 429 when this visitor has used up the hourly limit, otherwise counts the request and returns null.
	 *
	 * @param string $visitor_hash Hashed visitor address.
	 */
	private function visitor_limit( string $visitor_hash ): ?Api_Response {
		$limit       = $this->settings->visitor_limit();
		$retry_after = $this->limiter->consume( Rate_Limiter::visitor_bucket( $visitor_hash ), $limit );

		if ( $retry_after > 0 ) {
			return Api_Response::error(
				'af_rate_limited',
				/* translators: %d: estimates allowed per hour. */
				sprintf( _n( "That's %d estimate in an hour.", "That's %d estimates in an hour.", $limit, 'af-estimates' ), $limit ),
				429,
				array(
					'retry_after' => $retry_after,
					'limit'       => $limit,
				)
			);
		}

		return null;
	}

	/**
	 * Whether a ZIP code starts with one of the service area's prefixes. An empty service area means everywhere.
	 *
	 * @param string $zip Five-digit ZIP code.
	 */
	private function in_service_area( string $zip ): bool {
		$prefixes = $this->settings->service_area();

		if ( array() === $prefixes ) {
			return true;
		}

		foreach ( $prefixes as $prefix ) {
			if ( str_starts_with( $zip, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The lead whose reference and token both match, or null.
	 *
	 * @param string $reference Lead reference.
	 * @param mixed  $token     Token from the request.
	 * @return Lead|null
	 */
	private function lead_for_token( string $reference, mixed $token ): ?array {
		$lead = $this->leads->find_by_reference( $reference );

		if ( null === $lead || ! is_string( $token ) || ! Visitor_Token::matches( $token, $lead['token_hash'] ) ) {
			return null;
		}

		return $lead;
	}

	/**
	 * Answers that match the estimate's questions: an offered option, or short text for a question without options.
	 *
	 * @param Lead  $lead Lead with the questions.
	 * @param mixed $raw  Submitted answers.
	 * @return array<string, string>|null
	 */
	private function checked_answers( array $lead, mixed $raw ): ?array {
		if ( ! is_array( $raw ) || array() === $raw ) {
			return null;
		}

		$questions = array();
		$estimate  = Lead_Repository::decode( $lead['estimate'] );

		foreach ( is_array( $estimate['questions'] ?? null ) ? $estimate['questions'] : array() as $question ) {
			if ( is_array( $question ) && isset( $question['question'] ) && is_string( $question['question'] ) ) {
				$questions[ $question['question'] ] = is_array( $question['options'] ?? null ) ? $question['options'] : array();
			}
		}

		$answers = array();

		foreach ( $raw as $question => $choice ) {
			if ( ! is_string( $question ) || ! isset( $questions[ $question ] ) || ! is_string( $choice ) ) {
				return null;
			}

			$options = $questions[ $question ];
			$choice  = trim( sanitize_text_field( $choice ) );

			if ( '' === $choice || ( array() !== $options ? ! in_array( $choice, $options, true ) : mb_strlen( $choice ) > self::MAX_ANSWER_LENGTH ) ) {
				return null;
			}

			$answers[ $question ] = $choice;
		}

		return $answers;
	}

	/**
	 * The request fields sent to the model.
	 *
	 * @param Visitor_Request $request Checked request.
	 * @return array{project_type: string, description: string, home_built: string, start: string, zip: string, finish: string}
	 */
	private function model_request( array $request ): array {
		return array(
			'project_type' => $request['project_type'],
			'description'  => $request['description'],
			'home_built'   => $request['home_built'],
			'start'        => $request['start'],
			'zip'          => $request['zip'],
			'finish'       => $request['finish'],
		);
	}

	/**
	 * The request as it was saved with a lead.
	 *
	 * @param Lead $lead Lead.
	 * @return Visitor_Request
	 */
	private function request_from_lead( array $lead ): array {
		return array(
			'project_type' => $lead['project_type'],
			'description'  => $lead['description'],
			'home_built'   => $lead['home_built'],
			'start'        => $lead['start_window'],
			'zip'          => $lead['zip'],
			'finish'       => $lead['finish'],
			'name'         => $lead['name'],
			'email'        => $lead['email'],
			'phone'        => $lead['phone'],
		);
	}

	/**
	 * Lead columns from a checked request.
	 *
	 * @param Visitor_Request $request      Checked request.
	 * @param string          $visitor_hash Hashed visitor address.
	 * @param string          $token        The visitor's token; only its hash is stored.
	 * @return array<string, mixed>
	 */
	private function lead_columns( array $request, string $visitor_hash, string $token ): array {
		return array(
			'token_hash'   => Visitor_Token::hash( $token ),
			'project_type' => $request['project_type'],
			'description'  => $request['description'],
			'home_built'   => $request['home_built'],
			'start_window' => $request['start'],
			'zip'          => $request['zip'],
			'finish'       => $request['finish'],
			'name'         => $request['name'],
			'email'        => $request['email'],
			'phone'        => $request['phone'],
			'visitor_hash' => $visitor_hash,
			'consent_at'   => gmdate( 'Y-m-d H:i:s' ),
		);
	}
}
