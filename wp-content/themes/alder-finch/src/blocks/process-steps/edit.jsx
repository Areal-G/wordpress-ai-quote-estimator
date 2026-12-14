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
import { moveItem, updateItem, withoutItem } from '../../shared/items';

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
	const blockProps = useBlockProps({
		className: `wp-block-alder-finch-process-steps--${layout}`,
	});
	const setSteps = (next) => setAttributes({ steps: next });
	const change = (index, field) => (value) =>
		setSteps(updateItem(steps, index, { [field]: value }));
	const nameOf = (step, index) =>
		step.title ||
		/* translators: %d: position of the step. */
		sprintf(__('Step %d', 'alder-finch'), index + 1);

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
					{steps.map((step, index) => (
						<div key={index} className="alder-finch-editor-row">
							<p>{nameOf(step, index)}</p>
							<ItemActions
								index={index}
								count={steps.length}
								label={nameOf(step, index)}
								onMove={(to) =>
									setSteps(moveItem(steps, index, to))
								}
								onDelete={() =>
									setSteps(withoutItem(steps, index))
								}
							/>
						</div>
					))}
				</PanelBody>
			</InspectorControls>
			<div {...blockProps}>
				<ol className="wp-block-alder-finch-process-steps__list">
					{steps.map((step, index) => (
						<li
							key={index}
							className="wp-block-alder-finch-process-steps__step"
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
									aria-label={__('Step label', 'alder-finch')}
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
									aria-label={__('Step title', 'alder-finch')}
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
									aria-label={__(
										'Step detail',
										'alder-finch'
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
					onClick={() => setSteps([...steps, { ...NEW_STEP }])}
				>
					{__('Add a step', 'alder-finch')}
				</Button>
			</div>
		</>
	);
}
