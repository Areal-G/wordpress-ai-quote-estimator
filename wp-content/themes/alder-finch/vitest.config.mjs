import { defineConfig } from 'vitest/config';

export default defineConfig({
	test: {
		name: 'alder-finch',
		environment: 'jsdom',
		include: ['src/**/*.test.{js,jsx}'],
		setupFiles: ['./src/test/setup.js'],
		server: {
			deps: {
				// @wordpress/blocks imports JSON without an import attribute, which Node refuses, so it and the
				// packages that load it go through Vite.
				inline: [
					/@wordpress\/(blocks|block-editor|global-styles-engine)\//,
				],
			},
		},
	},
});
