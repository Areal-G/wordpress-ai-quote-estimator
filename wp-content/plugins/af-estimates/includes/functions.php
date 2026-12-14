<?php
/**
 * Functions other parts of the site call.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

use AlderFinch\Estimates\Http\Rest_Controller;

defined( 'ABSPATH' ) || exit;

/**
 * What the estimate request block needs to render: where to post, the nonce, links, limits and project types.
 * Called by the block's render.php.
 *
 * @return array{rest_url: string, nonce: string, booking_url: string, privacy_url: string, phone: string, project_types: array<string, string>, visitor_limit: int, retention_months: int, max_description: int, min_description: int}
 */
function block_config(): array {
	$plugin   = Plugin::instance();
	$settings = $plugin->settings();

	return array(
		'rest_url'         => rest_url( Rest_Controller::REST_NAMESPACE . '/estimates' ),
		'nonce'            => wp_create_nonce( 'wp_rest' ),
		'booking_url'      => $settings->booking_url(),
		'privacy_url'      => get_privacy_policy_url(),
		'phone'            => $settings->phone(),
		'project_types'    => $plugin->price_book()->project_types(),
		'visitor_limit'    => $settings->visitor_limit(),
		'retention_months' => $settings->retention_months(),
		'max_description'  => Request_Validator::MAX_DESCRIPTION,
		'min_description'  => Request_Validator::MIN_DESCRIPTION,
	);
}
