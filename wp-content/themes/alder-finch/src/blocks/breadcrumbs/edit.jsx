/**
 * WordPress dependencies
 */
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

/**
 * Editor preview of the breadcrumbs. The real trail depends on the page being viewed, so a sample is shown.
 * The editor labels the block wrapper itself, so the navigation sits inside it to keep its own name.
 *
 * @return {Element} The preview.
 */
export default function Edit() {
	return (
		<div {...useBlockProps()}>
			<nav aria-label={__('Breadcrumb', 'alder-finch')}>
				<ol className="wp-block-alder-finch-breadcrumbs__list">
					<li className="wp-block-alder-finch-breadcrumbs__crumb">
						<span className="wp-block-alder-finch-breadcrumbs__link">
							{__('Home', 'alder-finch')}
						</span>
					</li>
					<li className="wp-block-alder-finch-breadcrumbs__crumb">
						<span aria-current="page">
							{__('This page', 'alder-finch')}
						</span>
					</li>
				</ol>
			</nav>
		</div>
	);
}
