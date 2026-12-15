/**
 * WordPress dependencies
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Button,
	PanelBody,
	SelectControl,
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
import { updateItem } from '../../shared/items';
import useItemList from '../../shared/use-item-list';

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
 * The services whose prices a block can follow, keyed by price-book project type, as the theme prints them for
 * the editor: { kitchen: { title, prices: [ { low, high } ] } }.
 *
 * @return {Object} Services by project type.
 */
export function linkedServices() {
	return window.alderFinchTierPrices ?? {};
}

/**
 * The tiers with the linked service's prices put in, by position, the way AlderFinch\Theme\Tiers::for_block()
 * does it in PHP. A tier the price book has no price for gets none, so it is not shown.
 *
 * @param {Object[]}    tiers   The block's tiers.
 * @param {Object|null} service The linked service, or null.
 * @return {Object[]} The tiers with their prices.
 */
export function withLinkedPrices(tiers, service) {
	if (!service) {
		return tiers;
	}
	return tiers.map((tier, index) => ({
		...tier,
		low: service.prices[index]?.low ?? 0,
		high: service.prices[index]?.high ?? 0,
	}));
}

/**
 * Whether a tier will show on the site: the same rule as AlderFinch\Theme\Tiers::valid() in PHP.
 *
 * @param {Object} tier A tier.
 * @return {boolean} Whether it shows.
 */
export function isShown(tier) {
	return (
		(tier.name ?? '').trim() !== '' &&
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
	const { service, projectType, badge, tiers } = attributes;
	const services = linkedServices();
	const linked = services[projectType] ?? null;
	const priced = withLinkedPrices(tiers, linked);
	const shown = priced.filter(isShown);
	const setTiers = (next) => setAttributes({ tiers: next });
	const change = (index, changes) =>
		setTiers(updateItem(tiers, index, changes));
	const nameOf = (tier, index) =>
		tier.name ||
		/* translators: %d: position of the tier. */
		sprintf(__('Tier %d', 'alder-finch'), index + 1);
	const list = useItemList(tiers, setTiers, { nameOf, newItem: NEW_TIER });
	const blockProps = useBlockProps({
		ref: list.canvasRef,
		className: `has-${shown.length}-tiers`,
	});
	const priceOptions = [
		{ value: '', label: __('Typed in for each tier', 'alder-finch') },
		...Object.entries(services).map(([value, linkedService]) => ({
			value,
			label: sprintf(
				/* translators: %s: service name. */
				__('Price book: %s', 'alder-finch'),
				linkedService.title
			),
		})),
	];
	if (projectType && !linked) {
		priceOptions.push({
			value: projectType,
			label: __('A service this site no longer has', 'alder-finch'),
		});
	}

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
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={__('Prices', 'alder-finch')}
						help={
							linked
								? __(
										'Each tier takes its price from the price book, in order. Change prices under Estimates › Price book.',
										'alder-finch'
									)
								: __(
										'Set a price range on each tier below.',
										'alder-finch'
									)
						}
						value={projectType}
						options={priceOptions}
						onChange={(value) =>
							setAttributes({ projectType: value })
						}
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
				<div ref={list.containerRef}>
					{tiers.map((tier, index) => (
						<div key={list.keys[index]} {...list.rowProps(index)}>
							<PanelBody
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
								{linked ? (
									<p className="alder-finch-editor-note">
										{isShown(priced[index])
											? sprintf(
													/* translators: %s: price range, for example "$18k–$30k". */
													__(
														'Price from the price book: %s',
														'alder-finch'
													),
													formatShortRange(
														priced[index].low,
														priced[index].high
													)
												)
											: __(
													'The price book has no price for this tier, so it is not shown on the site.',
													'alder-finch'
												)}
									</p>
								) : (
									<>
										<TextControl
											__next40pxDefaultSize
											__nextHasNoMarginBottom
											label={__(
												'From (whole dollars)',
												'alder-finch'
											)}
											inputMode="numeric"
											value={String(tier.low ?? 0)}
											onChange={(value) =>
												change(index, {
													low: toDollars(value),
												})
											}
										/>
										<TextControl
											__next40pxDefaultSize
											__nextHasNoMarginBottom
											label={__(
												'To (whole dollars)',
												'alder-finch'
											)}
											inputMode="numeric"
											value={String(tier.high ?? 0)}
											onChange={(value) =>
												change(index, {
													high: toDollars(value),
												})
											}
										/>
									</>
								)}
								<TextareaControl
									__nextHasNoMarginBottom
									label={__('What it means', 'alder-finch')}
									value={tier.summary}
									onChange={(summary) =>
										change(index, { summary })
									}
								/>
								<TextareaControl
									__nextHasNoMarginBottom
									label={__('Included', 'alder-finch')}
									help={__(
										'One item per line.',
										'alder-finch'
									)}
									value={tier.features.join('\n')}
									onChange={(value) =>
										change(index, {
											features: value.split('\n'),
										})
									}
								/>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={__('Time on site', 'alder-finch')}
									value={tier.duration}
									onChange={(duration) =>
										change(index, { duration })
									}
								/>
								<ToggleControl
									__nextHasNoMarginBottom
									label={__('Featured', 'alder-finch')}
									checked={tier.featured}
									onChange={(featured) =>
										setTiers(
											setFeatured(tiers, index, featured)
										)
									}
								/>
								<ItemActions
									index={index}
									count={tiers.length}
									label={nameOf(tier, index)}
									onMove={(to, action) =>
										list.move(index, to, action)
									}
									onDelete={() => list.remove(index)}
								/>
							</PanelBody>
						</div>
					))}
				</div>
				{tiers.length < MAX_TIERS && (
					<PanelBody>
						<Button
							variant="secondary"
							data-af-add
							onClick={() => list.add()}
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
				{shown.map((tier) => (
					<article
						key={list.keys[priced.indexOf(tier)]}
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
