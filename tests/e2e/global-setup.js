/**
 * Runs once before the browser tests: checks that the stack is up and puts the stand-in server back to normal,
 * so a run never starts with an outage left over from an earlier one.
 */
import { request } from '@playwright/test';

const STAND_IN_URL = process.env.AF_STAND_IN_URL || 'http://localhost:8641';
const START_HINT =
	'Start the stack first: docker compose up -d --wait && docker compose run --rm cli';

/**
 * @param {import('@playwright/test').FullConfig} config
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
}
