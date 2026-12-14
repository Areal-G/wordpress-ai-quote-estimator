<?php
/**
 * Title: Prices page
 * Slug: alder-finch/prices
 * Categories: alder-finch
 * Description: Price tiers for every service, how pricing works, and the warranty.
 * Post Types: page
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Markup;
use AlderFinch\Theme\Services;

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-section--tight-top","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-section--tight-top">
	<!-- wp:group {"className":"af-stack","layout":{"type":"constrained","contentSize":"720px","justifyContent":"left"}} -->
	<div class="wp-block-group af-stack">
		<!-- wp:paragraph {"className":"af-eyebrow"} -->
		<p class="af-eyebrow"><?php esc_html_e( 'Prices', 'alder-finch' ); ?></p>
		<!-- /wp:paragraph -->
		<!-- wp:heading {"level":1,"fontSize":"xx-large"} -->
		<h1 class="wp-block-heading has-xx-large-font-size"><?php esc_html_e( 'What a renovation costs with us', 'alder-finch' ); ?></h1>
		<!-- /wp:heading -->
		<!-- wp:paragraph {"className":"af-lead"} -->
		<p class="af-lead"><?php esc_html_e( 'Ranges from our own price book for homes in Pierce County, including labour, materials, permits and clean-up. Your estimate narrows them to your job, line by line.', 'alder-finch' ); ?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->

<?php foreach ( Services::all() as $alder_finch_index => $alder_finch_service ) : ?>
	<!-- wp:group {"tagName":"section","align":"full","anchor":"<?php echo esc_attr( $alder_finch_service['key'] ); ?>","className":"af-section<?php echo 0 === $alder_finch_index % 2 ? ' af-band' : ''; ?>","layout":{"type":"constrained","contentSize":"1200px"}} -->
	<section id="<?php echo esc_attr( $alder_finch_service['key'] ); ?>" class="wp-block-group alignfull af-section<?php echo 0 === $alder_finch_index % 2 ? ' af-band' : ''; ?>">
		<!-- wp:group {"className":"af-section-head","layout":{"type":"default"}} -->
		<div class="wp-block-group af-section-head">
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php echo esc_html( $alder_finch_service['title'] ); ?></h2>
			<!-- /wp:heading -->
			<!-- wp:paragraph {"className":"af-link-strong"} -->
			<p class="af-link-strong"><a href="<?php echo esc_url( home_url( $alder_finch_service['path'] ) ); ?>">
				<?php
				/* translators: %s: service name, for example "Kitchen remodels". */
				echo esc_html( sprintf( __( 'More about %s', 'alder-finch' ), mb_strtolower( $alder_finch_service['title'] ) ) );
				?>
			</a></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
		<?php echo Markup::price_tiers( $alder_finch_service['key'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes. ?>
	</section>
	<!-- /wp:group -->
<?php endforeach; ?>

<!-- wp:group {"tagName":"section","align":"full","anchor":"how-pricing-works","className":"af-section","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section id="how-pricing-works" class="wp-block-group alignfull af-section">
	<?php require get_theme_file_path( 'inc/partials/pricing-split.php' ); ?>
</section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","align":"full","anchor":"warranty","className":"af-section af-band","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section id="warranty" class="wp-block-group alignfull af-section af-band">
	<!-- wp:group {"className":"af-split af-split--top","layout":{"type":"default"}} -->
	<div class="wp-block-group af-split af-split--top">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'Warranty', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php esc_html_e( 'Ten years on our work, in writing', 'alder-finch' ); ?></h2>
			<!-- /wp:heading -->
		</div>
		<!-- /wp:group -->
		<!-- wp:list {"className":"af-checks"} -->
		<ul class="wp-block-list af-checks">
			<!-- wp:list-item -->
			<li><?php esc_html_e( 'Covers our workmanship for 10 years from handover: tiling, carpentry, plumbing and electrical work we did.', 'alder-finch' ); ?></li>
			<!-- /wp:list-item -->
			<!-- wp:list-item -->
			<li><?php esc_html_e( 'Transfers to the next owner if you sell the house.', 'alder-finch' ); ?></li>
			<!-- /wp:list-item -->
			<!-- wp:list-item -->
			<li><?php esc_html_e( 'Appliances and fixtures keep their maker’s warranty; we handle the claim with you.', 'alder-finch' ); ?></li>
			<!-- /wp:list-item -->
			<!-- wp:list-item -->
			<li><?php esc_html_e( 'A check-in visit after the first year, to adjust doors and look over grout and seals.', 'alder-finch' ); ?></li>
			<!-- /wp:list-item -->
		</ul>
		<!-- /wp:list -->
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->
<!-- wp:pattern {"slug":"alder-finch/cta"} /-->
