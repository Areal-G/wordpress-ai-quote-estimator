<?php
/**
 * Checks the model's answer before anything is priced or shown.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Ai;

use AlderFinch\Estimates\Pricing\Price_Book;

defined( 'ABSPATH' ) || exit;

/**
 * Treats the model's answer like any other outside input. The schema already constrains its shape; this class
 * enforces what the schema cannot (ranges, counts, lengths) and the rule that the model never states money:
 *
 * - items whose key is not in the price book are dropped, and so are quantities outside 1..max_quantity;
 * - free text that mentions an amount of money is dropped;
 * - at most 3 questions; strings are trimmed to a length that fits the page.
 *
 * A missing field or a wrong type makes the whole answer unusable.
 *
 * @phpstan-import-type Line from \AlderFinch\Estimates\Pricing\Calculator
 * @phpstan-type Question array{question: string, options: list<string>, why: string}
 * @phpstan-type Exclusion array{label: string, price_key: string}
 * @phpstan-type Output array{
 *     status: string,
 *     summary: string,
 *     items: list<Line>,
 *     questions: list<Question>,
 *     assumptions: list<string>,
 *     not_included: list<Exclusion>
 * }
 */
final class Output_Validator {

	public const STATUSES          = array( 'estimate', 'needs_detail', 'not_a_job' );
	public const MAX_QUESTIONS     = 3;
	public const MAX_OPTIONS       = 4;
	public const MAX_ITEMS         = 40;
	public const MAX_LIST          = 8;
	public const MAX_SUMMARY       = 160;
	public const MAX_NOTE          = 120;
	public const MAX_QUESTION      = 160;
	public const MAX_OPTION        = 60;
	public const MAX_LINE          = 160;
	public const MAX_EXCLUSION     = 80;
	private const REQUIRED_STRINGS = array( 'status', 'summary' );
	private const REQUIRED_LISTS   = array( 'items', 'questions', 'assumptions', 'not_included' );

	/**
	 * Matches an amount of money: "$350", "350 dollars", "USD 350", "2k bucks", "€90", "5 grand".
	 */
	private const MONEY_PATTERN = '/[$€£¥]\s*\d|\d[\d,.]*\s*k?\s*(?:usd|dollars?|bucks|grand|eur|euros?)\b|\b(?:usd|eur)\s*\d/iu';

	/**
	 * Where item keys and limits come from.
	 *
	 * @var Price_Book
	 */
	private Price_Book $book;

	/**
	 * Creates a validator for a price book.
	 *
	 * @param Price_Book $book Where item keys and limits come from.
	 */
	public function __construct( Price_Book $book ) {
		$this->book = $book;
	}

	/**
	 * Whether a piece of text mentions an amount of money.
	 *
	 * @param string $text Text to check.
	 */
	public static function mentions_money( string $text ): bool {
		return 1 === preg_match( self::MONEY_PATTERN, $text );
	}

	/**
	 * Whether text holds a link, a web or email address, or a phone number (ten digits or more in one run).
	 *
	 * @param string $text Text from the model.
	 */
	public static function mentions_contact( string $text ): bool {
		if ( 1 === preg_match( '~(://|www\.|[\w.+-]+@[\w-]+\.|\b[\w-]+\.(com|net|org|info|biz|io|co|ru|xyz|top|link|click|site|online|shop)\b)~i', $text ) ) {
			return true;
		}

		preg_match_all( '/\+?\d[\d\s().-]*\d/', $text, $runs );

		foreach ( $runs[0] as $run ) {
			if ( strlen( (string) preg_replace( '/\D/', '', $run ) ) >= 10 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks and cleans a decoded answer.
Returns null when the answer cannot be used at all.
	 *
	 * @param array<mixed> $raw Decoded answer.
	 * @return Output|null
	 */
	public function validate( array $raw ): ?array {
		foreach ( self::REQUIRED_STRINGS as $field ) {
			if ( ! isset( $raw[ $field ] ) || ! is_string( $raw[ $field ] ) ) {
				return null;
			}
		}

		foreach ( self::REQUIRED_LISTS as $field ) {
			if ( ! isset( $raw[ $field ] ) || ! is_array( $raw[ $field ] ) || ! array_is_list( $raw[ $field ] ) ) {
				return null;
			}
		}

		if ( ! in_array( $raw['status'], self::STATUSES, true ) ) {
			return null;
		}

		return array(
			'status'       => $raw['status'],
			'summary'      => $this->free_text( $raw['summary'], self::MAX_SUMMARY ) ?? '',
			'items'        => $this->items( $raw['items'] ),
			'questions'    => $this->questions( $raw['questions'] ),
			'assumptions'  => $this->lines( $raw['assumptions'] ),
			'not_included' => $this->exclusions( $raw['not_included'] ),
		);
	}

	/**
	 * Items with a known key and an allowed quantity; the first of any repeated key wins.
	 *
	 * @param list<mixed> $raw Items from the answer.
	 * @return list<Line>
	 */
	private function items( array $raw ): array {
		$items = array();

		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['key'] ) || ! is_string( $entry['key'] ) ) {
				continue;
			}

			$item     = $this->book->item( $entry['key'] );
			$quantity = $this->quantity( $entry['quantity'] ?? null );

			if ( null === $item || null === $quantity || $quantity > $item['max_quantity'] || isset( $items[ $item['key'] ] ) ) {
				continue;
			}

			$items[ $item['key'] ] = array(
				'key'      => $item['key'],
				'quantity' => $quantity,
				'note'     => $this->free_text( $entry['note'] ?? '', self::MAX_NOTE ) ?? '',
			);

			if ( count( $items ) >= self::MAX_ITEMS ) {
				break;
			}
		}

		return array_values( $items );
	}

