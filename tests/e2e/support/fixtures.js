/**
 * The suite's `test`: Playwright's own plus the stand-in server, the page
 * objects and, for admin tests, a browser already logged in as Sam.
 */
import path from 'node:path';
import { test as base } from '@playwright/test';

import { logIn } from './admin';
import { EstimatePage } from './estimate-page';
import { SiteHeader } from './site-header';
import { StandIn } from './stand-in';

export { expect } from '@playwright/test';

export const test = base.extend({
	/*
	 * Reset before and after every test, so one that switched the stand-in to
	 * "down" or "fail" never leaks that into the next.
	 */
	standIn: [
		async ({ request }, provide) => {
			const standIn = new StandIn(request);
			await standIn.reset();
			await provide(standIn);
			await standIn.reset();
		},
		{ auto: true },
	],

	estimatePage: async ({ page }, provide) => {
		await provide(new EstimatePage(page));
	},

	siteHeader: async ({ page }, provide) => {
		await provide(new SiteHeader(page));
	},
});

export const adminTest = test.extend({
	storageState: async ({ adminStorageState }, provide) => {
		await provide(adminStorageState);
	},

	// Log in once per worker through the real login form, then reuse the cookies.
	adminStorageState: [
		async ({ browser }, provide, workerInfo) => {
			const file = path.join(
				workerInfo.project.outputDir,
				'.auth',
				`sam-${workerInfo.workerIndex}.json`
			);
			const page = await browser.newPage({
				baseURL: workerInfo.project.use.baseURL,
			});
			await logIn(page);
			await page.context().storageState({ path: file });
			await page.close();
			await provide(file);
		},
		{ scope: 'worker' },
	],
});
