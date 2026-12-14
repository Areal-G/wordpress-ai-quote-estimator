/**
 * Lighthouse on the two pages most visitors land on, at desktop and mobile
 * settings, with Playwright's Chromium. Fails when any category scores under
 * 90.
 *
 * Usage: npm run test:lighthouse
 * WP_BASE_URL picks the site (default http://localhost:8640).
 * LIGHTHOUSE_CHANNEL picks another browser Playwright knows, such as chrome or
 * msedge, where the machine will not run Playwright's own Chromium build.
 */
import { createServer } from 'node:net';

import { chromium } from '@playwright/test';
import lighthouse, { desktopConfig } from 'lighthouse';

const BASE_URL = process.env.WP_BASE_URL || 'http://localhost:8640';
const PAGES = ['/', '/kitchen-remodels/'];
const CATEGORIES = ['performance', 'accessibility', 'best-practices', 'seo'];
const MINIMUM_SCORE = 90;

// Lighthouse's default config is the mobile one.
const FORM_FACTORS = { desktop: desktopConfig, mobile: undefined };

/** @return {Promise<number>} A port nothing is listening on. */
function freePort() {
	return new Promise((resolve, reject) => {
		const server = createServer();
		server.once('error', reject);
		server.listen(0, '127.0.0.1', () => {
			const { port } = server.address();
			server.close(() => resolve(port));
		});
	});
}

/**
 * @param {number} port     Chromium's remote debugging port.
 * @param {string} url      Page to audit.
 * @param {Object} [config] Lighthouse config; the mobile default when empty.
 * @return {Promise<Record<string, number>>} Score per category, 0 to 100.
 */
async function audit(port, url, config) {
	const { lhr } = await lighthouse(
		url,
		{ port, logLevel: 'error', onlyCategories: CATEGORIES },
		config
	);
	if (lhr.runtimeError) {
		throw new Error(`${url}: ${lhr.runtimeError.message}`);
	}
	return Object.fromEntries(
		CATEGORIES.map((id) => [
			id,
			Math.round((lhr.categories[id].score ?? 0) * 100),
		])
	);
}

const port = await freePort();
// The "chromium" channel runs Chromium's new headless mode, which Lighthouse
// expects; Chrome and Edge run it too.
const browser = await chromium.launch({
	channel: process.env.LIGHTHOUSE_CHANNEL || 'chromium',
	args: [`--remote-debugging-port=${port}`],
});

const failures = [];
try {
	for (const path of PAGES) {
		for (const [formFactor, config] of Object.entries(FORM_FACTORS)) {
			const url = new URL(path, BASE_URL).href;
			const scores = await audit(port, url, config);
			const line = CATEGORIES.map((id) => `${id} ${scores[id]}`).join(
				', '
			);
			process.stdout.write(`${path} (${formFactor}): ${line}\n`);
			for (const id of CATEGORIES) {
				if (scores[id] < MINIMUM_SCORE) {
					failures.push(
						`${path} (${formFactor}) ${id} ${scores[id]}`
					);
				}
			}
		}
	}
} finally {
	await browser.close();
}

if (failures.length) {
	process.stderr.write(`Under ${MINIMUM_SCORE}:\n${failures.join('\n')}\n`);
	process.exitCode = 1;
}
