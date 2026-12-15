<?php
/**
 * The owner's price book.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * The only source of prices. Seeded from data/price-book.json on activation, then edited on Estimates → Price book.
 *
 * @phpstan-type Item array{
 *     key: string,
 *     label: string,
 *     unit: string,
 *     low: int,
 *     high: int,
 *     used_for: list<string>,
 *     max_quantity: int
 * }
 * @phpstan-type Tier array{label: string, low: int, high: int}
 * @phpstan-type ProjectType array{label: string, tiers: list<Tier>}
 */
final class Price_Book {

	public const OPTION            = 'af_estimates_price_book';
	public const LAST_VALID_OPTION = 'af_estimates_price_book_last_valid';
	public const UNITS             = array( 'each', 'lin_ft', 'sq_ft' );
	public const ROUNDING          = array( 1, 10, 50, 100, 500, 1000 );

	/**
	 * The stored shape's version. Version 1 kept tiers as [label, low, high] lists; they are still read.
	 */
	public const FORMAT = 2;

	/**
	 * The only currency the plugin prices in.
	 */
	public const CURRENCY = 'USD';

	/**
	 * Items keyed by their key.
	 *
	 * @var array<string, Item>
	 */
	private array $items;

	/**
	 * Project types keyed by slug.
	 *
	 * @var array<string, ProjectType>
	 */
	private array $project_types;

	/**
	 * Percent added for project management.
	 *
	 * @var int
	 */
	private int $management_percent;

	/**
	 * Totals are rounded to this many dollars.
	 *
	 * @var int
	 */
	private int $round_to;

	/**
	 * The book load() returned in this request, until the option changes.
	 *
	 * @var Price_Book|null
	 */
	private static ?Price_Book $loaded = null;

	/**
	 * Whether the saved book could not be read in this request, so load() used a fallback.
	 *
	 * @var bool
	 */
	private static bool $damaged = false;

	/**
	 * Creates a price book.
	 *
	 * @param list<Item>                 $items              Items.
	 * @param array<string, ProjectType> $project_types      Project types keyed by slug.
	 * @param int                        $management_percent Percent added for project management.
	 * @param int                        $round_to           Totals are rounded to this many dollars.
	 */
	public function __construct( array $items, array $project_types, int $management_percent, int $round_to ) {
		$this->items = array();

		foreach ( $items as $item ) {
			$this->items[ $item['key'] ] = $item;
		}

		$this->project_types      = $project_types;
		$this->management_percent = $management_percent;
		$this->round_to           = $round_to;
	}

	/**
	 * The price book saved by the owner. Read once per request; the copy is dropped whenever the option changes.
	 *
	 * A saved book that no longer passes the checks (edited in the database, or cut short by a failed write) is never
	 * replaced silently: estimates use the last book that did pass, or the bundled one if there is none, and
	 * is_damaged() tells the admin screens to say so.
	 */
	public static function load(): self {
		if ( null !== self::$loaded ) {
			return self::$loaded;
		}

		$stored        = get_option( self::OPTION );
		$book          = is_array( $stored ) ? self::from_array( $stored ) : null;
		self::$damaged = null === $book && false !== $stored;

		if ( null === $book ) {
			$last = get_option( self::LAST_VALID_OPTION );
			$book = ( is_array( $last ) ? self::from_array( $last ) : null ) ?? self::bundled();
		}

		self::$loaded = $book;

		return $book;
	}

	/**
	 * Whether the saved price book could not be read, so estimates use a fallback.
	 */
	public static function is_damaged(): bool {
		self::load();

		return self::$damaged;
	}

	/**
	 * Hooked to changes of the price book option: forgets the loaded copy and keeps a copy of each valid book, the
	 * fallback for a later damaged one.
	 *
	 * @param mixed $old_value Previous value, or the option name when the option was added.
	 * @param mixed $value     New value.
	 */
	public static function saved( mixed $old_value = null, mixed $value = null ): void {
		self::flush();

		if ( is_array( $value ) && null !== self::from_array( $value ) ) {
			update_option( self::LAST_VALID_OPTION, $value, false );
		}
	}

	/**
	 * Forgets the loaded copy, so the next load() reads the option again.
	 */
	public static function flush(): void {
		self::$loaded  = null;
		self::$damaged = false;
	}

