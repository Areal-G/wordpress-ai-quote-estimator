<?php
/**
 * Process steps: a numbered list, or a timeline with a label beside each step.
 *
 * @package AlderFinch
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$alder_finch_layout = 'timeline' === ( $attributes['layout'] ?? '' ) ? 'timeline' : 'numbered';
$alder_finch_steps  = array_values(
	array_filter(
		is_array( $attributes['steps'] ?? null ) ? $attributes['steps'] : array(),
		static fn( $step ): bool => is_array( $step ) && '' !== trim( wp_strip_all_tags( (string) ( $step['title'] ?? '' ) ) )
	)
);

if ( array() === $alder_finch_steps ) {
	return;
}

$alder_finch_wrapper = get_block_wrapper_attributes( array( 'class' => 'wp-block-alder-finch-process-steps--' . $alder_finch_layout ) );
?>
<div <?php echo wp_kses_data( $alder_finch_wrapper ); ?>>
	<ol class="wp-block-alder-finch-process-steps__list">
		<?php foreach ( $alder_finch_steps as $alder_finch_index => $alder_finch_step ) : ?>
			<li class="wp-block-alder-finch-process-steps__step">
				<?php if ( 'numbered' === $alder_finch_layout ) : ?>
					<span class="wp-block-alder-finch-process-steps__number" aria-hidden="true"><?php echo esc_html( (string) ( $alder_finch_index + 1 ) ); ?></span>
				<?php else : ?>
					<span class="wp-block-alder-finch-process-steps__label"><?php echo esc_html( wp_strip_all_tags( (string) ( $alder_finch_step['label'] ?? '' ) ) ); ?></span>
				<?php endif; ?>
				<p class="wp-block-alder-finch-process-steps__body">
					<strong><?php echo esc_html( wp_strip_all_tags( (string) $alder_finch_step['title'] ) ); ?></strong>
					<?php echo esc_html( wp_strip_all_tags( (string) ( $alder_finch_step['text'] ?? '' ) ) ); ?>
				</p>
			</li>
		<?php endforeach; ?>
	</ol>
</div>
