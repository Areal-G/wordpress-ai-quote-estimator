/**
 * Editor view of the estimate request block: a preview that looks like the
 * front end, and the settings in the sidebar.
 */

import { __, _n, sprintf } from '@wordpress/i18n';
import {
	BlockControls,
	HeadingLevelDropdown,
	InspectorControls,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	CheckboxControl,
	Notice,
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

import { projectTypeOptions } from './project-types';

const HEADING_LEVELS = [1, 2, 3];

/**
 * What the preview shows, in words, for screen readers in the editor canvas.
 *
 * @param {boolean}                               compact  Hero card instead of the full form.
 * @param {Array<{value: string, label: string}>} types    Project types shown.
 * @param {string}                                selected Type selected at start.
 * @return {string} Description of the preview.
 */
export function previewDescription(compact, types, selected) {
	const kind = compact
		? __('Estimate form, short card', 'af-estimates')
		: __('Estimate form, full version', 'af-estimates');
	const count = sprintf(
		/* translators: %s: number of project types the form offers. */
		_n('%s project type', '%s project types', types.length, 'af-estimates'),
		types.length
	);
	const start = types.find((type) => type.value === selected);
	const facts = [
		kind,
		count,
		start &&
			/* translators: %s: a project type, such as Kitchen. */
			sprintf(__('%s selected', 'af-estimates'), start.label),
	].filter(Boolean);
	return sprintf(
		/* translators: %s: what the form preview shows, such as "Estimate form, full version, 5 project types". */
		__('%s. Change it in the block settings.', 'af-estimates'),
		facts.join(', ')
	);
}

/**
 * The form as a picture: the same classes as the front end, but no live
 * controls, so clicks in the editor select the block instead of typing.
 * Screen readers get one sentence that says what it shows.
 *
 * @param {Object}                                props
 * @param {boolean}                               props.compact  Hero card instead of the full form.
 * @param {Array<{value: string, label: string}>} props.types    Project types shown.
 * @param {string}                                props.selected Type selected at start.
 */
function FormPreview({ compact, types, selected }) {
	return (
		<div
			className="af-estimate__card af-estimate__preview"
			role="img"
			aria-label={previewDescription(compact, types, selected)}
		>
			{compact && (
				<span className="af-estimate__label">
					{__('What are we renovating?', 'af-estimates')}
				</span>
			)}
			<div className="af-estimate__chips">
				{types.map((type) => (
					<span
						key={type.value}
						className={
							'af-estimate__chip' +
							(type.value === selected ? ' is-selected' : '')
						}
					>
						{type.label}
					</span>
				))}
			</div>
			<span className="af-estimate__label">
				{compact
					? __('Describe the job in your own words', 'af-estimates')
					: __('Describe the job', 'af-estimates')}
			</span>
			<span className="af-estimate__preview-box af-estimate__preview-box--tall" />
			{!compact && (
				<span className="af-estimate__preview-row">
					<span className="af-estimate__preview-box" />
					<span className="af-estimate__preview-box" />
					<span className="af-estimate__preview-box" />
				</span>
			)}
			<span className="af-estimate__actions">
				<span className="af-estimate__button af-estimate__button--primary">
					{__('Get my price range', 'af-estimates')}
				</span>
				{compact && (
					<span className="af-estimate__hint">
						{__('Free, no phone call needed', 'af-estimates')}
					</span>
				)}
			</span>
		</div>
	);
}

export default function Edit({ attributes, setAttributes }) {
	const {
		variant,
		heading,
		headingLevel,
		showAside,
		estimatePageUrl,
		projectTypes,
		selectedType,
	} = attributes;
	const compact = 'compact' === variant;
	const allTypes = projectTypeOptions();
	const shownTypes = projectTypes.length
		? allTypes.filter((type) => projectTypes.includes(type.value))
		: allTypes;
	const HeadingTag = `h${headingLevel}`;

	const blockProps = useBlockProps({
		className: [
			'af-estimate',
			`af-estimate--${variant}`,
			!compact && showAside ? 'has-aside' : '',
		]
			.filter(Boolean)
			.join(' '),
	});
	const asideExtras = useInnerBlocksProps(
		{ className: 'af-estimate__aside-extras' },
		{ allowedBlocks: ['core/image'] }
	);

	// An empty list means "every type", so new types the plugin adds show up.
	const setTypeShown = (value, shown) => {
		const next = allTypes
			.map((type) => type.value)
			.filter((key) =>
				key === value
					? shown
					: shownTypes.some((type) => type.value === key)
			);
		setAttributes({
			projectTypes: next.length === allTypes.length ? [] : next,
			selectedType: next.includes(selectedType) ? selectedType : '',
		});
	};

	return (
		<>
			{!compact && (
				<BlockControls group="block">
					<HeadingLevelDropdown
						options={HEADING_LEVELS}
						value={headingLevel}
						onChange={(level) =>
							setAttributes({ headingLevel: level })
						}
					/>
				</BlockControls>
			)}
			<InspectorControls>
				<PanelBody title={__('Layout', 'af-estimates')}>
					<SelectControl
						label={__('Show', 'af-estimates')}
						value={variant}
						options={[
							{
								value: 'full',
								label: __(
									'The full estimate form',
									'af-estimates'
								),
							},
							{
								value: 'compact',
								label: __(
									'A short card that opens the estimate page',
									'af-estimates'
								),
							},
						]}
						onChange={(value) => setAttributes({ variant: value })}
					/>
					{compact ? (
						<TextControl
							type="url"
							label={__('Estimate page link', 'af-estimates')}
							help={__(
								'The page with the full estimate form. What the visitor typed goes with them.',
								'af-estimates'
							)}
							value={estimatePageUrl}
							onChange={(value) =>
								setAttributes({ estimatePageUrl: value.trim() })
							}
						/>
					) : (
						<>
							<TextControl
								label={__('Heading', 'af-estimates')}
								help={__(
									'Leave empty for “Tell us about the job”.',
									'af-estimates'
								)}
								value={heading}
								onChange={(value) =>
									setAttributes({ heading: value })
								}
							/>
							<ToggleControl
								label={__(
									'Show “What you’ll get” beside the form',
									'af-estimates'
								)}
								checked={showAside}
								onChange={(value) =>
									setAttributes({ showAside: value })
								}
							/>
						</>
					)}
				</PanelBody>
				<PanelBody title={__('Project types', 'af-estimates')}>
					{allTypes.map((type) => {
						const shown = shownTypes.includes(type);
						const last = shown && 1 === shownTypes.length;
						return (
							<CheckboxControl
								key={type.value}
								label={type.label}
								checked={shown}
								disabled={last}
								help={
									last
										? __(
												'At least one project type stays shown.',
												'af-estimates'
											)
										: undefined
								}
								onChange={(value) =>
									setTypeShown(type.value, value)
								}
							/>
						);
					})}
					<SelectControl
						label={__('Selected at start', 'af-estimates')}
						value={selectedType}
						options={[
							{ value: '', label: __('None', 'af-estimates') },
							...shownTypes,
						]}
						onChange={(value) =>
							setAttributes({ selectedType: value })
						}
					/>
				</PanelBody>
			</InspectorControls>

			<div {...blockProps}>
				{compact ? (
					<>
						{!estimatePageUrl && (
							<Notice status="warning" isDismissible={false}>
								{__(
									'Add the estimate page link in the block settings. Until then this card stays hidden on the site.',
									'af-estimates'
								)}
							</Notice>
						)}
						<FormPreview
							compact
							types={shownTypes}
							selected={selectedType}
						/>
					</>
				) : (
					<div className="af-estimate__layout">
						<div className="af-estimate__header">
							<ol className="af-estimate__steps">
								<li aria-current="step">
									{__('1 Your project', 'af-estimates')}
								</li>
								<li>{__('2 Your estimate', 'af-estimates')}</li>
								<li>{__('3 Site visit', 'af-estimates')}</li>
							</ol>
							<HeadingTag className="af-estimate__title">
								{heading ||
									__('Tell us about the job', 'af-estimates')}
							</HeadingTag>
							<p className="af-estimate__lead">
								{__(
									"Write it the way you'd explain it to a friend. The more you say, the tighter your range.",
									'af-estimates'
								)}
							</p>
						</div>
						<div className="af-estimate__body">
							<FormPreview
								types={shownTypes}
								selected={selectedType}
							/>
						</div>
						{showAside && (
							<div className="af-estimate__aside">
								<div className="af-estimate__panel">
									<p className="af-estimate__panel-title">
										{__("What you'll get", 'af-estimates')}
									</p>
									<ol className="af-estimate__benefits">
										<li>
											{__(
												'A price range for the whole job',
												'af-estimates'
											)}
										</li>
										<li>
											{__(
												'Every line priced from our own price book',
												'af-estimates'
											)}
										</li>
										<li>
											{__(
												'The questions that would narrow it down',
												'af-estimates'
											)}
										</li>
									</ol>
								</div>
								<div className="af-estimate__note">
									<strong>
										{__(
											'A guide price, not a contract',
											'af-estimates'
										)}
									</strong>
									<p>
										{__(
											'Your project lead checks every estimate and fixes the price after measuring at your home.',
											'af-estimates'
										)}
									</p>
								</div>
								<div {...asideExtras} />
							</div>
						)}
					</div>
				)}
			</div>
		</>
	);
}
