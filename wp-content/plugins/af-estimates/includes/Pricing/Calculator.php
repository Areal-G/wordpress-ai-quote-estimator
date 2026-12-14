<?php
/**
 * Prices an estimate from the price book.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * Does every sum in an estimate. The assistant only chooses items and quantities; each price here comes from the
 * price book, so a price cannot be invented.
 *
 * Each line is unit price × quantity. Project management is the price book's percentage of the subtotal,
 * rounded to whole dollars, and each total (subtotal plus management) is rounded to the nearest round_to.
 *
 * @phpstan-type Line array{key: string, quantity: int, note: string}
 * @phpstan-type PricedItem array{
 *     key: string,
 *     label: string,
 *     unit: string,
 *     quantity: int,
 *     unit_low: int,
 *     unit_high: int,
 *     low: int,
 *     high: int,
 *     note: string
 * }
 * @phpstan-type Priced array{
 *     items: list<PricedItem>,
 *     subtotal_low: int,
 *     subtotal_high: int,
 *     management: array{percent: int, low: int, high: int},
 *     round_to: int,
 *     low: int,
 *     high: int
 * }
 */
final class Calculator {

	/**
	 * Where every price comes from.
	 *
	 * @var Price_Book
	 */
	private Price_Book $book;

	/**
	 * Creates a calculator for a price book.
	 *
	 * @param Price_Book $book Where every price comes from.
	 */
	public function __construct( Price_Book $book ) {
		$this->book = $book;
	}

	/**
	 * Prices the lines. Lines whose key is not in the price book, or whose quantity is not between 1 and the
	 * item's maximum, are left out: the caller validates first, and this keeps the sums safe regardless.
	 *
	 * @param list<Line> $lines Chosen items and quantities.
	 * @return Priced
	 */
	public function price( array $lines ): array {
		$items         = array();
		$subtotal_low  = 0;
		$subtotal_high = 0;

		foreach ( $lines as $line ) {
			$item = $this->book->item( $line['key'] );

			if ( null === $item || $line['quantity'] < 1 || $line['quantity'] > $item['max_quantity'] ) {
				continue;
			}

			$low  = $item['low'] * $line['quantity'];
			$high = $item['high'] * $line['quantity'];

			$items[] = array(
				'key'       => $item['key'],
				'label'     => $item['label'],
				'unit'      => $item['unit'],
				'quantity'  => $line['quantity'],
				'unit_low'  => $item['low'],
				'unit_high' => $item['high'],
				'low'       => $low,
				'high'      => $high,
				'note'      => $line['note'],
			);

			$subtotal_low  += $low;
			$subtotal_high += $high;
		}

		$percent         = $this->book->management_percent();
		$management_low  = $this->percent_of( $subtotal_low, $percent );
		$management_high = $this->percent_of( $subtotal_high, $percent );

		return array(
			'items'         => $items,
			'subtotal_low'  => $subtotal_low,
			'subtotal_high' => $subtotal_high,
			'management'    => array(
				'percent' => $percent,
				'low'     => $management_low,
				'high'    => $management_high,
			),
			'round_to'      => $this->book->round_to(),
			'low'           => $this->round_total( $subtotal_low + $management_low ),
			'high'          => $this->round_total( $subtotal_high + $management_high ),
		);
	}

	/**
	 * A percentage of an amount in whole dollars, halves rounded up.
	 *
	 * @param int $amount  Whole dollars.
	 * @param int $percent Percent.
	 */
	public function percent_of( int $amount, int $percent ): int {
		// Integer maths avoids float error: 27080 × 12 / 100 is exactly 3249.6, which rounds to 3250.
		return intdiv( $amount * $percent * 2 + 100, 200 );
	}

	/**
	 * Rounds a total to the nearest round_to dollars, halves rounded up.
	 *
	 * @param int $amount Whole dollars.
	 */
	public function round_total( int $amount ): int {
		$step = $this->book->round_to();

		return intdiv( $amount * 2 + $step, $step * 2 ) * $step;
	}
}
