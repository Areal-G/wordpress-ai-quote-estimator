<?php
/**
 * WordPress test suite settings. The database comes from the WP_TESTS_DB_* variables set in docker/php/compose.yml.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own configuration constants.

define( 'ABSPATH', dirname( __DIR__, 4 ) . '/vendor/roots/wordpress-no-content/' );
define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );

define( 'DB_NAME', (string) getenv( 'WP_TESTS_DB_NAME' ) );
define( 'DB_USER', (string) getenv( 'WP_TESTS_DB_USER' ) );
define( 'DB_PASSWORD', (string) getenv( 'WP_TESTS_DB_PASSWORD' ) );
define( 'DB_HOST', (string) getenv( 'WP_TESTS_DB_HOST' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

// Fixed keys for the throwaway test database only.
define( 'AUTH_KEY', 'af-tests-auth-key' );
define( 'SECURE_AUTH_KEY', 'af-tests-secure-auth-key' );
define( 'LOGGED_IN_KEY', 'af-tests-logged-in-key' );
define( 'NONCE_KEY', 'af-tests-nonce-key' );
define( 'AUTH_SALT', 'af-tests-auth-salt' );
define( 'SECURE_AUTH_SALT', 'af-tests-secure-auth-salt' );
define( 'LOGGED_IN_SALT', 'af-tests-logged-in-salt' );
define( 'NONCE_SALT', 'af-tests-nonce-salt' );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Read by the test suite.

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Alder & Finch tests' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
