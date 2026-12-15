/**
 * WordPress dependencies
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import Icon from '../../shared/icon';

export const MENU_LABELS = [
	__('Services', 'alder-finch'),
	__('Our work', 'alder-finch'),
	__('Prices', 'alder-finch'),
	__('About', 'alder-finch'),
];

/**
 * The business name and phone number the theme hands the editor (Theme::add_business_to_editor), so the
 * preview shows the details the page will.
 *
 * @return {{shortName?: string, phone?: string}} Business details, empty when the theme gave none.
 */
function businessDetails() {
	return window.alderFinchBusiness ?? {};
}

/**
 * Editor preview of the header. Links and prices come from the theme, so the preview shows the layout with the
 * business name and phone number; the version is chosen in the sidebar.
 *
 * @param {Object}                    props
 * @param {Object}                    props.attributes    Block attributes.
 * @param {(changes: Object) => void} props.setAttributes Attribute setter.
 * @return {Element} The editor.
 */
export default function Edit({ attributes, setAttributes }) {
	const { variant } = attributes;
	const { shortName, phone } = businessDetails();
	const blockProps = useBlockProps({
		className: `af-header af-header--${variant} af-header--preview`,
	});

	return (
		<>
			<InspectorControls>
				<PanelBody title={__('Header', 'alder-finch')}>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={__('Version', 'alder-finch')}
						help={__(
							'The focused version leaves out the menu, for pages where the visitor should finish one task.',
							'alder-finch'
						)}
						value={variant}
						options={[
							{
								value: 'full',
								label: __(
									'Full: strip, menu and estimate button',
									'alder-finch'
								),
							},
							{
								value: 'focused',
								label: __(
									'Focused: logo and phone number',
									'alder-finch'
								),
							},
						]}
						onChange={(value) => setAttributes({ variant: value })}
					/>
				</PanelBody>
			</InspectorControls>
			<div {...blockProps}>
				<div className="af-header__bar">
					<div className="af-header__inner af-header__bar-inner">
						<span className="af-header__logo">
							<Icon
								name="logo"
								size={variant === 'full' ? 40 : 30}
							/>
							<span className="af-header__wordmark">
								{shortName ||
									__('Alder & Finch', 'alder-finch')}
							</span>
						</span>
						{variant === 'full' ? (
							<>
								<ul className="af-header__menu">
									{MENU_LABELS.map((label) => (
										<li key={label}>
											<span className="af-header__link">
												{label}
											</span>
										</li>
									))}
								</ul>
								<span className="wp-element-button af-header__cta">
									{__('Get an estimate', 'alder-finch')}
								</span>
							</>
						) : (
							<p className="af-header__talk">
								<span className="af-header__talk-text">
									{__('Rather talk?', 'alder-finch')}
								</span>
								{phone && (
									<span className="af-header__talk-call">
										<Icon name="phone" size={18} />
										<span className="af-header__talk-number">
											{phone}
										</span>
									</span>
								)}
							</p>
						)}
					</div>
				</div>
			</div>
		</>
	);
}
