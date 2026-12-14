<?php
/**
 * "How pricing works": four steps beside a sample estimate. Shared by the home page and the Prices page.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Business;
use AlderFinch\Theme\Markup;
use AlderFinch\Theme\Money;

defined( 'ABSPATH' ) || exit;

$alder_finch_lines = array(
	array( __( 'Semi-custom cabinets, 22 linear ft', 'alder-finch' ), 13200, 17600 ),
	array( __( 'Quartz counters, 38 sq ft', 'alder-finch' ), 3800, 5320 ),
	array( __( 'Move fridge: new circuit and outlet', 'alder-finch' ), 650, 1100 ),
);
?>
<!-- wp:group {"className":"af-split","layout":{"type":"default"}} -->
<div class="wp-block-group af-split">
	<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
	<div class="wp-block-group af-stack">
		<!-- wp:paragraph {"className":"af-eyebrow"} -->
		<p class="af-eyebrow"><?php esc_html_e( 'How pricing works', 'alder-finch' ); ?></p>
		<!-- /wp:paragraph -->
		<!-- wp:heading -->
		<h2 class="wp-block-heading"><?php esc_html_e( 'A real number on day one, a fixed one by week one', 'alder-finch' ); ?></h2>
		<!-- /wp:heading -->
		<?php
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes.
		echo Markup::block(
			'alder-finch/process-steps',
			array(
				'steps' => array(
					array(
						'title' => __( 'Describe the job.', 'alder-finch' ),
						'text'  => __( 'A few sentences and a rough size are enough.', 'alder-finch' ),
					),
					array(
						'title' => __( 'Get a price range.', 'alder-finch' ),
						'text'  => __( 'Line by line, from our own price book, in about a minute.', 'alder-finch' ),
					),
					array(
						'title' => __( 'Free site visit.', 'alder-finch' ),
						'text'  => __( 'Your project lead measures and answers questions, usually within 5 working days.', 'alder-finch' ),
					),
					array(
						'title' => __( 'One fixed price.', 'alder-finch' ),
						'text'  => __( 'In writing, with the schedule. No surprise extras.', 'alder-finch' ),
					),
				),
			)
		);
		// phpcs:enable
		?>
	</div>
	<!-- /wp:group -->
	<!-- wp:group {"className":"af-sample","layout":{"type":"default"}} -->
	<div class="wp-block-group af-sample">
		<!-- wp:group {"className":"af-sample__top","layout":{"type":"default"}} -->
		<div class="wp-block-group af-sample__top">
			<!-- wp:paragraph {"className":"af-muted"} -->
			<p class="af-muted"><?php esc_html_e( 'Sample estimate · galley kitchen', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph {"className":"af-chip"} -->
			<p class="af-chip"><?php esc_html_e( 'Guide price', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
		<!-- wp:paragraph {"className":"af-sample__total"} -->
		<p class="af-sample__total"><?php echo esc_html( Money::full( 30300 ) . ' – ' . Money::full( 42700 ) ); ?></p>
		<!-- /wp:paragraph -->
		<!-- wp:table {"hasFixedLayout":false,"className":"af-sample__lines"} -->
		<figure class="wp-block-table af-sample__lines"><table><tbody>
			<?php foreach ( $alder_finch_lines as $alder_finch_line ) : ?>
				<tr><td><?php echo esc_html( $alder_finch_line[0] ); ?></td><td><?php echo esc_html( Money::full_range( $alder_finch_line[1], $alder_finch_line[2] ) ); ?></td></tr>
			<?php endforeach; ?>
			<tr><td><?php esc_html_e( 'and 9 more lines', 'alder-finch' ); ?></td><td></td></tr>
		</tbody></table><figcaption class="wp-element-caption"><?php esc_html_e( 'Biggest lines', 'alder-finch' ); ?></figcaption></figure>
		<!-- /wp:table -->
		<!-- wp:paragraph {"className":"af-link-strong"} -->
		<p class="af-link-strong"><a href="<?php echo esc_url( Business::estimate_url() ); ?>"><?php esc_html_e( 'Get your own estimate', 'alder-finch' ); ?></a></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->
</div>
<!-- /wp:group -->
