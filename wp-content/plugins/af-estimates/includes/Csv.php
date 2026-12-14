<?php
/**
 * CSV helpers.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

/**
 * Writes CSV lines that spreadsheets open safely.
 */
final class Csv {

	/**
	 * One CSV line with RFC 4180 quoting. Cells are made spreadsheet-safe.
	 *
	 * @param list<string> $cells Cell values.
	 */
	public static function line( array $cells ): string {
		return implode(
			',',
			array_map(
				static function ( string $cell ): string {
					$cell = self::safe( $cell );

					return 1 === preg_match( '/[",\r\n]/', $cell ) ? '"' . str_replace( '"', '""', $cell ) . '"' : $cell;
				},
				$cells
			)
		);
	}

	/**
	 * Stops a spreadsheet from running a cell as a formula: a cell starting with = + - @ or a tab gets a quote.
	 *
	 * @param string $cell Cell value.
	 */
	public static function safe( string $cell ): string {
		return 1 === preg_match( '/^[=+\-@\t\r]/', $cell ) ? "'" . $cell : $cell;
	}

	/**
	 * Removes the quote that safe() put in front of a cell.
	 *
	 * @param string $cell Cell value.
	 */
	public static function unsafe( string $cell ): string {
		return 1 === preg_match( '/^\'[=+\-@\t\r]/', $cell ) ? substr( $cell, 1 ) : $cell;
	}

	/**
	 * Sends CSV text as a download and ends the request.
	 *
	 * @param string $filename File name.
	 * @param string $csv      CSV text.
	 */
	public static function download( string $filename, string $csv ): never {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo "\xEF\xBB\xBF" . $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file, not HTML; cells are made spreadsheet-safe.
		exit;
	}
}
