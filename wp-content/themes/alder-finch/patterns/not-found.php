<?php
/**
 * Title: Page not found
 * Slug: alder-finch/not-found
 * Categories: alder-finch
 * Description: Shown when a page does not exist: a short note and the main ways on.
 * Inserter: no
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Business;
use AlderFinch\Theme\Services;

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-not-found","layout":{"type":"constrained"}} -->
<section class="wp-block-group alignfull af-not-found">
	<!-- wp:paragraph {"className":"af-eyebrow"} -->
	<p class="af-eyebrow"><?php esc_html_e( 'Page not found', 'alder-finch' ); ?></p>
	<!-- /wp:paragraph -->
	<!-- wp:heading {"level":1,"fontSize":"xx-large"} -->
	<h1 class="wp-block-heading has-xx-large-font-size"><?php esc_html_e( 'That page has moved or never existed', 'alder-finch' ); ?></h1>
	<!-- /wp:heading -->
	<!-- wp:paragraph {"className":"af-lead"} -->
	<p class="af-lead">
		<?php esc_html_e( 'Try one of these, or call us on', 'alder-finch' ); ?>
		<a href="<?php echo esc_url( Business::phone_href() ); ?>"><?php echo esc_html( Business::phone() ); ?></a>.
	</p>
	<!-- /wp:paragraph -->
	<!-- wp:list {"className":"af-link-list"} -->
	<ul class="wp-block-list af-link-list">
		<?php foreach ( Services::all() as $alder_finch_service ) : ?>
			<!-- wp:list-item -->
			<li><a href="<?php echo esc_url( home_url( $alder_finch_service['path'] ) ); ?>"><?php echo esc_html( $alder_finch_service['title'] ); ?></a></li>
			<!-- /wp:list-item -->
		<?php endforeach; ?>
		<!-- wp:list-item -->
		<li><a href="<?php echo esc_url( home_url( '/prices/' ) ); ?>"><?php esc_html_e( 'Prices', 'alder-finch' ); ?></a></li>
		<!-- /wp:list-item -->
		<!-- wp:list-item -->
		<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home page', 'alder-finch' ); ?></a></li>
		<!-- /wp:list-item -->
	</ul>
	<!-- /wp:list -->
	<!-- wp:buttons -->
	<div class="wp-block-buttons">
		<!-- wp:button -->
		<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( Business::estimate_url() ); ?>"><?php esc_html_e( 'Get an estimate', 'alder-finch' ); ?></a></div>
		<!-- /wp:button -->
	</div>
	<!-- /wp:buttons -->
</section>
<!-- /wp:group -->
