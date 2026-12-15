<?php
/**
 * Checks price book items.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * Validates one price book item, from the edit form, a CSV row or the stored option, with messages a person can act on.
 *
 * @phpstan-import-type Item from Price_Book
 */
final class Price_Book_Validator {

	/**
	 * Keys are lower-case words joined by dots, for example "demolition.kitchen" or "cab.semi".
	 */
	public const KEY_PATTERN = '/^[a-z][a-z0-9_]*(?:\.[a-z0-9_]+){0,3}$/';

	public const MAX_KEY_LENGTH   = 40;
	public const MAX_LABEL_LENGTH = 80;
	public const MAX_PRICE        = 1000000;
	public const MAX_QUANTITY     = 100000;

	/**
	 * Project type slugs an item can be used for.
	 *
	 * @var list<string>
	 */
	private array $project_types;

	/**
	 * Creates a validator.
	 *
	 * @param list<string> $project_types Project type slugs an item can be used for.
	 */
	public function __construct( array $project_types ) {
		$this->project_types = $project_types;
	}

	/**
	 * Checks one item.
	 *
	 * @param array<mixed> $raw        Submitted item: key, label, unit, low, high, used_for (list or "a|b"), max_quantity.
	 * @param list<string> $taken_keys Keys already used by other items.
	 * @return array{item: Item|null, errors: array<string, string>}
	 */
	public function validate_item( array $raw, array $taken_keys = array() ): array {
		$errors = array();

		$key = is_string( $raw['key'] ?? null ) ? trim( $raw['key'] ) : '';
		if ( '' === $key || strlen( $key ) > self::MAX_KEY_LENGTH || 1 !== preg_match( self::KEY_PATTERN, $key ) ) {
			$errors['key'] = __( 'Use a key of lower-case letters, digits and dots, such as tile.floor.', 'af-estimates' );
		} elseif ( in_array( $key, $taken_keys, true ) ) {
			$errors['key'] = __( 'Another item already uses this key.', 'af-estimates' );
		}

		$label = is_string( $raw['label'] ?? null ) ? trim( sanitize_text_field( $raw['label'] ) ) : '';
		if ( '' === $label || mb_strlen( $label ) > self::MAX_LABEL_LENGTH ) {
			/* translators: %d: maximum number of characters. */
			$errors['label'] = sprintf( __( 'Give the item a name of up to %d characters.', 'af-estimates' ), self::MAX_LABEL_LENGTH );
		}

		$unit = is_string( $raw['unit'] ?? null ) ? trim( $raw['unit'] ) : '';
		if ( ! in_array( $unit, Price_Book::UNITS, true ) ) {
			$errors['unit'] = __( 'Choose each, lin_ft or sq_ft as the unit.', 'af-estimates' );
		}

		$low = $this->whole_number( $raw['low'] ?? null, self::MAX_PRICE );
		if ( null === $low ) {
			$errors['low'] = __( 'Low price must be a whole number of dollars, at least 1.', 'af-estimates' );
		}

		$high = $this->whole_number( $raw['high'] ?? null, self::MAX_PRICE );
		if ( null === $high ) {
			$errors['high'] = __( 'High price must be a whole number of dollars, at least 1.', 'af-estimates' );
		} elseif ( null !== $low && $high < $low ) {
			$errors['low'] = __( 'Low price can’t be more than the high price.', 'af-estimates' );
		}

		$used_for = $this->used_for( $raw['used_for'] ?? null );
		if ( null === $used_for ) {
			$errors['used_for'] = __( 'Pick at least one project type this item is used for.', 'af-estimates' );
		}

		$max_quantity = $this->whole_number( $raw['max_quantity'] ?? null, self::MAX_QUANTITY );
		if ( null === $max_quantity ) {
			$errors['max_quantity'] = __( 'Most per estimate must be a whole number, at least 1.', 'af-estimates' );
		}

		if ( array() !== $errors || null === $low || null === $high || null === $used_for || null === $max_quantity ) {
			return array(
				'item'   => null,
				'errors' => $errors,
			);
		}

		return array(
			'item'   => array(
				'key'          => $key,
				'label'        => $label,
				'unit'         => $unit,
				'low'          => $low,
				'high'         => $high,
				'used_for'     => $used_for,
				'max_quantity' => $max_quantity,
			),
			'errors' => array(),
		);
	}

	/**
	 * A positive whole number up to a maximum, from an int or a string of digits.
	 *
	 * @param mixed $value Submitted value.
	 * @param int   $max   Largest allowed value.
	 */
	private function whole_number( mixed $value, int $max ): ?int {
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}

		if ( ! is_int( $value ) && ! ( is_string( $value ) && 1 === preg_match( '/^\d+$/', $value ) ) ) {
			return null;
		}

		$number = (int) $value;

		return $number >= 1 && $number <= $max ? $number : null;
	}

	/**
	 * Project types from a list or from "kitchen|bathroom" text. Null when empty or when a type is unknown.
	 *
	 * @param mixed $value Submitted value.
	 * @return list<string>|null
	 */
	private function used_for( mixed $value ): ?array {
		if ( is_string( $value ) ) {
			$parts = preg_split( '/[|,\s]+/', $value, -1, PREG_SPLIT_NO_EMPTY );
			$value = false === $parts ? array() : $parts;
		}

		if ( ! is_array( $value ) || array() === $value ) {
			return null;
		}

		$types = array();

		foreach ( $value as $type ) {
			if ( ! is_string( $type ) || ! in_array( $type, $this->project_types, true ) ) {
				return null;
			}

			$types[ $type ] = $type;
		}

		// Keep the project types in the price book's own order, whatever order they were ticked in.
		return array_values( array_intersect( $this->project_types, $types ) );
	}
}
