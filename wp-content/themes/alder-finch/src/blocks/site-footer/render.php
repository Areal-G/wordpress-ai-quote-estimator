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
use AlderFinch\Theme\Navigation;

defined( 'ABSPATH' ) || exit;

$alder_finch_slim    = 'slim' === ( $attributes['variant'] ?? 'full' );
$alder_finch_columns = Navigation::footer_columns();
$alder_finch_base    = sprintf(
	/* translators: 1: year, 2: company name. */
	__( '© %1$s %2$s · a demo site', 'alder-finch' ),
	'2026',
	Business::name()
);
?>
<footer <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'af-footer' . ( $alder_finch_slim ? ' af-footer--slim' : '' ) ) ) ); ?>>
	<div class="af-footer__inner">
		<?php if ( ! $alder_finch_slim ) : ?>
			<div class="af-footer__columns">
				<div class="af-footer__about">
					<p class="af-footer__name"><?php echo esc_html( Business::name() ); ?></p>
					<address>
						<?php echo esc_html( Business::address_line() ); ?><br>
						<a href="<?php echo esc_url( Business::phone_href() ); ?>"><?php echo esc_html( Business::phone() ); ?></a>
						·
						<a href="<?php echo esc_url( 'mailto:' . Business::email() ); ?>"><?php echo esc_html( Business::email() ); ?></a><br>
						<?php echo esc_html( Business::hours_label() ); ?>
					</address>
				</div>
				<?php foreach ( $alder_finch_columns as $alder_finch_column ) : ?>
					<nav class="af-footer__nav" aria-label="<?php echo esc_attr( $alder_finch_column['title'] ); ?>">
						<h2><?php echo esc_html( $alder_finch_column['title'] ); ?></h2>
						<ul>
							<?php foreach ( $alder_finch_column['links'] as $alder_finch_link ) : ?>
								<li><a href="<?php echo esc_url( home_url( $alder_finch_link['path'] ) ); ?>"><?php echo esc_html( $alder_finch_link['title'] ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					</nav>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<div class="af-footer__base">
			<p><?php echo esc_html( $alder_finch_base ); ?></p>
			<?php if ( $alder_finch_slim ) : ?>
				<p><a href="<?php echo esc_url( home_url( Navigation::privacy_path() ) ); ?>"><?php esc_html_e( 'Privacy', 'alder-finch' ); ?></a></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Photos: Unsplash', 'alder-finch' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
</footer>
