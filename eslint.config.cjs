/**
 * The `@wordpress/scripts` defaults, plus one exception: the stand-in server is a plain Node program, so its tests
 * use Node's own test runner rather than Jest or Vitest.
 */
const defaults = require('@wordpress/scripts/config/eslint.config.cjs');

module.exports = [
	...defaults,
	{
		files: ['docker/stub-ai/test/**/*.mjs'],
		rules: {
			'vitest/no-import-node-test': 'off',
		},
	},
];
