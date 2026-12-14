<?php
/**
 * Constants PHPStan needs to know about. PHPStan reads the plugin without running it.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

defined( 'AlderFinch\Estimates\VERSION' ) || define( 'AlderFinch\Estimates\VERSION', '1.0.0' );
defined( 'AlderFinch\Estimates\PLUGIN_FILE' ) || define( 'AlderFinch\Estimates\PLUGIN_FILE', dirname( __DIR__ ) . '/af-estimates.php' );
defined( 'AlderFinch\Estimates\PLUGIN_DIR' ) || define( 'AlderFinch\Estimates\PLUGIN_DIR', dirname( __DIR__ ) );
