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
import ItemActions from '../../shared/item-actions';
import { updateItem } from '../../shared/items';
import useItemList from '../../shared/use-item-list';

const NEW_STEP = { label: '', title: '', text: '' };

/**
 * Editor for the process steps: every field is typed in place, layout and order are set in the sidebar.
 *
 * @param {Object}                    props
 * @param {Object}                    props.attributes    Block attributes.
 * @param {(changes: Object) => void} props.setAttributes Attribute setter.
 * @return {Element} The editor.
 */
export default function Edit({ attributes, setAttributes }) {
	const { layout, steps } = attributes;
	const setSteps = (next) => setAttributes({ steps: next });
	const change = (index, field) => (value) =>
		setSteps(updateItem(steps, index, { [field]: value }));
	const nameOf = (step, index) =>
		step.title ||
		/* translators: %d: position of the step. */
		sprintf(__('Step %d', 'alder-finch'), index + 1);
	const fieldName = (label, index) =>
		/* translators: 1: position of the step. 2: field, for example "title". */
		sprintf(__('Step %1$d %2$s', 'alder-finch'), index + 1, label);
	const list = useItemList(steps, setSteps, { nameOf, newItem: NEW_STEP });
	const blockProps = useBlockProps({
		ref: list.canvasRef,
		className: `wp-block-alder-finch-process-steps--${layout}`,
	});

	return (
		<>
			<InspectorControls>
				<PanelBody title={__('Layout', 'alder-finch')}>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={__('Show steps as', 'alder-finch')}
						value={layout}
						options={[
							{
								value: 'numbered',
								label: __('Numbered list', 'alder-finch'),
							},
							{
								value: 'timeline',
								label: __(
									'Timeline with labels',
									'alder-finch'
								),
							},
						]}
						onChange={(value) => setAttributes({ layout: value })}
					/>
				</PanelBody>
				<PanelBody
					title={__('Order', 'alder-finch')}
					initialOpen={false}
				>
					<div ref={list.containerRef}>
						{steps.map((step, index) => (
							<div
								key={list.keys[index]}
								className="alder-finch-editor-row"
								{...list.rowProps(index)}
							>
								<p>{nameOf(step, index)}</p>
								<ItemActions
									index={index}
									count={steps.length}
									label={nameOf(step, index)}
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
				<ol className="wp-block-alder-finch-process-steps__list">
					{steps.map((step, index) => (
						<li
							key={list.keys[index]}
							className="wp-block-alder-finch-process-steps__step"
							{...list.rowProps(index)}
						>
							{layout === 'numbered' ? (
								<span
									className="wp-block-alder-finch-process-steps__number"
									aria-hidden="true"
								>
									{index + 1}
								</span>
							) : (
								<RichText
									tagName="span"
									className="wp-block-alder-finch-process-steps__label"
									aria-label={fieldName(
										__('label', 'alder-finch'),
										index
									)}
									placeholder={__('Week 1', 'alder-finch')}
									allowedFormats={[]}
									withoutInteractiveFormatting
									value={step.label}
									onChange={change(index, 'label')}
								/>
							)}
							<p className="wp-block-alder-finch-process-steps__body">
								<RichText
									tagName="strong"
									aria-label={fieldName(
										__('title', 'alder-finch'),
										index
									)}
									placeholder={__(
										'Free site visit.',
										'alder-finch'
									)}
									allowedFormats={[]}
									withoutInteractiveFormatting
									value={step.title}
									onChange={change(index, 'title')}
								/>{' '}
								<RichText
									tagName="span"
									aria-label={fieldName(
										__('detail', 'alder-finch'),
										index
									)}
									placeholder={__(
										'What happens in this step.',
										'alder-finch'
									)}
									allowedFormats={[]}
									withoutInteractiveFormatting
									value={step.text}
									onChange={change(index, 'text')}
								/>
							</p>
						</li>
					))}
				</ol>
				<Button
					variant="secondary"
					data-af-add
					onClick={() => list.add()}
				>
					{__('Add a step', 'alder-finch')}
				</Button>
			</div>
		</>
	);
}
