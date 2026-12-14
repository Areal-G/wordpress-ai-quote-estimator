<?php
/**
 * Plugin Name:       Alder & Finch Estimates
 * Description:       Turns a visitor's description of a renovation into a priced estimate from your own price book, and sends the lead to your CRM or webhook.
 * Version:           1.0.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            Areal
 * Text Domain:       af-estimates
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

const VERSION     = '1.0.0';
const PLUGIN_FILE = __FILE__;
const PLUGIN_DIR  = __DIR__;

require_once __DIR__ . '/includes/Autoloader.php';
require_once __DIR__ . '/includes/functions.php';

Autoloader::register( __NAMESPACE__, __DIR__ . '/includes' );

register_activation_hook( __FILE__, array( Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Plugin::class, 'boot' ) );
