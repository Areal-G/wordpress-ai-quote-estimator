/**
 * Runs once before the browser tests: checks that the stack is up, puts the
 * stand-in server back to normal, so a run never starts with an outage left
 * over from an earlier one, and pauses the stack's cron runner.
 *
 * The function it returns runs after the last test (Playwright's global
 * teardown): it removes the leads, privacy requests and emails the tests made,
 * so the admin holds only the seeded leads again, and restarts the cron runner.
 */
import { request } from '@playwright/test';

import { markSite, pauseCron, restoreSite } from './support/cleanup';
import { STAND_IN_URL } from './support/stand-in';

const START_HINT =
	'Start the stack first: docker compose up -d --wait && docker compose run --rm cli (or npm run reset)';

/**
 * @param {import('@playwright/test').FullConfig} config
 * @return {Promise<() => Promise<void>>} The global teardown.
 */
export default async function globalSetup(config) {
	const { baseURL } = config.projects[0].use;
	const api = await request.newContext();

	try {
		const site = await api.get(baseURL, { failOnStatusCode: false });
		if (!site.ok()) {
			throw new Error(
				`WordPress answered ${site.status()} at ${baseURL}. ${START_HINT}`
			);
		}

		const reset = await api.post(`${STAND_IN_URL}/__reset`);
		if (!reset.ok()) {
			throw new Error(
				`The stand-in server answered ${reset.status()} at ${STAND_IN_URL}/__reset. ${START_HINT}`
			);
		}
	} catch (error) {
		if (error.message.includes('ECONNREFUSED')) {
			throw new Error(`${error.message}\n${START_HINT}`);
		}
		throw error;
	} finally {
		await api.dispose();
	}

	await pauseCron();
	const mark = await markSite();
	return () => restoreSite(mark);
}
