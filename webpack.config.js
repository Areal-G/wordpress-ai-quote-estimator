/**
 * The wp-scripts build, plus two front-end bundles for the estimate block.
 *
 * block.json can only name scripts that WordPress loads on every page with the
 * block, so the hero card and the full form would share one bundle. The
 * block's render.php loads `handoff.js` (a few hundred bytes) for the card and
 * `form.js` with `form.css` for the full form; this adds them as entries. The
 * theme build is left exactly as wp-scripts makes it.
 */
const { resolve } = require('node:path');
const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const { getProjectSourcePath } = require('@wordpress/scripts/utils');

const PLUGIN_SOURCE = resolve(__dirname, 'wp-content/plugins/af-estimates/src');

const ESTIMATE_BUNDLES = {
	'estimate-request/handoff': `${PLUGIN_SOURCE}/estimate-request/handoff.js`,
	'estimate-request/form': `${PLUGIN_SOURCE}/estimate-request/form.js`,
};

const isPluginBuild = resolve(getProjectSourcePath()) === PLUGIN_SOURCE;

module.exports = isPluginBuild
	? {
			...defaultConfig,
			entry: () => ({ ...defaultConfig.entry(), ...ESTIMATE_BUNDLES }),
		}
	: defaultConfig;
