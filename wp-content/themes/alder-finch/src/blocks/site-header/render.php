<?php
/**
 * Site header.
 *
 * Full: a dark strip with the facts people check (area, license, hours, phone), then the bar with the logo,
 * the main menu and the estimate button. Services is a real button that opens a panel of service cards; on
 * phones a menu button opens a panel with every link. view.js adds the keyboard, hover and scroll behavior;
 * without it the Services panel still opens on hover and focus.
 *
 * Focused: only the logo and the phone number, for the estimate page.
 *
 * @package AlderFinch
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use AlderFinch\Theme\Business;
use AlderFinch\Theme\Icons;
use AlderFinch\Theme\Images;
use AlderFinch\Theme\Navigation;
use AlderFinch\Theme\Services;

defined( 'ABSPATH' ) || exit;

$alder_finch_icons    = Icons::allowed_html();
$alder_finch_home     = home_url( '/' );
$alder_finch_estimate = Business::estimate_url();

if ( 'focused' === ( $attributes['variant'] ?? 'full' ) ) :
	?>
	<header <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'af-header af-header--focused' ) ) ); ?>>
		<div class="af-header__bar">
			<div class="af-header__inner af-header__bar-inner">
				<a class="af-header__logo" href="<?php echo esc_url( $alder_finch_home ); ?>" rel="home">
					<?php echo wp_kses( Icons::svg( 'logo', 30, 'af-mark' ), $alder_finch_icons ); ?>
					<span class="af-header__wordmark"><?php echo esc_html( Business::short_name() ); ?></span>
				</a>
				<p class="af-header__talk">
					<span class="af-header__talk-text"><?php esc_html_e( 'Rather talk?', 'alder-finch' ); ?></span>
					<a class="af-header__talk-call" href="<?php echo esc_url( Business::phone_href() ); ?>">
						<?php echo wp_kses( Icons::svg( 'phone', 18 ), $alder_finch_icons ); ?>
						<span class="af-header__talk-number">
							<span class="screen-reader-text"><?php esc_html_e( 'Call', 'alder-finch' ); ?></span>
							<?php echo esc_html( Business::phone() ); ?>
						</span>
					</a>
				</p>
			</div>
		</div>
	</header>
	<?php
	return;
endif;

$alder_finch_services     = Services::all();
$alder_finch_service_page = Navigation::is_service_page();
?>
<header <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'af-header' ) ) ); ?> data-af-header>
	<div class="af-header__strip" data-af-strip>
		<div class="af-header__inner af-header__strip-inner">
			<p class="af-header__area">
				<?php echo wp_kses( Icons::svg( 'pin', 14 ), $alder_finch_icons ); ?>
				<?php echo esc_html( Business::area_label() ); ?>
			</p>
			<ul class="af-header__facts">
				<li><?php echo esc_html( Business::license_label() ); ?></li>
				<li><?php echo esc_html( Business::hours_label() ); ?></li>
				<li>
					<a class="af-header__strip-phone" href="<?php echo esc_url( Business::phone_href() ); ?>">
						<?php echo wp_kses( Icons::svg( 'phone', 15 ), $alder_finch_icons ); ?>
						<?php echo esc_html( Business::phone() ); ?>
					</a>
				</li>
			</ul>
		</div>
	</div>

	<div class="af-header__bar">
		<div class="af-header__inner af-header__bar-inner">
			<a class="af-header__logo" href="<?php echo esc_url( $alder_finch_home ); ?>" rel="home">
				<?php echo wp_kses( Icons::svg( 'logo', 40, 'af-mark' ), $alder_finch_icons ); ?>
				<span class="af-header__wordmark">
					<?php echo esc_html( Business::short_name() ); ?>
					<span class="af-header__tagline"><?php esc_html_e( 'Renovation', 'alder-finch' ); ?></span>
				</span>
			</a>

			<nav class="af-header__nav" aria-label="<?php esc_attr_e( 'Main', 'alder-finch' ); ?>">
				<ul class="af-header__menu">
					<li class="af-header__services" data-af-services>
						<button type="button" class="af-header__link"<?php echo $alder_finch_service_page ? ' aria-current="true"' : ''; ?> aria-expanded="false" aria-controls="af-services-panel" data-af-services-toggle>
							<?php esc_html_e( 'Services', 'alder-finch' ); ?>
							<?php echo wp_kses( Icons::svg( 'chevron', 12 ), $alder_finch_icons ); ?>
						</button>
						<div class="af-header__mega" id="af-services-panel" data-af-services-panel>
							<div class="af-header__inner af-header__mega-inner">
								<ul class="af-header__cards">
									<?php foreach ( $alder_finch_services as $alder_finch_service ) : ?>
										<li class="af-header__card">
											<?php
											echo wp_kses(
												Images::tag(
													$alder_finch_service['image'],
													'',
													array(
														'sizes' => '(min-width: 1280px) 280px, 22vw',
														'class' => 'af-header__card-image',
													)
												),
												array( 'img' => array_fill_keys( array( 'src', 'srcset', 'sizes', 'width', 'height', 'alt', 'class', 'loading', 'decoding' ), true ) )
											);
											?>
											<a class="af-header__card-link" href="<?php echo esc_url( home_url( $alder_finch_service['path'] ) ); ?>"<?php echo Navigation::current_attribute( $alder_finch_service['path'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed attribute string. ?>><?php echo esc_html( $alder_finch_service['title'] ); ?></a>
											<span class="af-header__card-text"><?php echo esc_html( $alder_finch_service['menu_text'] ); ?></span>
											<span class="af-header__card-price"><?php echo esc_html( Services::menu_price( $alder_finch_service ) . ' · ' . $alder_finch_service['time'] ); ?></span>
										</li>
									<?php endforeach; ?>
								</ul>
								<div class="af-header__promo">
									<p class="af-header__promo-title"><?php esc_html_e( 'Not sure what it will cost?', 'alder-finch' ); ?></p>
									<p class="af-header__promo-text"><?php esc_html_e( 'Describe the job and see a price range, line by line, in about a minute.', 'alder-finch' ); ?></p>
									<a class="af-header__promo-link" href="<?php echo esc_url( $alder_finch_estimate ); ?>">
										<?php esc_html_e( 'Get a price range', 'alder-finch' ); ?>
										<?php echo wp_kses( Icons::svg( 'arrow', 16 ), $alder_finch_icons ); ?>
									</a>
									<ul class="af-header__promo-more">
										<li><a href="<?php echo esc_url( home_url( '/prices/#how-pricing-works' ) ); ?>"><?php esc_html_e( 'How pricing works', 'alder-finch' ); ?></a></li>
										<li><a href="<?php echo esc_url( home_url( '/prices/#warranty' ) ); ?>"><?php esc_html_e( 'Our 10-year warranty', 'alder-finch' ); ?></a></li>
									</ul>
								</div>
							</div>
						</div>
					</li>
					<?php foreach ( Navigation::pages() as $alder_finch_page ) : ?>
						<li>
							<a class="af-header__link" href="<?php echo esc_url( home_url( $alder_finch_page['path'] ) ); ?>"<?php echo Navigation::current_attribute( $alder_finch_page['path'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed attribute string. ?>><?php echo esc_html( $alder_finch_page['title'] ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>

			<div class="af-header__actions">
				<a class="af-header__call" href="<?php echo esc_url( Business::phone_href() ); ?>">
					<?php echo wp_kses( Icons::svg( 'phone', 16 ), $alder_finch_icons ); ?>
					<span class="screen-reader-text">
						<?php
						/* translators: %s: phone number. */
						echo esc_html( sprintf( __( 'Call %s', 'alder-finch' ), Business::phone() ) );
						?>
					</span>
				</a>
				<a class="wp-element-button af-header__cta" href="<?php echo esc_url( $alder_finch_estimate ); ?>">
					<?php esc_html_e( 'Get an estimate', 'alder-finch' ); ?>
					<?php echo wp_kses( Icons::svg( 'arrow', 16 ), $alder_finch_icons ); ?>
				</a>
				<a class="wp-element-button af-header__cta-short" href="<?php echo esc_url( $alder_finch_estimate ); ?>"><?php esc_html_e( 'Estimate', 'alder-finch' ); ?></a>
				<button type="button" class="af-header__toggle" aria-expanded="false" aria-controls="af-phone-menu" data-af-menu-toggle>
					<?php echo wp_kses( Icons::svg( 'menu', 22, 'af-header__toggle-open' ), $alder_finch_icons ); ?>
					<?php echo wp_kses( Icons::svg( 'close', 22, 'af-header__toggle-close' ), $alder_finch_icons ); ?>
					<span class="screen-reader-text af-header__toggle-open"><?php esc_html_e( 'Open menu', 'alder-finch' ); ?></span>
					<span class="screen-reader-text af-header__toggle-close"><?php esc_html_e( 'Close menu', 'alder-finch' ); ?></span>
				</button>
			</div>
		</div>
	</div>

	<div class="af-header__panel" id="af-phone-menu" hidden data-af-menu-panel>
		<nav class="af-header__panel-nav" aria-label="<?php esc_attr_e( 'Main', 'alder-finch' ); ?>">
			<p class="af-header__panel-label" id="af-phone-menu-services"><?php esc_html_e( 'Services', 'alder-finch' ); ?></p>
			<ul class="af-header__panel-services" aria-labelledby="af-phone-menu-services">
				<?php foreach ( $alder_finch_services as $alder_finch_service ) : ?>
					<li>
						<a href="<?php echo esc_url( home_url( $alder_finch_service['path'] ) ); ?>"<?php echo Navigation::current_attribute( $alder_finch_service['path'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed attribute string. ?>>
							<span class="af-header__panel-service"><?php echo esc_html( $alder_finch_service['title'] ); ?></span>
							<span class="af-header__panel-price"><?php echo esc_html( Services::menu_price( $alder_finch_service ) ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
			<ul class="af-header__panel-pages">
				<?php foreach ( Navigation::pages() as $alder_finch_page ) : ?>
					<li>
						<a href="<?php echo esc_url( home_url( $alder_finch_page['path'] ) ); ?>"<?php echo Navigation::current_attribute( $alder_finch_page['path'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed attribute string. ?>><?php echo esc_html( $alder_finch_page['title'] ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		</nav>
		<div class="af-header__panel-actions">
			<a class="wp-element-button" href="<?php echo esc_url( $alder_finch_estimate ); ?>">
				<?php esc_html_e( 'Get an estimate', 'alder-finch' ); ?>
				<?php echo wp_kses( Icons::svg( 'arrow', 16 ), $alder_finch_icons ); ?>
			</a>
			<a class="wp-element-button af-header__panel-call" href="<?php echo esc_url( Business::phone_href() ); ?>">
				<?php echo wp_kses( Icons::svg( 'phone', 16 ), $alder_finch_icons ); ?>
				<?php
				/* translators: %s: phone number. */
				echo esc_html( sprintf( __( 'Call %s', 'alder-finch' ), Business::phone() ) );
				?>
			</a>
			<p class="af-header__panel-note"><?php echo esc_html( Business::hours_label() . ' · ' . Business::license_label() ); ?></p>
		</div>
	</div>
</header>
