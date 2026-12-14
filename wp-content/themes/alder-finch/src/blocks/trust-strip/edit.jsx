/**
 * WordPress dependencies
 */
import {
	InspectorControls,
	RichText,
	useBlockProps,
} from '@wordpress/block-editor';
import { Button, PanelBody, SelectControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import Icon from '../../shared/icon';
import ItemActions from '../../shared/item-actions';
import { moveItem, updateItem, withoutItem } from '../../shared/items';

export const ICON_CHOICES = [
	{ value: 'calendar', label: __('Calendar', 'alder-finch') },
	{ value: 'shield', label: __('Shield', 'alder-finch') },
	{ value: 'person', label: __('Person', 'alder-finch') },
	{ value: 'home', label: __('House', 'alder-finch') },
	{ value: 'check', label: __('Tick', 'alder-finch') },
	{ value: 'phone', label: __('Phone', 'alder-finch') },
	{ value: 'pin', label: __('Map pin', 'alder-finch') },
];

const NEW_ITEM = { icon: 'check', title: '', text: '' };

/**
 * Editor for the trust strip: titles and details are typed in place, icons and order are set in the sidebar.
 *
 * @param {Object}                    props
 * @param {Object}                    props.attributes    Block attributes.
 * @param {(changes: Object) => void} props.setAttributes Attribute setter.
 * @return {Element} The editor.
 */
export default function Edit({ attributes, setAttributes }) {
	const { items } = attributes;
	const blockProps = useBlockProps();
	const setItems = (next) => setAttributes({ items: next });
	const nameOf = (item, index) =>
		item.title ||
		/* translators: %d: position of the promise in the list. */
		sprintf(__('Promise %d', 'alder-finch'), index + 1);

	return (
		<>
			<InspectorControls>
				{items.map((item, index) => (
					<PanelBody
						key={index}
						title={nameOf(item, index)}
						initialOpen={false}
					>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={__('Icon', 'alder-finch')}
							value={item.icon}
							options={ICON_CHOICES}
							onChange={(icon) =>
								setItems(updateItem(items, index, { icon }))
							}
						/>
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
				<ul className="wp-block-alder-finch-trust-strip__list">
					{items.map((item, index) => (
						<li
							key={index}
							className="wp-block-alder-finch-trust-strip__item"
						>
							<Icon name={item.icon} />
							<span>
								<RichText
									tagName="strong"
									className="wp-block-alder-finch-trust-strip__title"
									aria-label={__(
										'Promise title',
										'alder-finch'
									)}
									placeholder={__(
										'One fixed price',
										'alder-finch'
									)}
									allowedFormats={[]}
									withoutInteractiveFormatting
									value={item.title}
									onChange={(title) =>
										setItems(
											updateItem(items, index, {
												title,
											})
										)
									}
								/>
								<RichText
									tagName="span"
									className="wp-block-alder-finch-trust-strip__text"
									aria-label={__(
										'Promise detail',
										'alder-finch'
									)}
									placeholder={__(
										'Agreed before work starts',
										'alder-finch'
									)}
									allowedFormats={[]}
									withoutInteractiveFormatting
									value={item.text}
									onChange={(text) =>
										setItems(
											updateItem(items, index, {
												text,
											})
										)
									}
								/>
							</span>
						</li>
					))}
				</ul>
				<Button
					variant="secondary"
					onClick={() => setItems([...items, { ...NEW_ITEM }])}
				>
					{__('Add a promise', 'alder-finch')}
				</Button>
			</div>
		</>
	);
}
