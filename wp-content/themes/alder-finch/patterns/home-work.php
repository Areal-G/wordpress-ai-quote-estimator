<?php
/**
 * Title: Home: recent work
 * Slug: alder-finch/home-work
 * Categories: alder-finch
 * Description: Three finished projects in a mosaic, with a link to all projects.
 * Inserter: no
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Markup;
use AlderFinch\Theme\Money;

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-band","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-band">
	<!-- wp:group {"className":"af-section-head","layout":{"type":"default"}} -->
	<div class="wp-block-group af-section-head">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'Recent work', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php esc_html_e( 'Finished this year', 'alder-finch' ); ?></h2>
			<!-- /wp:heading -->
		</div>
		<!-- /wp:group -->
		<!-- wp:paragraph {"className":"af-link-strong"} -->
		<p class="af-link-strong"><a href="<?php echo esc_url( home_url( '/our-work/' ) ); ?>"><?php esc_html_e( 'All projects', 'alder-finch' ); ?></a></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes.
	echo Markup::block(
		'alder-finch/project-gallery',
		array(
			'layout' => 'mosaic',
			'items'  => array(
				array(
					'image' => 'rustic',
					'alt'   => __( 'Kitchen with a wooden island, open shelves and hanging pans', 'alder-finch' ),
					'title' => __( 'Farmhouse kitchen, Proctor District', 'alder-finch' ),
					/* translators: %s: price range. */
					'meta'  => sprintf( __( 'Kitchen · 7 weeks · %s', 'alder-finch' ), Money::short_range( 40000, 60000 ) ),
					'wide'  => true,
				),
				array(
					'image' => 'vanity',
					'alt'   => __( 'Bathroom with a floating wood vanity and stone tiles', 'alder-finch' ),
					'title' => __( 'Guest bath, North End', 'alder-finch' ),
					/* translators: %s: price range. */
					'meta'  => sprintf( __( 'Bathroom · 4 weeks · %s', 'alder-finch' ), Money::short_range( 20000, 30000 ) ),
				),
				array(
					'image' => 'marble',
					'alt'   => __( 'Bright kitchen with a marble island and woven stools', 'alder-finch' ),
					'title' => __( 'Open kitchen, Gig Harbor', 'alder-finch' ),
					/* translators: %s: price range. */
					'meta'  => sprintf( __( 'Kitchen · 9 weeks · %s', 'alder-finch' ), Money::short_range( 60000, 85000 ) ),
				),
			),
		)
	);
	// phpcs:enable
	?>
</section>
<!-- /wp:group -->
