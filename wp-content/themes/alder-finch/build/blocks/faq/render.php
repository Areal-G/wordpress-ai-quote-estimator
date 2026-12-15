<?php
/**
 * Questions and answers as native disclosure widgets, with FAQPage structured data.
 *
 * <details> and <summary> give keyboard and screen reader support without a script. The structured data
 * holds exactly the questions shown, so search engines never see an answer visitors cannot.
 *
 * @package AlderFinch
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types=1 );

use AlderFinch\Theme\Faq_Schema;
use AlderFinch\Theme\Structured_Data;
use AlderFinch\Theme\Text;

defined( 'ABSPATH' ) || exit;

$alder_finch_items = Faq_Schema::valid_items( is_array( $attributes['items'] ?? null ) ? $attributes['items'] : array() );
if ( array() === $alder_finch_items ) {
	return;
}

$alder_finch_open_first = true === ( $attributes['openFirst'] ?? true );
$alder_finch_schema     = wp_json_encode( Faq_Schema::build( $alder_finch_items ), Structured_Data::JSON_FLAGS );
?>
<div <?php echo wp_kses_data( get_block_wrapper_attributes() ); ?>>
	<?php foreach ( $alder_finch_items as $alder_finch_index => $alder_finch_item ) : ?>
		<details class="wp-block-alder-finch-faq__item"<?php echo ( $alder_finch_open_first && 0 === $alder_finch_index ) ? ' open' : ''; ?>>
			<summary class="wp-block-alder-finch-faq__question"><?php echo esc_html( Text::plain( $alder_finch_item['question'] ) ); ?></summary>
			<div class="wp-block-alder-finch-faq__answer"><?php echo wp_kses_post( wpautop( $alder_finch_item['answer'] ) ); ?></div>
		</details>
	<?php endforeach; ?>
	<?php if ( false !== $alder_finch_schema ) : ?>
		<script type="application/ld+json"><?php echo $alder_finch_schema; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG, safe inside a script element. ?></script>
	<?php endif; ?>
</div>
