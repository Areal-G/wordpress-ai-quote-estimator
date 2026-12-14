<?php
/**
 * PSR-4 autoloader for the plugin's classes.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

/**
 * Maps the plugin namespace to the includes folder, so the plugin needs no Composer at runtime and cannot clash
 * with another plugin's copy of a shared library.
 */
final class Autoloader {

	/**
	 * Registers the autoloader for one namespace prefix.
	 *
	 * @param string $prefix    Namespace prefix, without a trailing backslash.
	 * @param string $directory Folder that holds the classes of that namespace.
	 */
	public static function register( string $prefix, string $directory ): void {
		$prefix    = trim( $prefix, '\\' ) . '\\';
		$directory = rtrim( $directory, '/\\' ) . '/';

		spl_autoload_register(
			static function ( string $class_name ) use ( $prefix, $directory ): void {
				if ( ! str_starts_with( $class_name, $prefix ) ) {
					return;
				}

				$relative = substr( $class_name, strlen( $prefix ) );
				$file     = $directory . str_replace( '\\', '/', $relative ) . '.php';

				if ( is_readable( $file ) ) {
					require_once $file;
				}
			}
		);
	}
}
