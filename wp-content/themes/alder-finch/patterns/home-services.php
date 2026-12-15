<?php
/**
 * Title: Home: services
 * Slug: alder-finch/home-services
 * Categories: alder-finch
 * Description: The three services as cards with a photo, a line of text and the typical price.
 * Inserter: no
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Images;
use AlderFinch\Theme\Services;

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-section--tight-bottom","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-section--tight-bottom">
	<!-- wp:group {"className":"af-section-head","layout":{"type":"default"}} -->
	<div class="wp-block-group af-section-head">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'What we do', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php esc_html_e( 'Three kinds of project, done well', 'alder-finch' ); ?></h2>
			<!-- /wp:heading -->
		</div>
		<!-- /wp:group -->
		<!-- wp:paragraph {"className":"af-link-strong"} -->
		<p class="af-link-strong"><a href="<?php echo esc_url( home_url( '/prices/' ) ); ?>"><?php esc_html_e( 'See all prices', 'alder-finch' ); ?></a></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->
	<!-- wp:group {"className":"af-service-cards af-service-cards--home","layout":{"type":"default"}} -->
	<div class="wp-block-group af-service-cards af-service-cards--home">
		<?php foreach ( Services::all() as $alder_finch_service ) : ?>
			<!-- wp:group {"tagName":"article","className":"af-card","layout":{"type":"default"}} -->
			<article class="wp-block-group af-card">
				<!-- wp:html -->
				<?php
				echo wp_kses(
					Images::tag(
						$alder_finch_service['image'],
						$alder_finch_service['image_alt'],
						array(
							'sizes' => '(min-width: 1280px) 384px, (min-width: 782px) 33vw, 100vw',
							'class' => 'af-card__image',
						)
					),
					array( 'img' => array_fill_keys( array( 'src', 'srcset', 'sizes', 'width', 'height', 'alt', 'class', 'loading', 'decoding' ), true ) )
				);
				?>
				<!-- /wp:html -->
				<!-- wp:group {"className":"af-card__body","layout":{"type":"default"}} -->
				<div class="wp-block-group af-card__body">
					<!-- wp:heading {"level":3,"className":"af-card__title"} -->
					<h3 class="wp-block-heading af-card__title"><a href="<?php echo esc_url( home_url( $alder_finch_service['path'] ) ); ?>"><?php echo esc_html( $alder_finch_service['title'] ); ?></a></h3>
					<!-- /wp:heading -->
					<!-- wp:paragraph {"className":"af-soft"} -->
					<p class="af-soft"><?php echo esc_html( $alder_finch_service['summary'] ); ?></p>
					<!-- /wp:paragraph -->
					<!-- wp:paragraph {"className":"af-card__price"} -->
					<p class="af-card__price"><?php echo esc_html( $alder_finch_service['typical_label'] ); ?> <strong><?php echo esc_html( Services::typical_price( $alder_finch_service ) ); ?></strong> · <?php echo esc_html( $alder_finch_service['typical_time'] ); ?></p>
					<!-- /wp:paragraph -->
				</div>
				<!-- /wp:group -->
			</article>
			<!-- /wp:group -->
		<?php endforeach; ?>
	</div>
	<!-- /wp:group -->
	<?php $alder_finch_last_service = Services::all()[2]; ?>
	<!-- wp:paragraph {"className":"af-phone-only af-link-strong"} -->
	<p class="af-phone-only af-link-strong"><a href="<?php echo esc_url( home_url( $alder_finch_last_service['path'] ) ); ?>"><?php echo esc_html( $alder_finch_last_service['title'] ); ?></a></p>
	<!-- /wp:paragraph -->
</section>
<!-- /wp:group -->
