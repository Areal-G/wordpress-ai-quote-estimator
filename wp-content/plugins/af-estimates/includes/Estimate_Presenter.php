<?php
/**
 * Turns a priced lead into the estimate the visitor sees.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

use AlderFinch\Estimates\Ai\Output_Validator;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Pricing\Calculator;
use AlderFinch\Estimates\Pricing\Price_Book;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the estimate stored with a lead from the checked model output, and the `estimate` answer of the REST API
 * from a lead.
 *
 * @phpstan-import-type Output from Output_Validator
 * @phpstan-import-type Priced from Calculator
 * @phpstan-import-type Lead from Lead_Repository
 * @phpstan-import-type Question from Output_Validator
 * @phpstan-import-type Tier from Price_Book
 * @phpstan-type Exclusion array{label: string, low: int|null, high: int|null}
 * @phpstan-type Stored_Estimate array{
 *     summary: string,
 *     currency: string,
 *     items: Priced['items'],
 *     subtotal_low: int,
 *     subtotal_high: int,
 *     management: Priced['management'],
 *     round_to: int,
 *     low: int,
 *     high: int,
 *     questions: list<Question>,
 *     assumptions: list<string>,
 *     not_included: list<Exclusion>,
 *     tiers: list<Tier>
 * }
 */
final class Estimate_Presenter {

	public const VALID_DAYS = 30;

	/**
	 * Where prices come from.
	 *
	 * @var Price_Book
	 */
	private Price_Book $book;

	/**
	 * Creates the presenter.
	 *
	 * @param Price_Book $book Where prices come from.
	 */
	public function __construct( Price_Book $book ) {
		$this->book = $book;
	}

	/**
	 * Prices checked model output into the estimate stored with the lead.
	 *
	 * @param Output $output       Checked model output.
	 * @param string $project_type Project type slug, for the typical ranges.
	 * @return Stored_Estimate
	 */
	public function build( array $output, string $project_type ): array {
		$priced = ( new Calculator( $this->book ) )->price( $output['items'] );

		return array(
			'summary'       => $output['summary'],
			'currency'      => $this->book->currency(),
			'items'         => $priced['items'],
			'subtotal_low'  => $priced['subtotal_low'],
			'subtotal_high' => $priced['subtotal_high'],
			'management'    => $priced['management'],
			'round_to'      => $priced['round_to'],
			'low'           => $priced['low'],
			'high'          => $priced['high'],
			'questions'     => $output['questions'],
			'assumptions'   => $output['assumptions'],
			'not_included'  => $this->exclusions( $output['not_included'] ),
			'tiers'         => $this->book->tiers( $project_type ),
		);
	}

	/**
	 * The REST `estimate` answer for a lead.
	 *
	 * @param Lead   $lead       Lead with a stored estimate.
	 * @param string $token      The visitor's token (given once, or echoed back from their request).
	 * @param bool   $email_sent Whether a copy was just emailed.
	 * @param bool   $echo_answers Whether to include the visitor's answers (after follow-up questions).
	 * @return array<string, mixed>
	 */
	public function answer( array $lead, string $token, bool $email_sent, bool $echo_answers = false ): array {
		$estimate = Lead_Repository::decode( $lead['estimate'] );

		$body = array(
			'status'       => 'estimate',
			'reference'    => $lead['reference'],
			'token'        => $token,
			'summary'      => (string) ( $estimate['summary'] ?? '' ),
			'project_type' => $lead['project_type'],
			'finish'       => $lead['finish'],
			'zip'          => $lead['zip'],
			'name'         => $lead['name'],
			'email'        => $lead['email'],
			'low'          => (int) ( $estimate['low'] ?? 0 ),
			'high'         => (int) ( $estimate['high'] ?? 0 ),
			'currency'     => (string) ( $estimate['currency'] ?? $this->book->currency() ),
			'items'        => $estimate['items'] ?? array(),
			'management'   => $estimate['management'] ?? array(),
			'questions'    => $estimate['questions'] ?? array(),
			'assumptions'  => $estimate['assumptions'] ?? array(),
			'not_included' => $estimate['not_included'] ?? array(),
			'tiers'        => $estimate['tiers'] ?? array(),
			'valid_days'   => self::VALID_DAYS,
			'email_sent'   => $email_sent,
			'disclosure'   => self::disclosure(),
		);

		if ( $echo_answers ) {
			$body['answers'] = (object) Lead_Repository::decode( $lead['answers'] );
		}

		return $body;
	}

	/**
	 * The line that tells the visitor how the estimate was made.
	 */
	public static function disclosure(): string {
		return __( 'Drafted by our estimating assistant (Claude, by Anthropic) from your description. Every price comes from our price book, not from the AI, and a person checks it before your visit.', 'af-estimates' );
	}

	/**
	 * Exclusions with prices filled in from the price book when the model named a price book item.
	 *
	 * @param list<array{label: string, price_key: string}> $exclusions Checked exclusions.
	 * @return list<Exclusion>
	 */
	private function exclusions( array $exclusions ): array {
		return array_map(
			function ( array $exclusion ): array {
				$item = '' !== $exclusion['price_key'] ? $this->book->item( $exclusion['price_key'] ) : null;

				return array(
					'label' => $exclusion['label'],
					'low'   => $item['low'] ?? null,
					'high'  => $item['high'] ?? null,
				);
			},
			$exclusions
		);
	}
}
