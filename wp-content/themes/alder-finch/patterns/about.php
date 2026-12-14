<?php
/**
 * Title: About page
 * Slug: alder-finch/about
 * Categories: alder-finch
 * Description: Who we are, how a job is run, the free site visit and the area we cover.
 * Post Types: page
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Business;
use AlderFinch\Theme\Markup;

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-section--tight-top","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-section--tight-top">
	<!-- wp:group {"className":"af-split","layout":{"type":"default"}} -->
	<div class="wp-block-group af-split">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'About us', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading {"level":1,"fontSize":"xx-large"} -->
			<h1 class="wp-block-heading has-xx-large-font-size"><?php esc_html_e( 'A small Tacoma crew that prices first and builds to last', 'alder-finch' ); ?></h1>
			<!-- /wp:heading -->
			<!-- wp:paragraph {"className":"af-lead"} -->
			<p class="af-lead"><?php esc_html_e( 'We renovate kitchens, bathrooms and whole homes across the South Sound. Every job has one project lead, one fixed price and a 10-year warranty on our work.', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
		<?php echo Markup::image( 'joiner', __( 'Carpenter cutting a board with a circular saw', 'alder-finch' ), 'af-photo is-priority-image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup escapes every value. ?>
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-band","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-band">
	<!-- wp:group {"className":"af-split af-split--top","layout":{"type":"default"}} -->
	<div class="wp-block-group af-split af-split--top">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'How we work', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php esc_html_e( 'One person from first visit to handover', 'alder-finch' ); ?></h2>
			<!-- /wp:heading -->
		</div>
		<!-- /wp:group -->
		<!-- wp:group {"className":"af-stack af-soft","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack af-soft">
			<!-- wp:paragraph -->
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: name of the project lead. */
						__( '%s leads our projects. The person who measures your kitchen is the one who writes the fixed price, orders the cabinets and walks you through the finished room.', 'alder-finch' ),
						Business::PROJECT_LEAD
					)
				);
				?>
			</p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph -->
			<p><?php esc_html_e( 'Our carpenters, tilers and finishers work for us, not for the lowest bid on the day. Electrical and plumbing go to licensed trades we have used for years, and every inspection is booked and attended by us.', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph -->
			<p><?php esc_html_e( 'We take on a few projects at a time, so the start date we give you is the date we start.', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","align":"full","anchor":"visit","className":"af-section","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section id="visit" class="wp-block-group alignfull af-section">
	<!-- wp:group {"className":"af-panel af-split af-split--top","layout":{"type":"default"}} -->
	<div class="wp-block-group af-panel af-split af-split--top">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'Free site visit', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php esc_html_e( 'An hour at your home, then one fixed price', 'alder-finch' ); ?></h2>
			<!-- /wp:heading -->
			<!-- wp:paragraph -->
			<p><?php esc_html_e( 'Your project lead measures, takes photos and checks what the online estimate could not see: the wiring, the plumbing and what is behind the walls. You get the fixed price in writing within a week.', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:list {"className":"af-checks"} -->
			<ul class="wp-block-list af-checks">
				<!-- wp:list-item -->
				<li><?php esc_html_e( 'Usually within 5 working days of your estimate', 'alder-finch' ); ?></li>
				<!-- /wp:list-item -->
				<!-- wp:list-item -->
				<li><?php esc_html_e( 'Weekdays 8 to 5, or an early evening if that suits you better', 'alder-finch' ); ?></li>
				<!-- /wp:list-item -->
				<!-- wp:list-item -->
				<li><?php esc_html_e( 'No charge, and no obligation to go ahead', 'alder-finch' ); ?></li>
				<!-- /wp:list-item -->
			</ul>
			<!-- /wp:list -->
			<!-- wp:buttons -->
			<div class="wp-block-buttons">
				<!-- wp:button -->
				<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( Business::estimate_url() ); ?>"><?php esc_html_e( 'Start with an estimate', 'alder-finch' ); ?></a></div>
				<!-- /wp:button -->
				<!-- wp:button {"className":"is-style-outline"} -->
				<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( Business::phone_href() ); ?>">
					<?php
					/* translators: %s: phone number. */
					echo esc_html( sprintf( __( 'Call %s', 'alder-finch' ), Business::PHONE ) );
					?>
				</a></div>
				<!-- /wp:button -->
			</div>
			<!-- /wp:buttons -->
		</div>
		<!-- /wp:group -->
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->

<!-- wp:group {"tagName":"section","align":"full","className":"af-section af-section--tight-top","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-section af-section--tight-top">
	<!-- wp:group {"className":"af-split af-split--top","layout":{"type":"default"}} -->
	<div class="wp-block-group af-split af-split--top">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'Where we work', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php esc_html_e( 'Tacoma and the South Sound', 'alder-finch' ); ?></h2>
			<!-- /wp:heading -->
		</div>
		<!-- /wp:group -->
		<!-- wp:group {"className":"af-stack af-soft","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack af-soft">
			<!-- wp:paragraph -->
			<p><?php echo esc_html( implode( ', ', Business::AREAS_SERVED ) ); ?>.</p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph -->
			<p>
				<?php echo esc_html( Business::address_line() ); ?><br>
				<a href="<?php echo esc_url( Business::phone_href() ); ?>"><?php echo esc_html( Business::PHONE ); ?></a> ·
				<a href="<?php echo esc_url( 'mailto:' . Business::EMAIL ); ?>"><?php echo esc_html( Business::EMAIL ); ?></a><br>
				<?php echo esc_html( Business::hours_label() ); ?>
			</p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->
