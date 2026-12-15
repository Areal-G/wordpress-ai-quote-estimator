<?php
/**
 * Checking the model's answer.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

use AlderFinch\Estimates\Ai\Output_Validator;
use AlderFinch\Estimates\Pricing\Price_Book;

/**
 * Nothing the model writes reaches the visitor unchecked.
 */
final class OutputValidatorTest extends Test_Case {

	/**
	 * Validates a changed kitchen answer.
	 *
	 * @param array<string, mixed> $changes Top-level changes.
	 * @return array<string, mixed>|null
	 */
	private function validate( array $changes ): ?array {
		return ( new Output_Validator( Price_Book::bundled() ) )->validate( array_merge( self::fixture_output( 'kitchen-galley' ), $changes ) );
	}

	/**
	 * A line for the answer.
	 *
	 * @param string $key      Key.
	 * @param mixed  $quantity Quantity.
	 * @return array<string, mixed>
	 */
	private static function line( string $key, mixed $quantity ): array {
		return array(
			'key'      => $key,
			'quantity' => $quantity,
			'note'     => '',
		);
	}

	public function test_the_kitchen_fixture_passes_unchanged(): void {
		$output = $this->validate( array() );

		$this->assertNotNull( $output );
		$this->assertSame( 'estimate', $output['status'] );
		$this->assertCount( 11, $output['items'] );
		$this->assertCount( 3, $output['questions'] );
		$this->assertCount( 3, $output['assumptions'] );
		$this->assertSame( 'asbestos.test', $output['not_included'][1]['price_key'] );
	}

	public function test_unknown_keys_are_dropped(): void {
		$output = $this->validate( array( 'items' => array( self::line( 'roof.replace', 1 ), self::line( 'demolition.kitchen', 1 ) ) ) );

		$this->assertNotNull( $output );
		$this->assertSame( array( 'demolition.kitchen' ), array_column( $output['items'], 'key' ) );
	}

	public function test_zero_negative_fractional_and_over_max_quantities_are_dropped(): void {
		$max    = Price_Book::bundled()->item( 'floor.lvp' )['max_quantity'] ?? 0;
		$output = $this->validate(
			array(
				'items' => array(
					self::line( 'demolition.kitchen', 0 ),
					self::line( 'cab.semi', -2 ),
					self::line( 'ctr.quartz', 1.5 ),
					self::line( 'tile.wall', '30' ),
					self::line( 'floor.lvp', $max + 1 ),
					self::line( 'permit.std', 1.0 ),
				),
			)
		);

		$this->assertNotNull( $output );
		$this->assertSame( array( 'permit.std' ), array_column( $output['items'], 'key' ) );
		$this->assertSame( 1, $output['items'][0]['quantity'] );
	}

	public function test_the_largest_allowed_quantity_is_kept(): void {
		$max    = Price_Book::bundled()->item( 'floor.lvp' )['max_quantity'] ?? 0;
		$output = $this->validate( array( 'items' => array( self::line( 'floor.lvp', $max ) ) ) );

		$this->assertNotNull( $output );
		$this->assertSame( $max, $output['items'][0]['quantity'] );
	}

	public function test_repeated_keys_keep_the_first(): void {
		$output = $this->validate( array( 'items' => array( self::line( 'cab.semi', 10 ), self::line( 'cab.semi', 20 ) ) ) );

		$this->assertNotNull( $output );
		$this->assertCount( 1, $output['items'] );
		$this->assertSame( 10, $output['items'][0]['quantity'] );
	}

	/**
	 * Ways of writing money.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function money_provider(): array {
		return array(
			'dollar sign' => array( 'About $350 for the test' ),
			'dollars'     => array( 'Roughly 350 dollars' ),
			'usd'         => array( 'USD 900 extra' ),
			'k bucks'     => array( 'Maybe 2k bucks' ),
			'grand'       => array( 'Around 5 grand' ),
			'euro sign'   => array( 'Costs €90' ),
		);
	}

	/**
	 * Money in free text is dropped.
	 *
	 * @dataProvider money_provider
	 *
	 * @param string $text Text that mentions money.
	 */
	public function test_free_text_with_money_is_dropped( string $text ): void {
		$this->assertTrue( Output_Validator::mentions_money( $text ) );

		$output = $this->validate(
			array(
				'summary'      => $text,
				'assumptions'  => array( $text, 'The layout stays' ),
				'not_included' => array(
					array(
						'label'     => $text,
						'price_key' => '',
					),
				),
				'items'        => array(
					array(
						'key'      => 'demolition.kitchen',
						'quantity' => 1,
						'note'     => $text,
					),
				),
				'questions'    => array(
					array(
						'question' => 'Which wall?',
						'options'  => array( $text, 'Inside' ),
						'why'      => '',
					),
					array(
						'question' => 'Ceiling height?',
						'options'  => array( 'Yes', 'No' ),
						'why'      => $text,
					),
				),
			)
		);

		$this->assertNotNull( $output );
		$this->assertSame( '', $output['summary'] );
		$this->assertSame( array( 'The layout stays' ), $output['assumptions'] );
		$this->assertSame( array(), $output['not_included'] );
		$this->assertSame( '', $output['items'][0]['note'] );
		$this->assertCount( 1, $output['questions'] );
		$this->assertSame( 'Ceiling height?', $output['questions'][0]['question'] );
		$this->assertSame( '', $output['questions'][0]['why'] );
	}

