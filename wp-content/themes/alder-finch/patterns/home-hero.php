<?php
/**
 * Title: Home: hero
 * Slug: alder-finch/home-hero
 * Categories: alder-finch
 * Description: Headline, the estimate card and the main photo with a finished job's price.
 * Inserter: no
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Markup;
use AlderFinch\Theme\Money;

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-hero","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-hero">
	<!-- wp:group {"className":"af-split af-split--half","layout":{"type":"default"}} -->
	<div class="wp-block-group af-split af-split--half">
		<!-- wp:group {"className":"af-hero__text","layout":{"type":"default"}} -->
		<div class="wp-block-group af-hero__text">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'Kitchen and bathroom renovation · Tacoma and the South Sound', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading {"level":1} -->
			<h1 class="wp-block-heading"><?php esc_html_e( 'Renovations priced up front, built to last.', 'alder-finch' ); ?></h1>
			<!-- /wp:heading -->
			<!-- wp:paragraph {"className":"af-lead"} -->
			<p class="af-lead"><?php esc_html_e( 'Tell us about your project and get a price range in about a minute. Then we visit, measure, and give you one fixed price.', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<?php echo Markup::estimate_request( 'compact' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes. ?>
		</div>
		<!-- /wp:group -->
		<!-- wp:group {"className":"af-hero__media","layout":{"type":"default"}} -->
		<div class="wp-block-group af-hero__media">
			<?php echo Markup::image( 'hero', __( 'Open kitchen with a marble waterfall island and bar stools', 'alder-finch' ), 'is-priority-image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup escapes every value. ?>
			<!-- wp:group {"className":"af-hero__note","layout":{"type":"default"}} -->
			<div class="wp-block-group af-hero__note">
				<!-- wp:paragraph {"className":"af-muted"} -->
				<p class="af-muted"><?php esc_html_e( 'Kitchen, Proctor District · 7 weeks', 'alder-finch' ); ?></p>
				<!-- /wp:paragraph -->
				<!-- wp:paragraph {"className":"af-hero__note-value"} -->
				<p class="af-hero__note-value">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: estimated price range, 2: fixed price. */
							__( 'Estimate %1$s · fixed %2$s', 'alder-finch' ),
							Money::short_range( 41000, 55000 ),
							Money::full( 47800 )
						)
					);
					?>
				</p>
				<!-- /wp:paragraph -->
			</div>
			<!-- /wp:group -->
		</div>
		<!-- /wp:group -->
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->
