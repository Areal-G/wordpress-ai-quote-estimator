<?php
/**
 * Starts the WordPress test suite with the plugin active.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test bootstrap variables.

$af_root = dirname( __DIR__, 4 );

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- How wp-phpunit finds this suite's settings.

require_once $af_root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

$af_tests_dir = $af_root . '/vendor/wp-phpunit/wp-phpunit';

require_once $af_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__ ) . '/af-estimates.php';
		\AlderFinch\Estimates\Installer::activate();
	}
);

require $af_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/phpunit/Test_Case.php';
