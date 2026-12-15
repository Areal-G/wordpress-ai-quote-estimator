<?php
/**
 * Title: Home: questions
 * Slug: alder-finch/home-faq
 * Categories: alder-finch
 * Description: Common questions before an estimate, with the phone number for anything else.
 * Inserter: no
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Business;
use AlderFinch\Theme\Markup;

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-section","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section">
	<!-- wp:group {"className":"af-split af-split--narrow af-split--top","layout":{"type":"default"}} -->
	<div class="wp-block-group af-split af-split--narrow af-split--top">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'Questions', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php esc_html_e( 'Before you ask', 'alder-finch' ); ?></h2>
			<!-- /wp:heading -->
			<!-- wp:paragraph {"className":"af-soft"} -->
			<p class="af-soft">
				<?php esc_html_e( 'Still unsure? Call', 'alder-finch' ); ?>
				<a href="<?php echo esc_url( Business::phone_href() ); ?>"><?php echo esc_html( Business::phone() ); ?></a>,
				<?php echo esc_html( Business::hours_sentence() ); ?>.
			</p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
		<?php
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes.
		echo Markup::block(
			'alder-finch/faq',
			array(
				'items' => array(
					array(
						'question' => __( 'How close is the online price range?', 'alder-finch' ),
						'answer'   => __( 'It uses the same price book our estimators use, so most fixed prices land inside it. It can only price what you tell us. Anything hidden behind walls is checked at the site visit.', 'alder-finch' ),
					),
					array(
						'question' => __( 'Who writes the estimate?', 'alder-finch' ),
						'answer'   => __( 'Our estimating assistant drafts the range from our price book in about a minute. Your project lead checks every line before the site visit and writes the fixed price after it.', 'alder-finch' ),
					),
					array(
						'question' => __( 'Do you handle permits?', 'alder-finch' ),
						'answer'   => __( 'Yes. We apply for every permit the job needs, book the inspections and meet the inspector on site. Permit fees are in your estimate.', 'alder-finch' ),
					),
					array(
						'question' => __( 'Can we live at home during the work?', 'alder-finch' ),
						'answer'   => __( 'Almost always. We seal off the work area, keep a clear path through the house and clean up at the end of every day.', 'alder-finch' ),
					),
				),
			)
		);
		// phpcs:enable
		?>
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->
