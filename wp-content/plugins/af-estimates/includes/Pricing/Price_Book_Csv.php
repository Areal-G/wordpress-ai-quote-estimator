<?php
/**
 * CSV import and export of price book items.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Pricing;

use AlderFinch\Estimates\Csv;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the item list as CSV, so the owner can edit prices in a spreadsheet. An import is all or
 * nothing: every row is checked, and one bad row keeps the current price book.
 *
 * @phpstan-import-type Item from Price_Book
 */
final class Price_Book_Csv {

	public const COLUMNS  = array( 'key', 'label', 'unit', 'low', 'high', 'used_for', 'max_quantity' );
	public const MAX_ROWS = 500;

	/**
	 * The items as CSV text with a header row. used_for lists project types separated by "|".
	 *
	 * @param Price_Book $book Price book to export.
	 */
	public function export( Price_Book $book ): string {
		$lines = array( Csv::line( self::COLUMNS ) );

		foreach ( $book->items() as $item ) {
			$lines[] = Csv::line(
				array(
					$item['key'],
					$item['label'],
					$item['unit'],
					(string) $item['low'],
					(string) $item['high'],
					implode( '|', $item['used_for'] ),
					(string) $item['max_quantity'],
				)
			);
		}

		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Parses CSV text. Returns the items, or the problems with their row numbers (the header is row 1).
	 *
	 * @param string       $csv           CSV text.
	 * @param list<string> $project_types Project type slugs.
	 * @return array{items: list<Item>, errors: list<string>}
	 */
	public function parse( string $csv, array $project_types ): array {
		$rows = $this->read_rows( $csv );

		$header = $rows[1] ?? null;
		if ( null === $header || array_map( static fn( string $cell ): string => strtolower( trim( $cell ) ), $header ) !== self::COLUMNS ) {
			return array(
				'items'  => array(),
				/* translators: %s: the expected column names. */
				'errors' => array( sprintf( __( 'Row 1: the first row must be the column names %s.', 'af-estimates' ), implode( ',', self::COLUMNS ) ) ),
			);
		}

		unset( $rows[1] );

		if ( count( $rows ) > self::MAX_ROWS ) {
			return array(
				'items'  => array(),
				/* translators: %d: maximum number of items. */
				'errors' => array( sprintf( __( 'A price book can hold up to %d items.', 'af-estimates' ), self::MAX_ROWS ) ),
			);
		}

		$validator = new Price_Book_Validator( $project_types );
		$items     = array();
		$errors    = array();
		$keys      = array();

		foreach ( $rows as $row_number => $cells ) {
			if ( count( $cells ) !== count( self::COLUMNS ) ) {
				/* translators: 1: row number, 2: number of columns expected. */
				$errors[] = sprintf( __( 'Row %1$d: expected %2$d columns.', 'af-estimates' ), $row_number, count( self::COLUMNS ) );
				continue;
			}

			$raw          = array_combine( self::COLUMNS, $cells );
			$raw['label'] = Csv::unsafe( $raw['label'] );
			$result       = $validator->validate_item( $raw, $keys );

			if ( null === $result['item'] ) {
				foreach ( $result['errors'] as $message ) {
					/* translators: 1: row number, 2: what is wrong. */
					$errors[] = sprintf( __( 'Row %1$d: %2$s', 'af-estimates' ), $row_number, $message );
				}
				continue;
			}

			$keys[]  = $result['item']['key'];
			$items[] = $result['item'];
		}

		if ( array() === $errors && array() === $items ) {
			$errors[] = __( 'The file has no items. Add one row per item under the column names.', 'af-estimates' );
		}

		return array(
			'items'  => array() === $errors ? $items : array(),
			'errors' => $errors,
		);
	}

	/**
	 * Reads CSV records keyed by their row number in the file, skipping blank lines. Quoted cells may hold commas,
	 * quotes and line breaks.
	 *
	 * @param string $csv CSV text.
	 * @return array<int, list<string>>
	 */
	private function read_rows( string $csv ): array {
		$csv    = preg_replace( '/^\xEF\xBB\xBF/', '', $csv ) ?? $csv;
		$stream = fopen( 'php://memory', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream for fgetcsv.

		if ( false === $stream ) {
			return array();
		}

		fwrite( $stream, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- In-memory stream.
		rewind( $stream );

		$rows       = array();
		$row_number = 0;

		while ( true ) {
			$cells = fgetcsv( $stream, null, ',', '"', '' );

			if ( false === $cells ) {
				break;
			}

			++$row_number;

			if ( array( null ) === $cells ) {
				continue;
			}

			$rows[ $row_number ] = array_map( static fn( ?string $cell ): string => (string) $cell, $cells );
		}

		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.

		return $rows;
	}
}
