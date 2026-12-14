<?php
/**
 * Loads WordPress for the theme tests.
 *
 * Run inside the WordPress container, with PHPUnit from a Composer volume, for example:
 * docker run --rm --volumes-from af-theme-wordpress-1 -v af-theme-composer:/composer --network af-theme_default
 *   -e WORDPRESS_DB_HOST=db -e WORDPRESS_DB_USER=WordPress -e WORDPRESS_DB_PASSWORD=WordPress -e WORDPRESS_DB_NAME=WordPress
 *   WordPress:cli-php8.3 php /composer/vendor/bin/phpunit -c /var/www/html/wp-content/themes/alder-finch/tests/phpunit.xml.dist
 *
 * The tests need the theme active. Pages they create are deleted again when each test class ends.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

// WordPress reads these while it loads; the command line has no request.
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';

$alder_finch_root = getenv( 'WP_ROOT' );
if ( false === $alder_finch_root ) {
	$alder_finch_root = '/var/www/html';
}
require $alder_finch_root . '/wp-load.php';

if ( 'alder-finch' !== get_stylesheet() ) {
	throw new RuntimeException( 'Activate the alder-finch theme before running its tests.' );
}

require __DIR__ . '/Page_Case.php';