	public function test_plain_numbers_are_not_money(): void {
		$this->assertFalse( Output_Validator::mentions_money( 'A 12 by 10 ft floor, 120 sq ft, built in 1962' ) );
	}

	/**
	 * Contact details a description could smuggle into the visitor's email.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function contact_provider(): array {
		return array(
			'link'          => array( 'See https://spam.example/offer for details' ),
			'www'           => array( 'Details at www.spam.example' ),
			'bare domain'   => array( 'Order from cheap-pills.com today' ),
			'email address' => array( 'Write to deals@spam.example' ),
			'phone number'  => array( 'Call (555) 010-4477 now' ),
			'phone, intl'   => array( 'Ring +44 20 7946 0958' ),
		);
	}

	/**
	 * Free text with a link, address or phone number is dropped, like money.
	 *
	 * @dataProvider contact_provider
	 *
	 * @param string $text Text with contact details.
	 */
	public function test_free_text_with_contact_details_is_dropped( string $text ): void {
		$this->assertTrue( Output_Validator::mentions_contact( $text ) );

		$output = $this->validate(
			array(
				'summary'     => $text,
				'assumptions' => array( $text, 'The layout stays' ),
			)
		);

		$this->assertNotNull( $output );
		$this->assertSame( '', $output['summary'] );
		$this->assertSame( array( 'The layout stays' ), $output['assumptions'] );
	}

	public function test_measurements_and_years_are_not_contact_details(): void {
		foreach ( array( 'A 12 by 10 ft floor, 120 sq ft, built in 1962', 'Built 1960-1990, walls 8 ft', 'Cabinets 30, 36 and 42 in. wide', 'Semi-custom cabinets, installed' ) as $text ) {
			$this->assertFalse( Output_Validator::mentions_contact( $text ), $text );
		}
	}

	public function test_at_most_three_questions_are_kept(): void {
		$question = array(
			'question' => 'Question',
			'options'  => array( 'Yes', 'No' ),
			'why'      => '',
		);
		$output   = $this->validate(
			array(
				'questions' => array(
					array( 'question' => 'One' ) + $question,
					array( 'question' => 'Two' ) + $question,
					array( 'question' => 'Three' ) + $question,
					array( 'question' => 'Four' ) + $question,
				),
			)
		);

		$this->assertNotNull( $output );
		$this->assertSame( array( 'One', 'Two', 'Three' ), array_column( $output['questions'], 'question' ) );
	}

	public function test_long_text_is_cut_to_fit(): void {
		$output = $this->validate( array( 'summary' => str_repeat( 'kitchen ', 100 ) ) );

		$this->assertNotNull( $output );
		$this->assertSame( Output_Validator::MAX_SUMMARY, mb_strlen( $output['summary'] ) );
		$this->assertStringEndsWith( '…', $output['summary'] );
	}

	public function test_markup_is_removed_from_text(): void {
		$output = $this->validate( array( 'summary' => '<script>alert(1)</script><b>Galley</b> kitchen' ) );

		$this->assertNotNull( $output );
		$this->assertSame( 'Galley kitchen', $output['summary'] );
	}

	public function test_unknown_exclusion_price_key_is_cleared(): void {
		$output = $this->validate(
			array(
				'not_included' => array(
					array(
						'label'     => 'Roof',
						'price_key' => 'roof.replace',
					),
				),
			)
		);

		$this->assertNotNull( $output );
		$this->assertSame( '', $output['not_included'][0]['price_key'] );
	}

	/**
	 * Answers that cannot be used at all.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function broken_provider(): array {
		return array(
			'missing status'      => array( array( 'status' => null ) ),
			'unknown status'      => array( array( 'status' => 'maybe' ) ),
			'summary not text'    => array( array( 'summary' => 12 ) ),
			'items not a list'    => array( array( 'items' => array( 'a' => 1 ) ) ),
			'questions missing'   => array( array( 'questions' => null ) ),
			'assumptions as text' => array( array( 'assumptions' => 'none' ) ),
			'exclusions missing'  => array( array( 'not_included' => null ) ),
		);
	}

	/**
	 * A missing field or wrong type makes the answer unusable.
	 *
	 * @dataProvider broken_provider
	 *
	 * @param array<string, mixed> $changes Changes that break the answer.
	 */
	public function test_missing_fields_and_wrong_types_are_refused( array $changes ): void {
		$raw = array_merge( self::fixture_output( 'kitchen-galley' ), $changes );
		$raw = array_filter( $raw, static fn( $value ): bool => null !== $value );

		$this->assertNull( ( new Output_Validator( Price_Book::bundled() ) )->validate( $raw ) );
	}
}
