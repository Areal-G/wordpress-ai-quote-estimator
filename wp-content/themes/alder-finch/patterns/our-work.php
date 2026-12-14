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
use AlderFinch\Theme\Money;

defined( 'ABSPATH' ) || exit;

$alder_finch_projects = array(
	array( 'rustic', __( 'Kitchen with a wooden island, open shelves and hanging pans', 'alder-finch' ), __( 'Farmhouse kitchen, Proctor District', 'alder-finch' ), __( 'Kitchen', 'alder-finch' ), __( '7 weeks', 'alder-finch' ), 40000, 60000 ),
	array( 'marble', __( 'Bright kitchen with a marble island and woven stools', 'alder-finch' ), __( 'Open kitchen, Gig Harbor', 'alder-finch' ), __( 'Kitchen', 'alder-finch' ), __( '9 weeks', 'alder-finch' ), 60000, 85000 ),
	array( 'vanity', __( 'Bathroom with a floating wood vanity and stone tiles', 'alder-finch' ), __( 'Guest bath, North End', 'alder-finch' ), __( 'Bathroom', 'alder-finch' ), __( '4 weeks', 'alder-finch' ), 20000, 30000 ),
	array( 'cabinet', __( 'White shaker kitchen with a steel range and a quartz island', 'alder-finch' ), __( 'Shaker white, University Place', 'alder-finch' ), __( 'Kitchen', 'alder-finch' ), __( '6 weeks', 'alder-finch' ), 38000, 52000 ),
	array( 'bath', __( 'Bathroom with a freestanding tub, a glass shower and a long white vanity', 'alder-finch' ), __( 'Main bath, Gig Harbor', 'alder-finch' ), __( 'Bathroom', 'alder-finch' ), __( '6 weeks', 'alder-finch' ), 32000, 42000 ),
	array( 'counter', __( 'Long kitchen island with a wood base, a quartz top and pendant lights', 'alder-finch' ), __( 'Island kitchen, Fircrest', 'alder-finch' ), __( 'Kitchen', 'alder-finch' ), __( '8 weeks', 'alder-finch' ), 55000, 70000 ),
	array( 'bath2', __( 'White bathroom with a glass shower and a freestanding tub', 'alder-finch' ), __( 'Family bath, Lakewood', 'alder-finch' ), __( 'Bathroom', 'alder-finch' ), __( '5 weeks', 'alder-finch' ), 24000, 32000 ),
	array( 'living', __( 'Open living room with a timber ceiling and a large sofa', 'alder-finch' ), __( 'Main floor opened up, Puyallup', 'alder-finch' ), __( 'Whole floor', 'alder-finch' ), __( '4 months', 'alder-finch' ), 150000, 190000 ),
	array( 'reno', __( 'Kitchen during the build, with the walls stripped and the cabinets covered', 'alder-finch' ), __( 'Kitchen and dining room, Fircrest', 'alder-finch' ), __( 'Two rooms', 'alder-finch' ), __( 'during the build', 'alder-finch' ), 95000, 120000 ),
);

$alder_finch_items = array();
foreach ( $alder_finch_projects as $alder_finch_project ) {
	$alder_finch_items[] = array(
		'image' => $alder_finch_project[0],
		'alt'   => $alder_finch_project[1],
		'title' => $alder_finch_project[2],
		'meta'  => implode( ' · ', array( $alder_finch_project[3], $alder_finch_project[4], Money::short_range( $alder_finch_project[5], $alder_finch_project[6] ) ) ),
	);
}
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
