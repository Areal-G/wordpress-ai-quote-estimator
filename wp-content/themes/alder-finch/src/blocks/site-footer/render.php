<?php
/**
 * Site footer: who we are, how to reach us, and the main links. Contact details come from the Business class,
 * so the footer, header and structured data always agree.
 *
 * @package AlderFinch
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use AlderFinch\Theme\Business;
use AlderFinch\Theme\Services;

defined( 'ABSPATH' ) || exit;

$alder_finch_slim     = 'slim' === ( $attributes['variant'] ?? 'full' );
$alder_finch_services = Services::all();
$alder_finch_columns  = array(
	array(
		'title' => __( 'Services', 'alder-finch' ),
		'links' => array(
			array( __( 'Kitchens', 'alder-finch' ), $alder_finch_services[0]['path'] ),
			array( __( 'Bathrooms', 'alder-finch' ), $alder_finch_services[1]['path'] ),
			array( __( 'Whole-home', 'alder-finch' ), $alder_finch_services[2]['path'] ),
		),
	),
	array(
		'title' => __( 'Company', 'alder-finch' ),
		'links' => array(
			array( __( 'Our work', 'alder-finch' ), '/our-work/' ),
			array( __( 'About', 'alder-finch' ), '/about/' ),
			array( __( 'Free site visit', 'alder-finch' ), Business::VISIT_PATH ),
		),
	),
	array(
		'title' => __( 'Help', 'alder-finch' ),
		'links' => array(
			array( __( 'Prices', 'alder-finch' ), '/prices/' ),
			array( __( 'Warranty', 'alder-finch' ), '/prices/#warranty' ),
			array( __( 'Privacy', 'alder-finch' ), '/privacy-policy/' ),
		),
	),
);
$alder_finch_base     = sprintf(
	/* translators: 1: year, 2: company name. */
	__( '© %1$s %2$s · a demo site', 'alder-finch' ),
	'2026',
	Business::NAME
);
?>
<footer <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'af-footer' . ( $alder_finch_slim ? ' af-footer--slim' : '' ) ) ) ); ?>>
	<div class="af-footer__inner">
		<?php if ( ! $alder_finch_slim ) : ?>
			<div class="af-footer__columns">
				<div class="af-footer__about">
					<p class="af-footer__name"><?php echo esc_html( Business::NAME ); ?></p>
					<address>
						<?php echo esc_html( Business::address_line() ); ?><br>
						<a href="<?php echo esc_url( Business::phone_href() ); ?>"><?php echo esc_html( Business::PHONE ); ?></a>
						·
						<a href="<?php echo esc_url( 'mailto:' . Business::EMAIL ); ?>"><?php echo esc_html( Business::EMAIL ); ?></a><br>
						<?php echo esc_html( Business::hours_label() ); ?>
					</address>
				</div>
				<?php foreach ( $alder_finch_columns as $alder_finch_column ) : ?>
					<nav class="af-footer__nav" aria-label="<?php echo esc_attr( $alder_finch_column['title'] ); ?>">
						<h2><?php echo esc_html( $alder_finch_column['title'] ); ?></h2>
						<ul>
							<?php foreach ( $alder_finch_column['links'] as $alder_finch_link ) : ?>
								<li><a href="<?php echo esc_url( home_url( $alder_finch_link[1] ) ); ?>"><?php echo esc_html( $alder_finch_link[0] ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					</nav>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<div class="af-footer__base">
			<p><?php echo esc_html( $alder_finch_base ); ?></p>
			<?php if ( $alder_finch_slim ) : ?>
				<p><a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>"><?php esc_html_e( 'Privacy', 'alder-finch' ); ?></a></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Photos: Unsplash', 'alder-finch' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
</footer>
