<?php
/**
 * The plugin's code stays within the PHP version its header promises.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Tests;

/**
 * PHPCompatibility does not know every newer type, so the signatures are checked here by reflection.
 */
final class CompatibilityTest extends Test_Case {

	/**
	 * Types that need a newer PHP than the plugin's "Requires PHP" (8.1) when they stand alone or appear in a union.
	 */
	private const NEWER_TYPES = array( 'true', 'null', 'false' );

	public function test_no_signature_uses_a_type_added_after_php_8_1(): void {
		$found = array();

		foreach ( $this->plugin_classes() as $class ) {
			foreach ( ( new \ReflectionClass( $class ) )->getMethods() as $method ) {
				if ( $method->getDeclaringClass()->getName() !== $class ) {
					continue;
				}

				$types = array( $method->getReturnType() );

				foreach ( $method->getParameters() as $parameter ) {
					$types[] = $parameter->getType();
				}

				foreach ( $types as $type ) {
					if ( $type instanceof \ReflectionNamedType && in_array( $type->getName(), self::NEWER_TYPES, true ) ) {
						$found[] = $class . '::' . $method->getName() . ' uses ' . $type->getName();
					}

					if ( $type instanceof \ReflectionUnionType && in_array( 'true', array_map( static fn( \ReflectionNamedType $part ): string => $part->getName(), $type->getTypes() ), true ) ) {
						$found[] = $class . '::' . $method->getName() . ' uses true in a union';
					}
				}
			}
		}

		$this->assertSame( array(), $found );
	}

	public function test_the_header_promises_php_8_1(): void {
		$header = get_file_data( \AlderFinch\Estimates\PLUGIN_FILE, array( 'php' => 'Requires PHP' ) );

		$this->assertSame( '8.1', $header['php'] );
	}

	/**
	 * Every class under includes/, by its file name.
	 *
	 * @return list<class-string>
	 */
	private function plugin_classes(): array {
		$root    = \AlderFinch\Estimates\PLUGIN_DIR . '/includes/';
		$classes = array();
		$files   = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $files as $file ) {
			$relative = substr( (string) $file, strlen( $root ), -4 );

			if ( ! str_ends_with( (string) $file, '.php' ) || 'functions' === $relative || 'Autoloader' === $relative ) {
				continue;
			}

			$class = 'AlderFinch\\Estimates\\' . str_replace( '/', '\\', $relative );

			if ( class_exists( $class ) ) {
				$classes[] = $class;
			}
		}

		$this->assertNotEmpty( $classes );

		return $classes;
	}
}
