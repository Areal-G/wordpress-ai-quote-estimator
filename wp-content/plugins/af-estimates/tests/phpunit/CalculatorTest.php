<?php
/**
 * Sums from the price book.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Ai\Output_Validator;
use AlderFinch\Estimates\Estimate_Presenter;
use AlderFinch\Estimates\Pricing\Calculator;
use AlderFinch\Estimates\Pricing\Price_Book;

/**
 * The kitchen fixture must price to exactly $30,300 – $42,700, and every price must come from the price book.
 */
final class CalculatorTest extends Test_Case {

	/**
	 * The kitchen fixture's items and quantities.
	 *
	 * @return list<array{key: string, quantity: int, note: string}>
	 */
	private function kitchen_lines(): array {
		$output = ( new Output_Validator( Price_Book::bundled() ) )->validate( self::fixture_output( 'kitchen-galley' ) );
		$this->assertNotNull( $output );

		return $output['items'];
	}

	public function test_kitchen_fixture_prices_exactly(): void {
		$priced = ( new Calculator( Price_Book::bundled() ) )->price( $this->kitchen_lines() );

		$this->assertCount( 11, $priced['items'] );
		$this->assertSame( 27080, $priced['subtotal_low'] );
		$this->assertSame( 38100, $priced['subtotal_high'] );
		$this->assertSame(
			array(
				'percent' => 12,
				'low'     => 3250,
				'high'    => 4572,
			),
			$priced['management']
		);
		$this->assertSame( 30300, $priced['low'] );
		$this->assertSame( 42700, $priced['high'] );
		$this->assertSame( 100, $priced['round_to'] );
	}

	public function test_every_line_price_comes_from_the_price_book(): void {
		$book   = Price_Book::bundled();
		$priced = ( new Calculator( $book ) )->price( $this->kitchen_lines() );

		foreach ( $priced['items'] as $line ) {
			$item = $book->item( $line['key'] );
			$this->assertNotNull( $item );
			$this->assertSame( $item['low'], $line['unit_low'] );
			$this->assertSame( $item['high'], $line['unit_high'] );
			$this->assertSame( $item['low'] * $line['quantity'], $line['low'] );
			$this->assertSame( $item['high'] * $line['quantity'], $line['high'] );
			$this->assertSame( $item['label'], $line['label'] );
		}
	}

	public function test_management_percent_rounds_halves_up_in_whole_dollars(): void {
		$calculator = new Calculator( Price_Book::bundled() );

		$this->assertSame( 3250, $calculator->percent_of( 27080, 12 ) );
		$this->assertSame( 4572, $calculator->percent_of( 38100, 12 ) );
		$this->assertSame( 1, $calculator->percent_of( 5, 10 ) );
		$this->assertSame( 0, $calculator->percent_of( 4, 10 ) );
		$this->assertSame( 0, $calculator->percent_of( 1000, 0 ) );
	}

	public function test_totals_round_to_the_nearest_step(): void {
		$book = Price_Book::bundled();

		$this->assertSame( 30300, ( new Calculator( $book ) )->round_total( 30330 ) );
		$this->assertSame( 30400, ( new Calculator( $book ) )->round_total( 30350 ) );
		$this->assertSame( 30000, ( new Calculator( $book->with_totals( 12, 1000 ) ) )->round_total( 30499 ) );
		$this->assertSame( 31000, ( new Calculator( $book->with_totals( 12, 1000 ) ) )->round_total( 30500 ) );
		$this->assertSame( 30333, ( new Calculator( $book->with_totals( 12, 1 ) ) )->round_total( 30333 ) );
	}

	public function test_other_management_percent_and_rounding(): void {
		$priced = ( new Calculator( Price_Book::bundled()->with_totals( 0, 1 ) ) )->price( $this->kitchen_lines() );

		$this->assertSame( 0, $priced['management']['low'] );
		$this->assertSame( 27080, $priced['low'] );
		$this->assertSame( 38100, $priced['high'] );
	}

	public function test_unknown_keys_and_quantities_out_of_range_are_left_out(): void {
		$priced = ( new Calculator( Price_Book::bundled() ) )->price(
			array(
				array(
					'key'      => 'roof.replace',
					'quantity' => 1,
					'note'     => '',
				),
				array(
					'key'      => 'demolition.kitchen',
					'quantity' => 0,
					'note'     => '',
				),
				array(
					'key'      => 'demolition.kitchen',
					'quantity' => 1000,
					'note'     => '',
				),
			)
		);

		$this->assertSame( array(), $priced['items'] );
		$this->assertSame( 0, $priced['low'] );
	}

	public function test_the_stored_estimate_prices_exclusions_from_the_price_book(): void {
		$output = ( new Output_Validator( Price_Book::bundled() ) )->validate( self::fixture_output( 'kitchen-galley' ) );
		$this->assertNotNull( $output );

		$estimate = ( new Estimate_Presenter( Price_Book::bundled() ) )->build( $output, 'kitchen' );
		$asbestos = Price_Book::bundled()->item( 'asbestos.test' );
		$this->assertNotNull( $asbestos );

		$priced = array_values( array_filter( $estimate['not_included'], static fn( array $row ): bool => null !== $row['low'] ) );
		$this->assertNotEmpty( $priced );
		$this->assertSame( $asbestos['low'], $priced[0]['low'] );
		$this->assertSame( $asbestos['high'], $priced[0]['high'] );
		$this->assertSame( 30300, $estimate['low'] );
		$this->assertSame( 42700, $estimate['high'] );
		$this->assertNotEmpty( $estimate['tiers'] );
	}
}
