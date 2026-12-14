/**
 * WordPress dependencies
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Button,
	PanelBody,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import Icon from '../../shared/icon';
import ItemActions from '../../shared/item-actions';
import { formatShortRange } from '../../shared/money';
import { moveItem, updateItem, withoutItem } from '../../shared/items';

export const MAX_TIERS = 4;

const NEW_TIER = {
	name: '',
	low: 0,
	high: 0,
	summary: '',
	features: [],
	duration: '',
	featured: false,
};

/**
 * Whole dollars from a text field; anything that is not a whole number reads as 0.
 *
 * @param {string} value Field value.
 * @return {number} Whole dollars.
 */
export function toDollars(value) {
	const number = Number.parseInt(String(value).replace(/[^\d]/g, ''), 10);
	return Number.isFinite(number) ? number : 0;
}

/**
 * Whether a tier will show on the site: the same rule as AlderFinch\Theme\Tiers::valid() in PHP.
 *
 * @param {Object} tier A tier.
 * @return {boolean} Whether it shows.
 */
export function isShown(tier) {
	return (
		tier.name.trim() !== '' &&
		Number.isInteger(tier.low) &&
		Number.isInteger(tier.high) &&
		tier.low > 0 &&
		tier.high >= tier.low
	);
}

/**
 * The list with one tier marked as featured, or none when the marked one is switched off.
 *
 * @param {Object[]} tiers    The tiers.
 * @param {number}   index    Position of the tier switched.
 * @param {boolean}  featured Whether it is now featured.
 * @return {Object[]} The new list.
 */
export function setFeatured(tiers, index, featured) {
	return tiers.map((tier, position) => ({
		...tier,
		featured: featured && position === index,
	}));
}

/**
 * Editor for the price tiers. Prices and text are edited in the sidebar; the canvas shows the tiers as visitors see them.
 *
 * @param {Object}                    props
 * @param {Object}                    props.attributes    Block attributes.
 * @param {(changes: Object) => void} props.setAttributes Attribute setter.
 * @return {Element} The editor.
 */
export default function Edit({ attributes, setAttributes }) {
	const { service, badge, tiers } = attributes;
	const shown = tiers.filter(isShown);
	const blockProps = useBlockProps({
		className: `has-${shown.length}-tiers`,
	});
	const setTiers = (next) => setAttributes({ tiers: next });
	const change = (index, changes) =>
		setTiers(updateItem(tiers, index, changes));
	const nameOf = (tier, index) =>
		tier.name ||
		/* translators: %d: position of the tier. */
		sprintf(__('Tier %d', 'alder-finch'), index + 1);

	return (
		<>
			<InspectorControls>
				<PanelBody title={__('Service', 'alder-finch')}>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={__('Service name', 'alder-finch')}
						help={__(
							'Search engines list the tiers as prices for this service.',
							'alder-finch'
						)}
						value={service}
						onChange={(value) => setAttributes({ service: value })}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={__('Badge on the featured tier', 'alder-finch')}
						placeholder={__('Most asked for', 'alder-finch')}
						value={badge}
						onChange={(value) => setAttributes({ badge: value })}
					/>
				</PanelBody>
				{tiers.map((tier, index) => (
					<PanelBody
						key={index}
						title={nameOf(tier, index)}
						initialOpen={false}
					>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={__('Name', 'alder-finch')}
							value={tier.name}
							onChange={(name) => change(index, { name })}
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={__('From (whole dollars)', 'alder-finch')}
							inputMode="numeric"
							value={String(tier.low)}
							onChange={(value) =>
								change(index, { low: toDollars(value) })
							}
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={__('To (whole dollars)', 'alder-finch')}
							inputMode="numeric"
							value={String(tier.high)}
							onChange={(value) =>
								change(index, { high: toDollars(value) })
							}
						/>
						<TextareaControl
							__nextHasNoMarginBottom
							label={__('What it means', 'alder-finch')}
							value={tier.summary}
							onChange={(summary) => change(index, { summary })}
						/>
						<TextareaControl
							__nextHasNoMarginBottom
							label={__('Included', 'alder-finch')}
							help={__('One item per line.', 'alder-finch')}
							value={tier.features.join('\n')}
							onChange={(value) =>
								change(index, { features: value.split('\n') })
							}
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={__('Time on site', 'alder-finch')}
							value={tier.duration}
							onChange={(duration) => change(index, { duration })}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={__('Featured', 'alder-finch')}
							checked={tier.featured}
							onChange={(featured) =>
								setTiers(setFeatured(tiers, index, featured))
							}
						/>
						<ItemActions
							index={index}
							count={tiers.length}
							label={nameOf(tier, index)}
							onMove={(to) =>
								setTiers(moveItem(tiers, index, to))
							}
							onDelete={() => setTiers(withoutItem(tiers, index))}
						/>
					</PanelBody>
				))}
				{tiers.length < MAX_TIERS && (
					<PanelBody>
						<Button
							variant="secondary"
							onClick={() =>
								setTiers([...tiers, { ...NEW_TIER }])
							}
						>
							{__('Add a tier', 'alder-finch')}
						</Button>
					</PanelBody>
				)}
			</InspectorControls>
			<div {...blockProps}>
				{shown.length === 0 && (
					<p className="wp-block-alder-finch-price-tiers__empty">
						{__(
							'Add a tier with a name and a price range in the sidebar.',
							'alder-finch'
						)}
					</p>
				)}
				{shown.map((tier, index) => (
					<article
						key={index}
						className={`wp-block-alder-finch-price-tiers__tier${
							tier.featured ? ' is-featured' : ''
						}`}
					>
						{tier.featured && (
							<p className="wp-block-alder-finch-price-tiers__badge">
								{badge || __('Most asked for', 'alder-finch')}
							</p>
						)}
						<h3 className="wp-block-alder-finch-price-tiers__name">
							{tier.name}
						</h3>
						<p className="wp-block-alder-finch-price-tiers__price">
							{formatShortRange(tier.low, tier.high)}
						</p>
						{tier.summary && (
							<p className="wp-block-alder-finch-price-tiers__summary">
								{tier.summary}
							</p>
						)}
						<ul className="wp-block-alder-finch-price-tiers__features">
							{tier.features
								.filter((feature) => feature.trim() !== '')
								.map((feature) => (
									<li key={feature}>
										<Icon name="check" size={16} />
										{feature}
									</li>
								))}
						</ul>
						{tier.duration && (
							<p className="wp-block-alder-finch-price-tiers__duration">
								{tier.duration}
							</p>
						)}
					</article>
				))}
			</div>
		</>
	);
}
