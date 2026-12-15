<?php
/**
 * Title: Home: how pricing works
 * Slug: alder-finch/home-pricing
 * Categories: alder-finch
 * Description: The four steps from description to fixed price, beside a sample estimate.
 * Inserter: no
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-home-pricing","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-home-pricing">
	<?php require get_theme_file_path( 'inc/partials/pricing-split.php' ); ?>
</section>
<!-- /wp:group -->
