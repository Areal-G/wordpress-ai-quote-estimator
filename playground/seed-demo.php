<?php
/**
 * Builds the Playground demo from the same definitions as the Docker seed: the pages, the settings and the eight
 * sample leads, dated so the newest arrived a little while ago.
 *
 * Run by the blueprints' last step, after demo-answers.php is loaded as a must-use plugin.
 *
 * @package AlderFinch\Demo
 */

declare( strict_types=1 );

namespace AlderFinch\Demo;

use AlderFinch\Estimates\Plugin;
use AlderFinch\Seed\Sample_Leads;
use AlderFinch\Seed\Site;
use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/seed/class-site.php';
require_once dirname( __DIR__ ) . '/seed/class-sample-leads.php';

Site::configure_wordpress();
$alder_finch_owner = Site::name_owner( 'admin' );
Site::build_pages( $alder_finch_owner );
Site::configure_estimates( WEBHOOK_URL, 'alder-finch-demo-webhook-secret' );

$alder_finch_now    = new DateTimeImmutable( '-40 minutes', wp_timezone() );
$alder_finch_newest = $alder_finch_now->setTime( (int) $alder_finch_now->format( 'G' ), (int) $alder_finch_now->format( 'i' ) );

// The samples are priced from the recorded answers straight away; the pause is only for visitors.
add_filter( 'alder_finch_demo_answer_delay_ms', '__return_zero' );
( new Sample_Leads( Plugin::instance(), WEBHOOK_URL, $alder_finch_newest ) )->seed();
remove_filter( 'alder_finch_demo_answer_delay_ms', '__return_zero' );
