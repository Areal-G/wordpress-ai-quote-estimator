<?php
/**
 * Layout shared by the three service page patterns. Each pattern sets $alder_finch_copy and includes this file,
 * so the pages differ only in words and photos, and prices always come from the Services class.
 *
 * @package AlderFinch
 *
 * @var array{
 *     service: string,
 *     heading: string,
 *     lead: string,
 *     primary: string,
 *     secondary: string,
 *     image: string,
 *     image_alt: string,
 *     costs_heading: string,
 *     costs_text: string,
 *     steps_heading: string,
 *     steps_text: string,
 *     steps: list<array{label: string, title: string, text: string}>,
 *     work_heading: string,
 *     work: list<array{image: string, alt: string, title: string, meta: string}>,
 *     estimate_eyebrow: string,
 *     estimate_heading: string,
 *     faq_heading: string,
 *     faq: list<array{question: string, answer: string}>
 * } $alder_finch_copy
 */

declare( strict_types=1 );

use AlderFinch\Theme\Business;
use AlderFinch\Theme\Markup;
use AlderFinch\Theme\Services;

defined( 'ABSPATH' ) || exit;

$alder_finch_service = Services::find( $alder_finch_copy['service'] );
if ( null === $alder_finch_service ) {
	return;
}
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-section--tight-top","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-section--tight-top">
	<!-- wp:group {"className":"af-split af-split--half","layout":{"type":"default"}} -->
	<div class="wp-block-group af-split af-split--half">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php echo esc_html( $alder_finch_service['title'] ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading {"level":1,"fontSize":"xx-large"} -->
			<h1 class="wp-block-heading has-xx-large-font-size"><?php echo esc_html( $alder_finch_copy['heading'] ); ?></h1>
			<!-- /wp:heading -->
			<!-- wp:paragraph {"className":"af-lead"} -->
			<p class="af-lead"><?php echo esc_html( $alder_finch_copy['lead'] ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:buttons -->
			<div class="wp-block-buttons">
				<!-- wp:button -->
				<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#estimate"><?php echo esc_html( $alder_finch_copy['primary'] ); ?></a></div>
				<!-- /wp:button -->
				<!-- wp:button {"className":"is-style-outline"} -->
				<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="#work"><?php echo esc_html( $alder_finch_copy['secondary'] ); ?></a></div>
				<!-- /wp:button -->
			</div>
			<!-- /wp:buttons -->
			<!-- wp:html -->
			<dl class="af-facts">
				<div><dt><?php echo esc_html( $alder_finch_service['typical_label'] ); ?></dt><dd><?php echo esc_html( Services::typical_price( $alder_finch_service ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'On site', 'alder-finch' ); ?></dt><dd><?php echo esc_html( $alder_finch_service['typical_time'] ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Warranty', 'alder-finch' ); ?></dt><dd><?php esc_html_e( '10 years', 'alder-finch' ); ?></dd></div>
			</dl>
			<!-- /wp:html -->
		</div>
		<!-- /wp:group -->
		<?php echo Markup::image( $alder_finch_copy['image'], $alder_finch_copy['image_alt'], 'af-photo is-priority-image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup escapes every value. ?>
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-band","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-band">
	<!-- wp:group {"className":"af-stack","layout":{"type":"constrained","contentSize":"720px","justifyContent":"left"}} -->
	<div class="wp-block-group af-stack">
		<!-- wp:paragraph {"className":"af-eyebrow"} -->
		<p class="af-eyebrow"><?php esc_html_e( 'What it costs', 'alder-finch' ); ?></p>
		<!-- /wp:paragraph -->
		<!-- wp:heading -->
		<h2 class="wp-block-heading"><?php echo esc_html( $alder_finch_copy['costs_heading'] ); ?></h2>
		<!-- /wp:heading -->
		<!-- wp:paragraph {"className":"af-soft"} -->
		<p class="af-soft"><?php echo esc_html( $alder_finch_copy['costs_text'] ); ?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->
	<?php echo Markup::price_tiers( $alder_finch_copy['service'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes. ?>
</section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","align":"full","className":"af-section","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section">
	<!-- wp:group {"className":"af-split af-split--top","layout":{"type":"default"}} -->
	<div class="wp-block-group af-split af-split--top">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'How it runs', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php echo esc_html( $alder_finch_copy['steps_heading'] ); ?></h2>
			<!-- /wp:heading -->
			<!-- wp:paragraph {"className":"af-soft"} -->
			<p class="af-soft"><?php echo esc_html( $alder_finch_copy['steps_text'] ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
		<?php
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes.
		echo Markup::block(
			'alder-finch/process-steps',
			array(
				'layout' => 'timeline',
				'steps'  => $alder_finch_copy['steps'],
			)
		);
		// phpcs:enable
		?>
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","align":"full","anchor":"work","className":"af-section af-band","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section id="work" class="wp-block-group alignfull af-section af-band">
	<!-- wp:heading -->
	<h2 class="wp-block-heading"><?php echo esc_html( $alder_finch_copy['work_heading'] ); ?></h2>
	<!-- /wp:heading -->
	<?php echo Markup::block( 'alder-finch/project-gallery', array( 'items' => $alder_finch_copy['work'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes. ?>
</section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","align":"full","anchor":"estimate","className":"af-section af-section--tight-bottom","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section id="estimate" class="wp-block-group alignfull af-section af-section--tight-bottom">
	<!-- wp:group {"className":"af-panel af-split af-split--top","layout":{"type":"default"}} -->
	<div class="wp-block-group af-panel af-split af-split--top">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php echo esc_html( $alder_finch_copy['estimate_eyebrow'] ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php echo esc_html( $alder_finch_copy['estimate_heading'] ); ?></h2>
			<!-- /wp:heading -->
			<!-- wp:paragraph -->
			<p><?php esc_html_e( 'Our estimating assistant prices what you describe from our own price book. A person checks it before your site visit.', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph {"className":"af-muted"} -->
			<p class="af-muted">
				<?php esc_html_e( 'Rather talk?', 'alder-finch' ); ?>
				<a href="<?php echo esc_url( Business::phone_href() ); ?>"><?php echo esc_html( Business::phone() ); ?></a>,
				<?php echo esc_html( Business::hours_sentence() ); ?>.
			</p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
		<?php echo Markup::estimate_request( 'compact', array( $alder_finch_service['project_type'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes. ?>
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","align":"full","className":"af-section","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section">
	<!-- wp:group {"className":"af-split af-split--narrow af-split--top","layout":{"type":"default"}} -->
	<div class="wp-block-group af-split af-split--narrow af-split--top">
		<!-- wp:heading -->
		<h2 class="wp-block-heading"><?php echo esc_html( $alder_finch_copy['faq_heading'] ); ?></h2>
		<!-- /wp:heading -->
		<?php echo Markup::block( 'alder-finch/faq', array( 'items' => $alder_finch_copy['faq'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes. ?>
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->
