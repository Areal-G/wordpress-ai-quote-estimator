import { transformWithOxc } from 'vite';
import { defineConfig } from 'vitest/config';

// Block sources keep JSX in .js files, the way @wordpress/scripts builds them;
// Vite only expects JSX in .jsx files, so compile those .js files as JSX here.
const jsxInBlockSources = {
	name: 'jsx-in-block-sources',
	enforce: 'pre',
	transform(code, id) {
		if (!/\/wp-content\/.+\/src\/.+\.js$/.test(id)) {
			return null;
		}
		return transformWithOxc(code, id, {
			lang: 'jsx',
			jsx: { runtime: 'automatic' },
		});
	},
};

export default defineConfig({
	plugins: [jsxInBlockSources],
	test: {
		environment: 'jsdom',
		include: ['wp-content/**/src/**/*.test.{js,jsx}'],
		setupFiles: ['./tests/unit/setup.mjs'],
		restoreMocks: true,
		unstubGlobals: true,
		// npm run test:coverage fails when coverage drops under these, the
		// levels the suite met when the gate was added, rounded down.
		coverage: {
			provider: 'v8',
			include: ['wp-content/**/src/**/*.{js,jsx}'],
			exclude: ['**/*.test.{js,jsx}', '**/test/**'],
			reporter: ['text-summary', 'html'],
			reportsDirectory: 'coverage',
			thresholds: {
				statements: 94,
				branches: 88,
				functions: 91,
				lines: 94,
			},
		},
		// The editor packages ship ES modules that import CSS and JSON, which Node cannot load directly.
		server: {
			deps: {
				inline: [
					/@wordpress\/(blocks|block-editor|global-styles-engine)\//,
				],
			},
		},
	},
});
