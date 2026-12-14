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
	},
});
