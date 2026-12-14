<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/Autoloader.php';

Autoloader::register( __NAMESPACE__, __DIR__ . '/includes' );

Installer::uninstall();
