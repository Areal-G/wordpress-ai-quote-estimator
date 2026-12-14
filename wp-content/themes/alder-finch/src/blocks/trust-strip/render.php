<?php
/**
 * Trust strip: a row of short promises.
 *
 * @package AlderFinch
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use AlderFinch\Theme\Icons;

defined( 'ABSPATH' ) || exit;

$alder_finch_items = array_filter(
	is_array( $attributes['items'] ?? null ) ? $attributes['items'] : array(),
	static fn( $item ): bool => is_array( $item ) && '' !== trim( wp_strip_all_tags( (string) ( $item['title'] ?? '' ) ) )
);

if ( array() === $alder_finch_items ) {
	return;
}
?>
<div <?php echo wp_kses_data( get_block_wrapper_attributes() ); ?>>
	<ul class="wp-block-alder-finch-trust-strip__list">
		<?php foreach ( $alder_finch_items as $alder_finch_item ) : ?>
			<li class="wp-block-alder-finch-trust-strip__item">
				<?php echo wp_kses( Icons::svg( (string) ( $alder_finch_item['icon'] ?? '' ) ), Icons::allowed_html() ); ?>
				<span>
					<strong class="wp-block-alder-finch-trust-strip__title"><?php echo esc_html( wp_strip_all_tags( (string) $alder_finch_item['title'] ) ); ?></strong>
					<?php if ( '' !== trim( (string) ( $alder_finch_item['text'] ?? '' ) ) ) : ?>
						<span class="wp-block-alder-finch-trust-strip__text"><?php echo esc_html( wp_strip_all_tags( (string) $alder_finch_item['text'] ) ); ?></span>
					<?php endif; ?>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
