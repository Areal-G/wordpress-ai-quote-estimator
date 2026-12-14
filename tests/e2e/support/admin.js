/**
 * Logging in as Sam and page objects for the plugin's admin screens.
 */
import { expect } from '@playwright/test';

export const ADMIN_USER = process.env.AF_ADMIN_USER || 'sam';

export const ADMIN_PATHS = {
	leads: '/wp-admin/admin.php?page=af-estimates',
	priceBook: '/wp-admin/admin.php?page=af-estimates-price-book',
	settings: '/wp-admin/admin.php?page=af-estimates-settings',
	privacyExport: '/wp-admin/export-personal-data.php',
};

/**
 * Logs in through wp-login.php with the seed's credentials.
 *
 * @param {import('@playwright/test').Page} page
 */
export async function logIn(page) {
	const password = process.env.AF_ADMIN_PASSWORD;
	if (!password) {
		throw new Error(
			`Set AF_ADMIN_PASSWORD to the password the seed gave "${ADMIN_USER}".`
		);
	}
	await page.goto('/wp-login.php');
	await page
		.getByRole('textbox', { name: 'Username or Email Address' })
		.fill(ADMIN_USER);
	await page.getByLabel('Password', { exact: true }).fill(password);
	await page.getByRole('button', { name: 'Log In' }).click();
	await page.waitForURL('**/wp-admin/**');
}

export class LeadsPage {
	/** @param {import('@playwright/test').Page} page */
	constructor(page) {
		this.page = page;
		this.heading = page.getByRole('heading', { name: 'Leads', level: 1 });
		// Name is the list's primary column, the one WordPress keeps on phones.
		this.table = page.getByRole('table').filter({
			has: page.getByRole('columnheader', { name: /^Name/ }),
		});
		// Header rows hold WordPress's "Select All" checkbox in a cell too.
		this.rows = this.table.getByRole('row').filter({
			hasNot: page.getByRole('columnheader'),
		});
		this.search = page.getByRole('searchbox', { name: 'Search leads' });
		this.searchButton = page.getByRole('button', { name: 'Search leads' });
		this.projectType = page.getByRole('combobox', { name: 'Project type' });
		this.webhookStatus = page.getByRole('combobox', { name: 'Webhook' });
		this.filterButton = page.getByRole('button', {
			name: 'Filter',
			exact: true,
		});
		this.exportCsv = page.getByRole('link', { name: 'Export CSV' });
	}

	async goto() {
		await this.page.goto(ADMIN_PATHS.leads);
		await expect(this.heading).toBeVisible();
	}

	/** @param {string} term Name, email or reference. */
	async searchFor(term) {
		await this.search.fill(term);
		await this.searchButton.click();
		await expect(this.search).toHaveValue(term);
	}

	/**
	 * Opens a lead's page from the list.
	 *
	 * @param {string} reference Estimate reference, for example AF-2026-0418.
	 * @param {string} name      The visitor's name, shown as the row's link.
	 */
	async open(reference, name) {
		await this.goto();
		await this.searchFor(reference);
		await this.rows.getByRole('link', { name, exact: true }).click();
	}
}

export class LeadPage {
	/** @param {import('@playwright/test').Page} page */
	constructor(page) {
		this.page = page;
		this.estimateTable = page.getByRole('table').filter({
			has: page.getByRole('columnheader', {
				name: 'Price book item',
			}),
		});
		this.webhookLog = page.getByRole('table').filter({
			has: page.getByRole('columnheader', { name: 'Endpoint' }),
		});
		this.webhookAttempts = this.webhookLog.getByRole('row').filter({
			hasNot: page.getByRole('columnheader'),
		});
		this.payload = page.getByText(/^Payload/);
		this.resendNow = page.getByRole('button', { name: 'Resend now' });
		this.status = page.getByRole('combobox', {
			name: 'Where is this lead?',
		});
		this.notes = page.getByRole('textbox', { name: 'Notes for the team' });
		this.save = page.getByRole('button', { name: 'Save', exact: true });
	}

	/**
	 * @param {string} name Section heading, for example "Sent to webhook".
	 * @return {import('@playwright/test').Locator} The heading.
	 */
	section(name) {
		return this.page.getByRole('heading', { name });
	}
}
