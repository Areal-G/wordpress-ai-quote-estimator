/**
 * WordPress dependencies
 */
import {
	InspectorControls,
	RichText,
	useBlockProps,
} from '@wordpress/block-editor';
import { Button, PanelBody, ToggleControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import ItemActions from '../../shared/item-actions';
import { updateItem } from '../../shared/items';
import useItemList from '../../shared/use-item-list';

const NEW_ITEM = { question: '', answer: '' };

/**
 * Editor for the questions: every question is shown open so its answer can be typed in place.
 *
 * @param {Object}                    props
 * @param {Object}                    props.attributes    Block attributes.
 * @param {(changes: Object) => void} props.setAttributes Attribute setter.
 * @return {Element} The editor.
 */
export default function Edit({ attributes, setAttributes }) {
	const { openFirst, items } = attributes;
	const setItems = (next) => setAttributes({ items: next });
	const numbered = (index) =>
		/* translators: %d: position of the question. */
		sprintf(__('Question %d', 'alder-finch'), index + 1);
	const nameOf = (item, index) => item.question || numbered(index);
	const list = useItemList(items, setItems, { nameOf, newItem: NEW_ITEM });
	const blockProps = useBlockProps({ ref: list.canvasRef });

	return (
		<>
			<InspectorControls>
				<PanelBody title={__('Settings', 'alder-finch')}>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('Show the first answer open', 'alder-finch')}
						checked={openFirst}
						onChange={(value) =>
							setAttributes({ openFirst: value })
						}
					/>
				</PanelBody>
				<PanelBody
					title={__('Order', 'alder-finch')}
					initialOpen={false}
				>
					<div ref={list.containerRef}>
						{items.map((item, index) => (
							<div
								key={list.keys[index]}
								className="alder-finch-editor-row"
								{...list.rowProps(index)}
							>
								<p>{nameOf(item, index)}</p>
								<ItemActions
									index={index}
									count={items.length}
									label={nameOf(item, index)}
									onMove={(to, action) =>
										list.move(index, to, action)
									}
									onDelete={() => list.remove(index)}
								/>
							</div>
						))}
					</div>
				</PanelBody>
			</InspectorControls>
			<div {...blockProps}>
				{items.map((item, index) => (
					<div
						key={list.keys[index]}
						className="wp-block-alder-finch-faq__item"
						{...list.rowProps(index)}
					>
						<RichText
							tagName="p"
							className="wp-block-alder-finch-faq__question"
							aria-label={numbered(index)}
							placeholder={__(
								'Do you handle permits?',
								'alder-finch'
							)}
							allowedFormats={[]}
							withoutInteractiveFormatting
							value={item.question}
							onChange={(question) =>
								setItems(updateItem(items, index, { question }))
							}
						/>
						<RichText
							tagName="div"
							className="wp-block-alder-finch-faq__answer"
							aria-label={sprintf(
								/* translators: %d: position of the question. */
								__('Answer %d', 'alder-finch'),
								index + 1
							)}
							placeholder={__(
								'Yes. We apply for every permit the job needs…',
								'alder-finch'
							)}
							allowedFormats={[
								'core/bold',
								'core/italic',
								'core/link',
							]}
							value={item.answer}
							onChange={(answer) =>
								setItems(updateItem(items, index, { answer }))
							}
						/>
					</div>
				))}
				<Button
					variant="secondary"
					data-af-add
					onClick={() => list.add()}
				>
					{__('Add a question', 'alder-finch')}
				</Button>
			</div>
		</>
	);
}
