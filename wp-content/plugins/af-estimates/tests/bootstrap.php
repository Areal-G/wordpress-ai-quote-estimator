<?php
/**
 * Starts the WordPress test suite with the plugin and the alder-finch theme active, for both test suites in the
 * root phpunit.xml.dist.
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
	static function () use ( $af_root ): void {
		// The test suite's WordPress lives in vendor/, so the repository's own themes folder is added beside it,
		// before anything asks which theme is active.
		register_theme_directory( $af_root . '/wp-content/themes' );

		require dirname( __DIR__ ) . '/af-estimates.php';
		\AlderFinch\Estimates\Installer::activate();
	}
);

$af_activate_theme = static fn (): string => 'alder-finch';
tests_add_filter( 'pre_option_template', $af_activate_theme );
tests_add_filter( 'pre_option_stylesheet', $af_activate_theme );

require $af_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/phpunit/Test_Case.php';
require_once $af_root . '/wp-content/themes/alder-finch/tests/php/Page_Case.php';
