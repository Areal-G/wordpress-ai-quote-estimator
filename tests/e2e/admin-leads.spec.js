/**
 * Estimates → Leads: the seeded leads, this month's numbers, the status
 * views, filters, search and the CSV export.
 */
import { readFile } from 'node:fs/promises';

import {
	CORE_ADMIN_EXCLUDES,
	expectNoAxeViolations,
} from './support/accessibility';
import { LeadsPage } from './support/admin';
import { kitchenApiParams } from './support/estimate-data';
import { adminTest as test, expect } from './support/fixtures';
import { clearEstimateLimits, submitEstimate } from './support/wp-cli';

/** Below this width WordPress's admin switches to its phone layout. */
const CORE_PHONE_ADMIN_WIDTH = 783;

const SEEDED_LEADS = [
	'Jordan Reyes',
	'Priya Natarajan',
	'Elena Sokolova',
	'Marcus Hill',
	'Tom and Ana Becker',
	'Wei Zhang',
	'K. Brandt',
	"Grace O'Neil",
];

const STATUS_VIEWS = [
	'All',
	'New',
	'Contacted',
	'Visit booked',
	'Won',
	'Lost',
	'Not a job',
];

/**
 * @param {import('@playwright/test').Locator} rows Table rows.
 * @param {string}                             text Text every row must hold.
 */
async function expectEveryRow(rows, text) {
	await expect(rows.first()).toBeVisible();
	for (const row of await rows.all()) {
		await expect(row).toContainText(text);
	}
}

test.beforeEach(async ({ page }) => {
	await new LeadsPage(page).goto();
});

test('finds every seeded lead', async ({ page }) => {
	const leads = new LeadsPage(page);

	for (const name of SEEDED_LEADS) {
		await test.step(name, async () => {
			await leads.searchFor(name);
			await expect(
				leads.rows.getByRole('link', { name, exact: true })
			).toBeVisible();
		});
	}
});

test("shows this month's numbers and a view per status", async ({ page }) => {
	for (const label of [
		'Leads this month',
		'Site visits booked',
		'Typical estimate',
		'Sent to webhook',
	]) {
		await expect(page.getByText(label, { exact: true })).toBeVisible();
	}
	for (const view of STATUS_VIEWS) {
		await expect(
			page.getByRole('link', { name: new RegExp(`^${view} \\(\\d+\\)`) })
		).toBeVisible();
	}
	await expectNoAxeViolations(page, { exclude: CORE_ADMIN_EXCLUDES });
});

test('a status view lists only leads with that status', async ({ page }) => {
	const leads = new LeadsPage(page);

	await page.getByRole('link', { name: /^Won \(\d+\)/ }).click();

	await expect(page).toHaveURL(/[?&]status=won\b/);
	await expectEveryRow(leads.rows, 'Won');
	await expect(
		leads.rows.getByRole('link', { name: 'Wei Zhang', exact: true })
	).toBeVisible();
});

test('filters by project type and by webhook result', async ({
	page,
	viewport,
}) => {
	test.skip(
		viewport.width < CORE_PHONE_ADMIN_WIDTH,
		'WordPress hides list-table filters below 782px, on every admin list.'
	);
	const leads = new LeadsPage(page);

	await leads.projectType.selectOption({ label: 'Bathroom' });
	await leads.filterButton.click();

	await expectEveryRow(leads.rows, 'Bathroom');

	await leads.projectType.selectOption({ label: 'All project types' });
	await leads.webhookStatus.selectOption({ label: 'Delivered' });
	await leads.filterButton.click();

	await expectEveryRow(leads.rows, 'Delivered');
});

test('exports the leads as CSV that a spreadsheet cannot run', async ({
	page,
}) => {
	await clearEstimateLimits();
	await submitEstimate(kitchenApiParams({ name: '=1+2 Hale' }));
	const leads = new LeadsPage(page);
	await leads.goto();

	const downloading = page.waitForEvent('download');
	await leads.exportCsv.click();
	const download = await downloading;

	expect(download.suggestedFilename()).toMatch(/\.csv$/);
	const csv = await readFile(await download.path(), 'utf8');
	const [header] = csv.split(/\r?\n/);
	expect(header).toMatch(/reference/i);
	expect(header).toMatch(/email/i);
	expect(csv).toContain('Wei Zhang');
	// A formula in a visitor's text is written as text, not run.
	expect(csv).toContain("'=1+2 Hale");
	expect(csv).not.toMatch(/(^|,)"?=1\+2/m);
});
