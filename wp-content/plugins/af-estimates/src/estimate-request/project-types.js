/**
 * The project types the estimate API accepts, with the names the editor shows.
 * The front end prints the plugin's own names from block_config(); the editor
 * has no access to that PHP function, so the same names are listed here.
 */

import { __ } from '@wordpress/i18n';

/**
 * @return {Array<{value: string, label: string}>} Project types, in the order the form lists them.
 */
export function projectTypeOptions() {
	return [
		{ value: 'kitchen', label: __('Kitchen', 'af-estimates') },
		{ value: 'bathroom', label: __('Bathroom', 'af-estimates') },
		{ value: 'basement', label: __('Basement', 'af-estimates') },
		{ value: 'several', label: __('Several rooms', 'af-estimates') },
		{ value: 'other', label: __('Something else', 'af-estimates') },
	];
}
