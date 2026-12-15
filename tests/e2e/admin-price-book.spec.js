/**
 * Estimates → Price book: adding and editing an item, and refusing a low
 * price above the high one.
 */
import {
	CORE_ADMIN_EXCLUDES,
	expectNoAxeViolations,
} from './support/accessibility';
import { ADMIN_PATHS } from './support/admin';
import { adminTest as test, expect } from './support/fixtures';
import { OptionBackup, PRICE_BOOK_OPTION } from './support/wp-cli';

const priceBook = new OptionBackup(PRICE_BOOK_OPTION);

/**
 * @param {import('@playwright/test').Page} page
 * @return {import('@playwright/test').Locator} Rows of the price book table.
 */
function itemRows(page) {
	return page
		.getByRole('table')
		.filter({ has: page.getByRole('columnheader', { name: 'Key' }) })
		.getByRole('row');
}

/**
 * Sets an item's prices in the open item form and saves it.
 *
 * @param {import('@playwright/test').Page} page
 * @param {number}                          low  Unit price, low end.
 * @param {number}                          high Unit price, high end.
 */
async function savePrices(page, low, high) {
	await page
		.getByRole('spinbutton', { name: 'Low', exact: true })
		.fill(String(low));
	await page
		.getByRole('spinbutton', { name: 'High', exact: true })
		.fill(String(high));
	await page.getByRole('button', { name: 'Save item' }).click();
}

test.beforeEach(async ({ page }) => {
	await priceBook.save();
	await page.goto(ADMIN_PATHS.priceBook);
});

test.afterEach(async () => {
	await priceBook.restore();
});

test('lists the items with their keys and prices', async ({ page }) => {
	const cabinets = itemRows(page).filter({ hasText: 'cab.semi' });

	await expect(cabinets).toContainText(
		'Semi\u2011custom cabinets, installed'
	);
	await expect(cabinets).toContainText('$600');
	await expect(cabinets).toContainText('$800');
	await expectNoAxeViolations(page, { exclude: CORE_ADMIN_EXCLUDES });
});

test('adds an item and edits its price', async ({ page }) => {
	const key = 'shelf.open';

	await page.getByRole('link', { name: 'Add item' }).click();
	await expectNoAxeViolations(page, { exclude: CORE_ADMIN_EXCLUDES });
	await page.getByRole('textbox', { name: 'Key' }).fill(key);
	await page
		.getByRole('textbox', { name: 'Item' })
		.fill('Open shelving, installed');
	await page.getByRole('combobox', { name: 'Unit' }).selectOption('each');
	await page
		.getByRole('group', { name: 'Used for' })
		.getByRole('checkbox', { name: 'Kitchen' })
		.check();
	await page.getByRole('spinbutton', { name: 'Most per estimate' }).fill('4');
	await savePrices(page, 300, 450);

	const row = itemRows(page).filter({ hasText: key });
	await expect(row).toContainText('Open shelving, installed');
	await expect(row).toContainText('$450');

	await row.getByRole('link', { name: /^Edit/ }).click();
	await savePrices(page, 300, 500);

	await expect(row).toContainText('$500');
});

test('refuses a low price above the high price', async ({ page }) => {
	const row = itemRows(page).filter({ hasText: 'cab.semi' });
	await row.getByRole('link', { name: /^Edit/ }).click();

	await savePrices(page, 900, 800);

	const low = page.getByRole('spinbutton', { name: 'Low', exact: true });
	await expect(low).toHaveAttribute('aria-invalid', 'true');
	await expect(low).toHaveAccessibleDescription(/high/i);
	await page.goto(ADMIN_PATHS.priceBook);
	await expect(row).toContainText('$600');
});
