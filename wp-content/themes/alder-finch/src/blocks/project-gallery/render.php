<?php
/**
 * Project gallery: finished projects with a sized, lazy-loaded photo each.
 *
 * A photo is either one of the theme's own (the "image" key, for example "rustic") or a Media Library
 * attachment (the "id"). Items without a photo or a title are left out.
 *
 * @package AlderFinch
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use AlderFinch\Theme\Images;

defined( 'ABSPATH' ) || exit;

$alder_finch_layout   = 'mosaic' === ( $attributes['layout'] ?? '' ) ? 'mosaic' : 'grid';
$alder_finch_priority = true === ( $attributes['priority'] ?? false );
$alder_finch_sizes    = 'mosaic' === $alder_finch_layout
	? '(min-width: 1280px) 300px, (min-width: 782px) 25vw, 100vw'
	: '(min-width: 1280px) 400px, (min-width: 782px) 33vw, 100vw';
$alder_finch_figures  = array();

foreach ( is_array( $attributes['items'] ?? null ) ? $attributes['items'] : array() as $alder_finch_item ) {
	if ( ! is_array( $alder_finch_item ) ) {
		continue;
	}

	$alder_finch_title = trim( (string) ( $alder_finch_item['title'] ?? '' ) );
	$alder_finch_alt   = trim( (string) ( $alder_finch_item['alt'] ?? '' ) );
	$alder_finch_wide  = 'mosaic' === $alder_finch_layout && true === ( $alder_finch_item['wide'] ?? false );
	$alder_finch_first = $alder_finch_priority && array() === $alder_finch_figures;
	$alder_finch_size  = $alder_finch_wide ? '(min-width: 1280px) 600px, (min-width: 782px) 50vw, 100vw' : $alder_finch_sizes;
	$alder_finch_image = '';

	if ( is_string( $alder_finch_item['image'] ?? null ) && '' !== $alder_finch_item['image'] ) {
		$alder_finch_image = Images::tag(
			$alder_finch_item['image'],
			$alder_finch_alt,
			array(
				'sizes'    => $alder_finch_size,
				'priority' => $alder_finch_first,
				'class'    => 'wp-block-alder-finch-project-gallery__image',
			)
		);
	} elseif ( is_int( $alder_finch_item['id'] ?? null ) && $alder_finch_item['id'] > 0 ) {
		$alder_finch_image = wp_get_attachment_image(
			$alder_finch_item['id'],
			'large',
			false,
			array(
				'class'         => 'wp-block-alder-finch-project-gallery__image',
				'alt'           => $alder_finch_alt,
				'sizes'         => $alder_finch_size,
				'loading'       => $alder_finch_first ? false : 'lazy',
				'fetchpriority' => $alder_finch_first ? 'high' : 'auto',
				'decoding'      => 'async',
			)
		);
	}

	if ( '' === $alder_finch_image || '' === $alder_finch_title ) {
		continue;
	}

	$alder_finch_figures[] = array(
		'image' => $alder_finch_image,
		'title' => $alder_finch_title,
		'meta'  => trim( (string) ( $alder_finch_item['meta'] ?? '' ) ),
		'wide'  => $alder_finch_wide,
	);
}

if ( array() === $alder_finch_figures ) {
	return;
}

$alder_finch_image_html = array(
	'img' => array_fill_keys( array( 'src', 'srcset', 'sizes', 'width', 'height', 'alt', 'class', 'loading', 'decoding', 'fetchpriority' ), true ),
);
?>
<div <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'wp-block-alder-finch-project-gallery--' . $alder_finch_layout ) ) ); ?>>
	<?php foreach ( $alder_finch_figures as $alder_finch_figure ) : ?>
		<figure class="wp-block-alder-finch-project-gallery__item<?php echo $alder_finch_figure['wide'] ? ' is-wide' : ''; ?>">
			<?php echo wp_kses( $alder_finch_figure['image'], $alder_finch_image_html ); ?>
			<figcaption class="wp-block-alder-finch-project-gallery__caption">
				<strong class="wp-block-alder-finch-project-gallery__title"><?php echo esc_html( $alder_finch_figure['title'] ); ?></strong>
				<?php if ( '' !== $alder_finch_figure['meta'] ) : ?>
					<span class="wp-block-alder-finch-project-gallery__meta"><?php echo esc_html( $alder_finch_figure['meta'] ); ?></span>
				<?php endif; ?>
			</figcaption>
		</figure>
	<?php endforeach; ?>
</div>
