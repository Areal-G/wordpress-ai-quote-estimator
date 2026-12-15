<?php
/**
 * Title: Home: promises
 * Slug: alder-finch/home-trust
 * Categories: alder-finch
 * Description: Four promises in a white band under the hero.
 * Inserter: no
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

use AlderFinch\Theme\Business;
use AlderFinch\Theme\Markup;

defined( 'ABSPATH' ) || exit;
?>
<!-- wp:group {"tagName":"section","align":"full","className":"af-band af-trust","layout":{"type":"constrained","contentSize":"1200px"}} -->
<section class="wp-block-group alignfull af-band af-trust">
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment with JSON-encoded attributes.
	echo Markup::block(
		'alder-finch/trust-strip',
		array(
			'items' => array(
				array(
					'icon'  => 'calendar',
					'title' => __( 'One fixed price', 'alder-finch' ),
					'text'  => __( 'Agreed before work starts', 'alder-finch' ),
				),
				array(
					'icon'  => 'shield',
					'title' => __( '10-year workmanship warranty', 'alder-finch' ),
					'text'  => __( 'In writing, transferable', 'alder-finch' ),
				),
				array(
					'icon'  => 'person',
					'title' => __( 'One project lead', 'alder-finch' ),
					'text'  => __( 'Same person, first visit to final walk-through', 'alder-finch' ),
				),
				array(
					'icon'  => 'building',
					'title' => Business::license_label(),
					'text'  => __( 'Washington general contractor', 'alder-finch' ),
				),
			),
		)
	);
	// phpcs:enable
	?>
</section>
<!-- /wp:group -->