	/**
	 * A quantity of at least 1, as an integer. Whole-number floats such as 22.0 are accepted.
	 *
	 * @param mixed $value Quantity from the answer.
	 */
	private function quantity( mixed $value ): ?int {
		if ( is_float( $value ) && floor( $value ) === $value && $value <= PHP_INT_MAX ) {
			$value = (int) $value;
		}

		return is_int( $value ) && $value > 0 ? $value : null;
	}

	/**
	 * Up to three questions. A question whose text or options mention money is dropped; a "why" that does is
	 * cleared.
	 *
	 * @param list<mixed> $raw Questions from the answer.
	 * @return list<Question>
	 */
	private function questions( array $raw ): array {
		$questions = array();

		foreach ( $raw as $entry ) {
			if ( count( $questions ) >= self::MAX_QUESTIONS ) {
				break;
			}

			if ( ! is_array( $entry ) || ! isset( $entry['options'] ) || ! is_array( $entry['options'] ) ) {
				continue;
			}

			$question = $this->free_text( $entry['question'] ?? null, self::MAX_QUESTION );
			$options  = array();

			foreach ( $entry['options'] as $option ) {
				$text = $this->free_text( $option, self::MAX_OPTION );

				if ( null === $text ) {
					continue 2;
				}

				if ( '' !== $text && ! in_array( $text, $options, true ) ) {
					$options[] = $text;
				}
			}

			if ( null === $question || '' === $question ) {
				continue;
			}

			$questions[] = array(
				'question' => $question,
				'options'  => array_slice( $options, 0, self::MAX_OPTIONS ),
				'why'      => $this->free_text( $entry['why'] ?? '', self::MAX_LINE ) ?? '',
			);
		}

		return $questions;
	}

	/**
	 * Non-empty lines of text without money, up to MAX_LIST.
	 *
	 * @param list<mixed> $raw Lines from the answer.
	 * @return list<string>
	 */
	private function lines( array $raw ): array {
		$lines = array();

		foreach ( $raw as $entry ) {
			$text = $this->free_text( $entry, self::MAX_LINE );

			if ( null !== $text && '' !== $text ) {
				$lines[] = $text;
			}
		}

		return array_slice( $lines, 0, self::MAX_LIST );
	}

	/**
	 * Exclusions without money in their label; an unknown price_key is cleared.
	 *
	 * @param list<mixed> $raw Exclusions from the answer.
	 * @return list<Exclusion>
	 */
	private function exclusions( array $raw ): array {
		$exclusions = array();

		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$label = $this->free_text( $entry['label'] ?? null, self::MAX_EXCLUSION );
			$key   = isset( $entry['price_key'] ) && is_string( $entry['price_key'] ) ? $entry['price_key'] : '';

			if ( null === $label || '' === $label ) {
				continue;
			}

			$exclusions[] = array(
				'label'     => $label,
				'price_key' => null !== $this->book->item( $key ) ? $key : '',
			);
		}

		return array_slice( $exclusions, 0, self::MAX_LIST );
	}

	/**
	 * Plain text, trimmed to a maximum length. Null when the value is not text or mentions money.
	 *
	 * @param mixed $value      Value from the answer.
	 * @param int   $max_length Longest allowed text, in characters.
	 */
	private function free_text( mixed $value, int $max_length ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $value ) ) );

		if ( self::mentions_money( $text ) ) {
			return null;
		}

		// The text is shown on the page and emailed to the address the visitor typed, so a link, address or phone number
		// copied from the description would let anyone send it from this site.
		if ( self::mentions_contact( $text ) ) {
			return null;
		}

		if ( mb_strlen( $text ) > $max_length ) {
			$text = rtrim( mb_substr( $text, 0, $max_length - 1 ) ) . '…';
		}

		return $text;
	}
}
