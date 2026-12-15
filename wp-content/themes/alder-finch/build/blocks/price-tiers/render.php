<?php
/**
 * Price tiers: levels of work for one service, with a price range each.
 *
 * Tiers::for_block() decides which tiers show and what they cost, the same rule the Service structured data
 * uses. A block linked to a project type shows the price book's prices.
 *
 * @package AlderFinch
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use AlderFinch\Theme\Icons;
use AlderFinch\Theme\Money;
use AlderFinch\Theme\Tiers;

defined( 'ABSPATH' ) || exit;

$alder_finch_tiers = Tiers::for_block( $attributes );

if ( array() === $alder_finch_tiers ) {
	return;
}

$alder_finch_badge = trim( (string) ( $attributes['badge'] ?? '' ) );
if ( '' === $alder_finch_badge ) {
	$alder_finch_badge = __( 'Most asked for', 'alder-finch' );
}
?>
<div <?php echo wp_kses_data( get_block_wrapper_attributes( array( 'class' => 'has-' . count( $alder_finch_tiers ) . '-tiers' ) ) ); ?>>
	<?php foreach ( $alder_finch_tiers as $alder_finch_tier ) : ?>
		<article class="wp-block-alder-finch-price-tiers__tier<?php echo $alder_finch_tier['featured'] ? ' is-featured' : ''; ?>">
			<?php if ( $alder_finch_tier['featured'] ) : ?>
				<p class="wp-block-alder-finch-price-tiers__badge"><?php echo esc_html( $alder_finch_badge ); ?></p>
			<?php endif; ?>
			<h3 class="wp-block-alder-finch-price-tiers__name"><?php echo esc_html( $alder_finch_tier['name'] ); ?></h3>
			<p class="wp-block-alder-finch-price-tiers__price"><?php echo esc_html( Money::short_range( $alder_finch_tier['low'], $alder_finch_tier['high'] ) ); ?></p>
			<?php if ( '' !== $alder_finch_tier['summary'] ) : ?>
				<p class="wp-block-alder-finch-price-tiers__summary"><?php echo esc_html( $alder_finch_tier['summary'] ); ?></p>
			<?php endif; ?>
			<?php if ( array() !== $alder_finch_tier['features'] ) : ?>
				<ul class="wp-block-alder-finch-price-tiers__features">
					<?php foreach ( $alder_finch_tier['features'] as $alder_finch_feature ) : ?>
						<li><?php echo wp_kses( Icons::svg( 'check', 16 ), Icons::allowed_html() ); ?><?php echo esc_html( $alder_finch_feature ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( '' !== $alder_finch_tier['duration'] ) : ?>
				<p class="wp-block-alder-finch-price-tiers__duration"><?php echo esc_html( $alder_finch_tier['duration'] ); ?></p>
			<?php endif; ?>
		</article>
	<?php endforeach; ?>
</div>
