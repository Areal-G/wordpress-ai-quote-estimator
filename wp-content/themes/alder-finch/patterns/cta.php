<?php
/**
 * Title: Estimate call to action
 * Slug: alder-finch/cta
 * Categories: alder-finch
 * Description: A spruce band inviting visitors to see their price range.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Business;

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-section--tight-top","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-section--tight-top">
	<!-- wp:group {"className":"af-cta","layout":{"type":"default"}} -->
	<div class="wp-block-group af-cta">
		<!-- wp:group {"layout":{"type":"default"}} -->
		<div class="wp-block-group">
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php esc_html_e( 'See your price range before anyone visits.', 'alder-finch' ); ?></h2>
			<!-- /wp:heading -->
			<!-- wp:paragraph -->
			<p><?php esc_html_e( 'About a minute. We only call if you ask us to.', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
		<!-- wp:buttons -->
		<div class="wp-block-buttons">
			<!-- wp:button -->
			<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( Business::estimate_url() ); ?>"><?php esc_html_e( 'Get an estimate', 'alder-finch' ); ?></a></div>
			<!-- /wp:button -->
		</div>
		<!-- /wp:buttons -->
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->
