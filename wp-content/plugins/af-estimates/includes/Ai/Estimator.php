<?php
/**
 * Asks the model which price book items a request needs.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Ai;

use AlderFinch\Estimates\Pricing\Price_Book;
use AlderFinch\Estimates\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the prompt, makes the call and checks the answer. Prices are not its concern: it returns items and
 * quantities, and the calculator prices them.
 */
final class Estimator {

	/**
	 * The owner's settings: model, API key and business text.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * The price book the model picks from.
	 *
	 * @var Price_Book
	 */
	private Price_Book $book;

	/**
	 * Builds the API client for a key and a model.
	 *
	 * @var \Closure(string, string): Claude_Client
	 */
	private \Closure $client_factory;

	/**
	 * Creates the estimator.
	 *
	 * @param Settings                                       $settings       The owner's settings.
	 * @param Price_Book                                     $book           The price book the model picks from.
	 * @param (\Closure(string, string): Claude_Client)|null $client_factory Builds the client from the API key and model;
	 *                                                                       defaults to one for the configured API base.
	 */
	public function __construct( Settings $settings, Price_Book $book, ?\Closure $client_factory = null ) {
		$this->settings       = $settings;
		$this->book           = $book;
		$this->client_factory = $client_factory ?? static fn( string $api_key, string $model ): Claude_Client => new Claude_Client( $api_key, $model, Claude_Client::base_url_from_config() );
	}

	/**
	 * Asks for items and quantities for a request. The result holds a validated answer, or the reason there is
	 * none (no key, timeout, refusal, cut-off or unusable output).
	 *
	 * @param array{project_type: string, description: string, home_built: string, start: string, zip: string, finish: string} $request Visitor's request.
	 * @param array<string, string>                                                                                            $answers Answers to earlier questions.
	 */
	public function estimate( array $request, array $answers = array() ): Estimate_Outcome {
		$model   = $this->settings->model();
		$api_key = $this->settings->api_key();

		if ( '' === $api_key ) {
			return Estimate_Outcome::failed( Claude_Result::NO_KEY, Claude_Result::empty_meta( $model ) );
		}

		$prompt = new Estimate_Prompt( $this->book );
		$client = ( $this->client_factory )( $api_key, $model );
		$result = $client->send(
			$prompt->system( $this->settings->business_name(), $this->settings->business() ),
			$prompt->user_message( $request, $answers ),
			$prompt->schema()
		);

		if ( ! $result->is_ok() ) {
			return Estimate_Outcome::failed( $result->error(), $result->meta() );
		}

		$output = ( new Output_Validator( $this->book ) )->validate( $result->output() );

		if ( null === $output ) {
			return Estimate_Outcome::failed( Claude_Result::INVALID_OUTPUT, $result->meta() );
		}

		return Estimate_Outcome::checked( $output, $result->meta() );
	}
}
