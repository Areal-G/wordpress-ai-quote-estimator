/**
 * The live demo's blueprint and the local one must build the same site: the local one only swaps the GitHub
 * downloads for folders mounted by `npm run playground`.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, it } from 'node:test';

const read = (path) =>
	JSON.parse(readFileSync(new URL(path, import.meta.url), 'utf8'));

const live = read('../blueprint.json');
const local = read('../blueprint-local.json');
const { scripts } = read('../../package.json');

const REPO = 'https://github.com/Areal-G/wordpress-ai-quote-estimator';
const DOWNLOADS = ['installTheme', 'installPlugin', 'writeFiles'];

/**
 * Where each repo folder lands in the live demo: repo path to Playground path.
 *
 * @return {Map<string, string>} The folders.
 */
function liveFolders() {
	const folders = new Map();
	for (const step of live.steps) {
		const resource = step.themeData ?? step.pluginData ?? step.filesTree;
		if (step.step === 'writeFiles') {
			folders.set(resource.path, step.writeToPath);
		} else if (resource) {
			const kind = step.step === 'installTheme' ? 'themes' : 'plugins';
			folders.set(
				resource.path,
				`/wordpress/wp-content/${kind}/${step.options.targetFolderName}`
			);
		}
	}
	return folders;
}

describe('playground blueprints', () => {
	it('downloads everything from the main branch of the project repo', () => {
		const resources = live.steps
			.map((step) => step.themeData ?? step.pluginData ?? step.filesTree)
			.filter(Boolean);
		assert.equal(resources.length, 4);
		for (const resource of resources) {
			assert.equal(resource.resource, 'git:directory');
			assert.equal(resource.url, REPO);
			assert.equal(resource.ref, 'main');
		}
	});

	it('uses the same versions, constants, login and landing page', () => {
		for (const key of [
			'preferredVersions',
			'constants',
			'login',
			'landingPage',
		]) {
			assert.deepEqual(local[key], live[key], key);
		}
	});

	it('runs the same steps once the files are in place', () => {
		const afterDownloads = live.steps.filter(
			(step) => !DOWNLOADS.includes(step.step)
		);
		const localSteps = local.steps.filter(
			(step) => !step.step.startsWith('activate')
		);
		assert.deepEqual(localSteps, afterDownloads);
	});

	it('activates the theme and plugin the live demo installs', () => {
		const theme = live.steps.find((step) => step.step === 'installTheme');
		const plugin = live.steps.find((step) => step.step === 'installPlugin');
		assert.ok(
			local.steps.some(
				(step) =>
					step.step === 'activateTheme' &&
					step.themeFolderName === theme.options.targetFolderName
			)
		);
		assert.ok(
			local.steps.some(
				(step) =>
					step.step === 'activatePlugin' &&
					step.pluginPath.startsWith(
						`${plugin.options.targetFolderName}/`
					)
			)
		);
	});

	it('has npm run playground mount each folder where the live demo puts it', () => {
		const mounts = [
			...scripts.playground.matchAll(/--mount-dir (\S+) (\S+)/g),
		].map(([, from, to]) => [from, to]);
		assert.deepEqual(new Map(mounts), liveFolders());
		assert.match(
			scripts.playground,
			/--blueprint=playground\/blueprint-local\.json/
		);
	});
});
