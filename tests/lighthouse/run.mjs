/**
 * Lighthouse on the pages visitors land on and the estimate page, at desktop
 * and mobile settings, with Playwright's Chromium. Fails when any category
 * scores under 90 or a page goes over one of the budgets below.
 *
 * Usage: npm run test:lighthouse
 * WP_BASE_URL picks the site (default http://localhost:8640, or WP_PORT).
 * LIGHTHOUSE_CHANNEL picks another browser Playwright knows, such as chrome or
 * msedge, where the machine will not run Playwright's own Chromium build.
 */
import { createServer } from 'node:net';

import { chromium } from '@playwright/test';
import lighthouse, { desktopConfig } from 'lighthouse';

const BASE_URL =
	process.env.WP_BASE_URL ||
	`http://localhost:${process.env.WP_PORT || 8640}`;
const PAGES = ['/', '/kitchen-remodels/', '/get-an-estimate/', '/our-work/'];
const CATEGORIES = ['performance', 'accessibility', 'best-practices', 'seo'];
const MINIMUM_SCORE = 90;

/**
 * Upper limits per page, under Lighthouse's own throttling: Google's "good"
 * Core Web Vitals thresholds, and a page weight that leaves room for the
 * heaviest page (Our work, about 500 KiB on phones).
 */
const BUDGETS = [
	{
		audit: 'largest-contentful-paint',
		label: 'LCP',
		max: 2500,
		unit: 'ms',
	},
	{ audit: 'cumulative-layout-shift', label: 'CLS', max: 0.1, unit: '' },
	{ audit: 'total-blocking-time', label: 'TBT', max: 200, unit: 'ms' },
	{
		audit: 'total-byte-weight',
		label: 'Page weight',
		max: 600 * 1024,
		unit: 'B',
	},
];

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
 * @return {Promise<{scores: Record<string, number>, metrics: Record<string, number>}>}
 *     Score per category, 0 to 100, and the budgeted measurements.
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
	return {
		scores: Object.fromEntries(
			CATEGORIES.map((id) => [
				id,
				Math.round((lhr.categories[id].score ?? 0) * 100),
			])
		),
		metrics: Object.fromEntries(
			BUDGETS.map(({ audit: id }) => [id, lhr.audits[id].numericValue])
		),
	};
}

/**
 * @param {number} value A measurement.
 * @param {string} unit  Its unit.
 * @return {string} For the report, such as "1840 ms" or "412 KiB".
 */
function formatMeasurement(value, unit) {
	if (unit === 'B') {
		return `${Math.round(value / 1024)} KiB`;
	}
	return unit ? `${Math.round(value)} ${unit}` : value.toFixed(3);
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
			const { scores, metrics } = await audit(port, url, config);
			const page = `${path} (${formFactor})`;
			const line = [
				...CATEGORIES.map((id) => `${id} ${scores[id]}`),
				...BUDGETS.map(
					({ audit: id, label, unit }) =>
						`${label} ${formatMeasurement(metrics[id], unit)}`
				),
			].join(', ');
			process.stdout.write(`${page}: ${line}\n`);
			for (const id of CATEGORIES) {
				if (scores[id] < MINIMUM_SCORE) {
					failures.push(
						`${page} ${id} ${scores[id]}, under ${MINIMUM_SCORE}`
					);
				}
			}
			for (const { audit: id, label, max, unit } of BUDGETS) {
				if (metrics[id] > max) {
					failures.push(
						`${page} ${label} ${formatMeasurement(metrics[id], unit)}, over ${formatMeasurement(max, unit)}`
					);
				}
			}
		}
	}
} finally {
	await browser.close();
}

if (failures.length) {
	process.stderr.write(`Over budget:\n${failures.join('\n')}\n`);
	process.exitCode = 1;
}
