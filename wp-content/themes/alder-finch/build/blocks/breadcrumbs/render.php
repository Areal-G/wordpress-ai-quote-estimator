<?php
/**
 * Breadcrumbs: the path from the home page to the current page.
 *
 * Nothing is shown on the home page, where the trail would be a single link to itself.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Breadcrumbs;

defined( 'ABSPATH' ) || exit;

$alder_finch_trail = Breadcrumbs::trail();
if ( count( $alder_finch_trail ) < 2 ) {
	return;
}

$alder_finch_last = count( $alder_finch_trail ) - 1;
?>
<nav <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'aria-label' => __( 'Breadcrumb', 'alder-finch' ) ) ) ); ?>>
	<ol class="wp-block-alder-finch-breadcrumbs__list">
		<?php foreach ( $alder_finch_trail as $alder_finch_index => $alder_finch_crumb ) : ?>
			<li class="wp-block-alder-finch-breadcrumbs__crumb">
				<?php if ( $alder_finch_index === $alder_finch_last ) : ?>
					<span aria-current="page"><?php echo esc_html( $alder_finch_crumb['name'] ); ?></span>
				<?php elseif ( '' === $alder_finch_crumb['url'] ) : ?>
					<span><?php echo esc_html( $alder_finch_crumb['name'] ); ?></span>
				<?php else : ?>
					<a href="<?php echo esc_url( $alder_finch_crumb['url'] ); ?>"><?php echo esc_html( $alder_finch_crumb['name'] ); ?></a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
</nav>
