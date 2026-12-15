<?php
/**
 * Title: Our work page
 * Slug: alder-finch/our-work
 * Categories: alder-finch
 * Description: Finished projects with their type, time on site and budget.
 * Post Types: page
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Markup;
use AlderFinch\Theme\Projects;

defined( 'ABSPATH' ) || exit;

$alder_finch_items = Projects::gallery_items( array_keys( Projects::all() ) );
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-section--tight-top","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-section--tight-top">
	<!-- wp:group {"className":"af-stack","layout":{"type":"constrained","contentSize":"720px","justifyContent":"left"}} -->
	<div class="wp-block-group af-stack">
		<!-- wp:paragraph {"className":"af-eyebrow"} -->
		<p class="af-eyebrow"><?php esc_html_e( 'Our work', 'alder-finch' ); ?></p>
		<!-- /wp:paragraph -->
		<!-- wp:heading {"level":1,"fontSize":"xx-large"} -->
		<h1 class="wp-block-heading has-xx-large-font-size"><?php esc_html_e( 'Kitchens, bathrooms and homes we’ve finished', 'alder-finch' ); ?></h1>
		<!-- /wp:heading -->
		<!-- wp:paragraph {"className":"af-lead"} -->
		<p class="af-lead"><?php esc_html_e( 'Every project here had one fixed price, agreed before work started. The ranges show what similar jobs cost.', 'alder-finch' ); ?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes.
	echo Markup::block(
		'alder-finch/project-gallery',
		array(
			'priority' => true,
			'items'    => $alder_finch_items,
		)
	);
	// phpcs:enable
	?>
</section>
<!-- /wp:group -->
<!-- wp:pattern {"slug":"alder-finch/cta"} /-->
