/**
 * WordPress dependencies
 */
import {
	InspectorControls,
	MediaUpload,
	MediaUploadCheck,
	store as blockEditorStore,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	Button,
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import ItemActions from '../../shared/item-actions';
import { moveItem, updateItem, withoutItem } from '../../shared/items';

const ALLOWED_TYPES = ['image'];

/**
 * An item that shows a Media Library image. Clears the theme photo key so the attachment is used.
 *
 * @param {Object} media The selected attachment.
 * @return {Object} Fields for the item.
 */
export function fromMedia(media) {
	return {
		image: '',
		id: media.id,
		url: media.sizes?.medium?.url ?? media.url,
		alt: media.alt ?? '',
	};
}

/**
 * The preview URL of an item: its theme photo, or the attachment URL kept for the editor.
 *
 * @param {Object} item      A gallery item.
 * @param {Object} catalogue Theme photo keys and URLs, from the editor settings.
 * @return {string} URL, or an empty string.
 */
export function previewUrl(item, catalogue) {
	if (item.image) {
		return catalogue[item.image] ?? '';
	}
	return item.url ?? '';
}

/**
 * Editor for the project gallery. Photos come from the Media Library; titles, lines and layout are set in the sidebar.
 *
 * @param {Object}                    props
 * @param {Object}                    props.attributes    Block attributes.
 * @param {(changes: Object) => void} props.setAttributes Attribute setter.
 * @return {Element} The editor.
 */
export default function Edit({ attributes, setAttributes }) {
	const { layout, priority, items } = attributes;
	const catalogue = useSelect(
		(select) =>
			select(blockEditorStore).getSettings().alderFinchImages ?? {},
		[]
	);
	const blockProps = useBlockProps({
		className: `wp-block-alder-finch-project-gallery--${layout}`,
	});
	const setItems = (next) => setAttributes({ items: next });
	const nameOf = (item, index) =>
		item.title ||
		/* translators: %d: position of the project. */
		sprintf(__('Project %d', 'alder-finch'), index + 1);

	return (
		<>
			<InspectorControls>
				<PanelBody title={__('Layout', 'alder-finch')}>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={__('Arrange photos as', 'alder-finch')}
						value={layout}
						options={[
							{
								value: 'grid',
								label: __(
									'Three columns, tall photos',
									'alder-finch'
								),
							},
							{
								value: 'mosaic',
								label: __(
									'Four columns, wide photos can span two',
									'alder-finch'
								),
							},
						]}
						onChange={(value) => setAttributes({ layout: value })}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__(
							'First photo is the top of the page',
							'alder-finch'
						)}
						help={__(
							'Loads the first photo straight away instead of when it scrolls into view.',
							'alder-finch'
						)}
						checked={priority}
						onChange={(value) => setAttributes({ priority: value })}
					/>
				</PanelBody>
				{items.map((item, index) => (
					<PanelBody
						key={index}
						title={nameOf(item, index)}
						initialOpen={false}
					>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={__('Title', 'alder-finch')}
							value={item.title ?? ''}
							onChange={(title) =>
								setItems(updateItem(items, index, { title }))
							}
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={__('Line under the title', 'alder-finch')}
							help={__(
								'For example: Kitchen · 7 weeks · $40k–60k',
								'alder-finch'
							)}
							value={item.meta ?? ''}
							onChange={(meta) =>
								setItems(updateItem(items, index, { meta }))
							}
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={__('Photo description', 'alder-finch')}
							help={__(
								'What the photo shows, for people who cannot see it.',
								'alder-finch'
							)}
							value={item.alt ?? ''}
							onChange={(alt) =>
								setItems(updateItem(items, index, { alt }))
							}
						/>
						{layout === 'mosaic' && (
							<ToggleControl
								__nextHasNoMarginBottom
								label={__('Span two columns', 'alder-finch')}
								checked={!!item.wide}
								onChange={(wide) =>
									setItems(updateItem(items, index, { wide }))
								}
							/>
						)}
						<MediaUploadCheck>
							<MediaUpload
								allowedTypes={ALLOWED_TYPES}
								value={item.id}
								onSelect={(media) =>
									setItems(
										updateItem(
											items,
											index,
											fromMedia(media)
										)
									)
								}
								render={({ open }) => (
									<Button variant="secondary" onClick={open}>
										{__('Replace photo', 'alder-finch')}
									</Button>
								)}
							/>
						</MediaUploadCheck>
						<ItemActions
							index={index}
							count={items.length}
							label={nameOf(item, index)}
							onMove={(to) =>
								setItems(moveItem(items, index, to))
							}
							onDelete={() => setItems(withoutItem(items, index))}
						/>
					</PanelBody>
				))}
			</InspectorControls>
			<div {...blockProps}>
				{items.map((item, index) => (
					<figure
						key={index}
						className={`wp-block-alder-finch-project-gallery__item${
							layout === 'mosaic' && item.wide ? ' is-wide' : ''
						}`}
					>
						{previewUrl(item, catalogue) ? (
							<img
								className="wp-block-alder-finch-project-gallery__image"
								src={previewUrl(item, catalogue)}
								alt={item.alt ?? ''}
							/>
						) : (
							<div className="wp-block-alder-finch-project-gallery__missing">
								{__('No photo yet', 'alder-finch')}
							</div>
						)}
						<figcaption className="wp-block-alder-finch-project-gallery__caption">
							<strong className="wp-block-alder-finch-project-gallery__title">
								{nameOf(item, index)}
							</strong>
							{item.meta && (
								<span className="wp-block-alder-finch-project-gallery__meta">
									{item.meta}
								</span>
							)}
						</figcaption>
					</figure>
				))}
				<MediaUploadCheck>
					<MediaUpload
						allowedTypes={ALLOWED_TYPES}
						onSelect={(media) =>
							setItems([
								...items,
								{
									title: media.title ?? '',
									meta: '',
									wide: false,
									...fromMedia(media),
								},
							])
						}
						render={({ open }) => (
							<Button variant="secondary" onClick={open}>
								{__('Add a project', 'alder-finch')}
							</Button>
						)}
					/>
				</MediaUploadCheck>
			</div>
		</>
	);
}
