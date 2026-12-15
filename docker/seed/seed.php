<?php
/**
 * Fills the local site: pages, settings and the sample leads. Required by seed.sh through `wp eval`.
 *
 * Reads AF_WEBHOOK_URL and AF_WEBHOOK_SECRET from the environment (set in docker-compose.yml).
 *
 * @package AlderFinch\Seed
 */

declare( strict_types=1 );

namespace AlderFinch\Seed;

use AlderFinch\Estimates\Plugin;
use Throwable;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-site.php';
require_once __DIR__ . '/class-sample-leads.php';

$alder_finch_webhook_url    = (string) getenv( 'AF_WEBHOOK_URL' );
$alder_finch_webhook_secret = (string) getenv( 'AF_WEBHOOK_SECRET' );

if ( '' === $alder_finch_webhook_url || '' === $alder_finch_webhook_secret ) {
	WP_CLI::error( 'Set AF_WEBHOOK_URL and AF_WEBHOOK_SECRET (docker-compose.yml does).' );
}

try {
	Site::configure_wordpress();
	$alder_finch_owner = Site::name_owner( 'sam' );
	Site::build_pages( $alder_finch_owner );
	WP_CLI::log( 'Pages: ' . count( Site::PAGES ) . ' pages, the front page and the privacy policy are in place.' );

	Site::configure_estimates( $alder_finch_webhook_url, $alder_finch_webhook_secret );
	WP_CLI::log( 'Settings: leads go to ' . $alder_finch_webhook_url . '.' );

	$alder_finch_leads = new Sample_Leads( Plugin::instance(), $alder_finch_webhook_url );
	foreach ( $alder_finch_leads->seed() as $alder_finch_line ) {
		WP_CLI::log( 'Lead ' . $alder_finch_line );
	}
} catch ( Throwable $alder_finch_error ) {
	WP_CLI::error( $alder_finch_error->getMessage() );
}
