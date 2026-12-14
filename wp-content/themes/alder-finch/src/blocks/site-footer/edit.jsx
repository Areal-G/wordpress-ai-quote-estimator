/**
 * WordPress dependencies
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Editor preview of the footer. Contact details come from the theme, so only the version is chosen here.
 *
 * @param {Object}                    props
 * @param {Object}                    props.attributes    Block attributes.
 * @param {(changes: Object) => void} props.setAttributes Attribute setter.
 * @return {Element} The editor.
 */
export default function Edit({ attributes, setAttributes }) {
	const { variant } = attributes;
	const blockProps = useBlockProps({
		className: `af-footer${variant === 'slim' ? ' af-footer--slim' : ''}`,
	});

	return (
		<>
			<InspectorControls>
				<PanelBody title={__('Footer', 'alder-finch')}>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={__('Version', 'alder-finch')}
						value={variant}
						options={[
							{
								value: 'full',
								label: __(
									'Full: address, hours and links',
									'alder-finch'
								),
							},
							{
								value: 'slim',
								label: __('Slim: one line', 'alder-finch'),
							},
						]}
						onChange={(value) => setAttributes({ variant: value })}
					/>
				</PanelBody>
			</InspectorControls>
			<div {...blockProps}>
				<div className="af-footer__inner">
					<p className="af-footer__name">
						{__('Alder & Finch Renovation', 'alder-finch')}
					</p>
					<p>
						{variant === 'slim'
							? __(
									'One line with the copyright and a privacy link.',
									'alder-finch'
								)
							: __(
									'Address, phone, hours and three columns of links, filled in from the theme.',
									'alder-finch'
								)}
					</p>
				</div>
			</div>
		</>
	);
}
