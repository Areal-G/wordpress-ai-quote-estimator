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
import { moveItem, updateItem, withoutItem } from '../../shared/items';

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
	const blockProps = useBlockProps();
	const setItems = (next) => setAttributes({ items: next });
	const nameOf = (item, index) =>
		item.question ||
		/* translators: %d: position of the question. */
		sprintf(__('Question %d', 'alder-finch'), index + 1);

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
					{items.map((item, index) => (
						<div key={index} className="alder-finch-editor-row">
							<p>{nameOf(item, index)}</p>
							<ItemActions
								index={index}
								count={items.length}
								label={nameOf(item, index)}
								onMove={(to) =>
									setItems(moveItem(items, index, to))
								}
								onDelete={() =>
									setItems(withoutItem(items, index))
								}
							/>
						</div>
					))}
				</PanelBody>
			</InspectorControls>
			<div {...blockProps}>
				{items.map((item, index) => (
					<div key={index} className="wp-block-alder-finch-faq__item">
						<RichText
							tagName="p"
							className="wp-block-alder-finch-faq__question"
							aria-label={__('Question', 'alder-finch')}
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
							aria-label={__('Answer', 'alder-finch')}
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
					onClick={() => setItems([...items, { ...NEW_ITEM }])}
				>
					{__('Add a question', 'alder-finch')}
				</Button>
			</div>
		</>
	);
}