	/**
	 * The price book shipped with the plugin in data/price-book.json.
	 *
	 * @throws \UnexpectedValueException When the file is missing or invalid, which only a broken install causes.
	 */
	public static function bundled(): self {
		$json = (string) file_get_contents( \AlderFinch\Estimates\PLUGIN_DIR . '/data/price-book.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in the plugin.
		$data = json_decode( $json, true );
		$book = is_array( $data ) ? self::from_array( $data ) : null;

		if ( null === $book ) {
			throw new \UnexpectedValueException( 'data/price-book.json is missing or not a valid price book.' );
		}

		return $book;
	}

	/**
	 * Builds a price book from its stored shape (the same shape as data/price-book.json). Returns null when the
	 * data is not a usable price book.
	 *
	 * @param array<mixed> $data Stored price book.
	 */
	public static function from_array( array $data ): ?self {
		if ( ! isset( $data['items'], $data['project_types'] ) || ! is_array( $data['items'] ) || ! is_array( $data['project_types'] ) ) {
			return null;
		}

		// Prices are whole US dollars; a book in another currency would be shown with the wrong sign.
		if ( self::CURRENCY !== ( $data['currency'] ?? self::CURRENCY ) ) {
			return null;
		}

		$project_types = array();

		foreach ( $data['project_types'] as $slug => $type ) {
			if ( ! is_string( $slug ) || ! is_array( $type ) || ! isset( $type['label'] ) || ! is_string( $type['label'] ) ) {
				return null;
			}

			$tiers = array();

			foreach ( is_array( $type['tiers'] ?? null ) ? $type['tiers'] : array() as $raw_tier ) {
				$tier = self::tier_from( $raw_tier );

				if ( null === $tier ) {
					return null;
				}

				$tiers[] = $tier;
			}

			$project_types[ $slug ] = array(
				'label' => $type['label'],
				'tiers' => $tiers,
			);
		}

		$validator = new Price_Book_Validator( array_keys( $project_types ) );
		$items     = array();

		foreach ( $data['items'] as $raw ) {
			$result = $validator->validate_item( is_array( $raw ) ? $raw : array() );

			if ( null === $result['item'] ) {
				return null;
			}

			$items[] = $result['item'];
		}

		$percent  = filter_var( $data['management_percent'] ?? 12, FILTER_VALIDATE_INT );
		$round_to = filter_var( $data['round_to'] ?? 100, FILTER_VALIDATE_INT );

		if ( false === $percent || $percent < 0 || $percent > 50 || ! in_array( $round_to, self::ROUNDING, true ) ) {
			return null;
		}

		return new self( $items, $project_types, $percent, $round_to );
	}

	/**
	 * A tier from the stored shape: a {label, low, high} object, or a [label, low, high] list from version 1. Null when
	 * the label is empty or the prices are not whole dollars with low at most high.
	 *
	 * @param mixed $raw Stored tier.
	 * @return Tier|null
	 */
	private static function tier_from( mixed $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}

		if ( array_is_list( $raw ) && 3 === count( $raw ) ) {
			$raw = array_combine( array( 'label', 'low', 'high' ), $raw );
		}

		$label = $raw['label'] ?? null;
		$low   = filter_var( $raw['low'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
		$high  = filter_var( $raw['high'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );

		if ( ! is_string( $label ) || '' === trim( $label ) || false === $low || false === $high || $low > $high ) {
			return null;
		}

		return array(
			'label' => trim( $label ),
			'low'   => $low,
			'high'  => $high,
		);
	}

	/**
	 * The stored shape, the same as data/price-book.json.
	 *
	 * @return array{format: int, currency: string, management_percent: int, round_to: int, project_types: array<string, ProjectType>, items: list<Item>}
	 */
	public function to_array(): array {
		return array(
			'format'             => self::FORMAT,
			'currency'           => $this->currency(),
			'management_percent' => $this->management_percent,
			'round_to'           => $this->round_to,
			'project_types'      => $this->project_types,
			'items'              => array_values( $this->items ),
		);
	}

	/**
	 * Saves this price book as the owner's.
	 */
	public function save(): void {
		update_option( self::OPTION, $this->to_array(), false );
	}

	/**
	 * Prices are whole US dollars.
	 */
	public function currency(): string {
		return self::CURRENCY;
	}

	/**
	 * Items keyed by their key, in the owner's order.
	 *
	 * @return array<string, Item>
	 */
	public function items(): array {
		return $this->items;
	}

	/**
	 * One item, or null when the key is not in the price book.
	 *
	 * @param string $key Item key.
	 * @return Item|null
	 */
	public function item( string $key ): ?array {
		return $this->items[ $key ] ?? null;
	}

	/**
	 * Every item key.
	 *
	 * @return list<string>
	 */
	public function keys(): array {
		return array_keys( $this->items );
	}

	/**
	 * Percent added for project management.
	 */
	public function management_percent(): int {
		return $this->management_percent;
	}

	/**
	 * Totals are rounded to this many dollars.
	 */
	public function round_to(): int {
		return $this->round_to;
	}

	/**
	 * Project type names keyed by slug.
	 *
	 * @return array<string, string>
	 */
	public function project_types(): array {
		return array_map( static fn( array $type ): string => $type['label'], $this->project_types );
	}

	/**
	 * The name of a project type.
	 *
	 * @param string $slug Project type slug.
	 */
	public function project_type_label( string $slug ): string {
		return $this->project_types[ $slug ]['label'] ?? $slug;
	}

	/**
	 * Typical price ranges for a project type, for the range bar on the result.
	 *
	 * @param string $slug Project type slug.
	 * @return list<Tier>
	 */
	public function tiers( string $slug ): array {
		return $this->project_types[ $slug ]['tiers'] ?? array();
	}

	/**
	 * A copy with other items.
	 *
	 * @param list<Item> $items Items.
	 */
	public function with_items( array $items ): self {
		return new self( $items, $this->project_types, $this->management_percent, $this->round_to );
	}

	/**
	 * A copy with other management percent and rounding.
	 *
	 * @param int $management_percent Percent added for project management.
	 * @param int $round_to           Totals are rounded to this many dollars.
	 */
	public function with_totals( int $management_percent, int $round_to ): self {
		return new self( array_values( $this->items ), $this->project_types, $management_percent, $round_to );
	}
}
