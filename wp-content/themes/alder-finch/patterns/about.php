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
	<!-- wp:group {"className":"af-split af-split--half","layout":{"type":"default"}} -->
	<div class="wp-block-group af-split af-split--half">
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
			<h2 class="wp-block-heading"><?php esc_html_e( 'One person from first visit to final walk-through', 'alder-finch' ); ?></h2>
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
						Business::project_lead()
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
	<!-- wp:group {"className":"af-panel af-split af-split--half af-split--top","layout":{"type":"default"}} -->
	<div class="wp-block-group af-panel af-split af-split--half af-split--top">
		<!-- wp:group {"className":"af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-stack">
			<!-- wp:paragraph {"className":"af-eyebrow"} -->
			<p class="af-eyebrow"><?php esc_html_e( 'Free site visit', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:heading -->
			<h2 class="wp-block-heading"><?php esc_html_e( 'Book your free site visit', 'alder-finch' ); ?></h2>
			<!-- /wp:heading -->
			<!-- wp:paragraph -->
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: name of the project lead. */
						__( '%s comes to your home for about an hour. It is free, and there is no obligation to go ahead. You get one fixed price in writing within a week.', 'alder-finch' ),
						Business::project_lead()
					)
				);
				?>
			</p>
			<!-- /wp:paragraph -->
			<!-- wp:heading {"level":3,"fontSize":"medium"} -->
			<h3 class="wp-block-heading has-medium-font-size"><?php esc_html_e( 'What the visit covers', 'alder-finch' ); ?></h3>
			<!-- /wp:heading -->
			<!-- wp:list {"className":"af-checks"} -->
			<ul class="wp-block-list af-checks">
				<!-- wp:list-item -->
				<li><?php esc_html_e( 'Measuring the rooms and taking photos', 'alder-finch' ); ?></li>
				<!-- /wp:list-item -->
				<!-- wp:list-item -->
				<li><?php esc_html_e( 'Checking what an online estimate cannot see: wiring, plumbing, venting and what is behind the walls', 'alder-finch' ); ?></li>
				<!-- /wp:list-item -->
				<!-- wp:list-item -->
				<li><?php esc_html_e( 'Talking through finishes, the schedule and living at home during the work', 'alder-finch' ); ?></li>
				<!-- /wp:list-item -->
			</ul>
			<!-- /wp:list -->
		</div>
		<!-- /wp:group -->
		<!-- wp:group {"className":"af-visit-book af-stack","layout":{"type":"default"}} -->
		<div class="wp-block-group af-visit-book af-stack">
			<!-- wp:heading {"level":3,"fontSize":"medium"} -->
			<h3 class="wp-block-heading has-medium-font-size"><?php esc_html_e( 'Call or email to pick a day', 'alder-finch' ); ?></h3>
			<!-- /wp:heading -->
			<!-- wp:paragraph -->
			<p><?php esc_html_e( 'Have your estimate reference (AF-…) handy. It is in the email we sent you, and it lets us bring your estimate to the visit.', 'alder-finch' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:buttons -->
			<div class="wp-block-buttons">
				<!-- wp:button -->
				<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( Business::phone_href() ); ?>">
					<?php
					/* translators: %s: phone number. */
					echo esc_html( sprintf( __( 'Call %s', 'alder-finch' ), Business::phone() ) );
					?>
				</a></div>
				<!-- /wp:button -->
				<!-- wp:button {"className":"is-style-outline"} -->
				<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( 'mailto:' . Business::email() . '?subject=' . rawurlencode( __( 'Site visit', 'alder-finch' ) ) ); ?>"><?php esc_html_e( 'Email us', 'alder-finch' ); ?></a></div>
				<!-- /wp:button -->
			</div>
			<!-- /wp:buttons -->
			<!-- wp:paragraph {"className":"af-muted"} -->
			<p class="af-muted">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: opening hours, for example "Mon–Fri 8 am–5 pm". 2: email address. */
						__( 'Phones are answered %1$s. Visits are usually within 5 working days, and early evenings are possible. Email %2$s any time.', 'alder-finch' ),
						Business::hours_label(),
						Business::email()
					)
				);
				?>
			</p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph {"className":"af-muted"} -->
			<p class="af-muted"><?php esc_html_e( 'No estimate yet?', 'alder-finch' ); ?> <a href="<?php echo esc_url( Business::estimate_url() ); ?>"><?php esc_html_e( 'Get a price range first', 'alder-finch' ); ?></a></p>
			<!-- /wp:paragraph -->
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
			<p><?php echo esc_html( implode( ', ', Business::areas_served() ) ); ?>.</p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph -->
			<p>
				<?php echo esc_html( Business::address_line() ); ?><br>
				<a href="<?php echo esc_url( Business::phone_href() ); ?>"><?php echo esc_html( Business::phone() ); ?></a> ·
				<a href="<?php echo esc_url( 'mailto:' . Business::email() ); ?>"><?php echo esc_html( Business::email() ); ?></a><br>
				<?php echo esc_html( Business::hours_label() ); ?>
			</p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
	</div>
	<!-- /wp:group -->
</section>
<!-- /wp:group -->
