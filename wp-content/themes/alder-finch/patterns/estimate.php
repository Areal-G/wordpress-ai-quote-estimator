<?php
/**
 * Title: Estimate page
 * Slug: alder-finch/estimate
 * Categories: alder-finch
 * Description: The full estimate form from the estimates plugin, for the focused estimate page.
 * Post Types: page
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Markup;

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-section--tight-top","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-section--tight-top">
	<?php echo Markup::estimate_request( 'full' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes. ?>
</section>
<!-- /wp:group -->
