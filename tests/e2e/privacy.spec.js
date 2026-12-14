/**
 * Tools → Export Personal Data: a lead's email address brings back the
 * plugin's data for that person.
 */
import { ADMIN_PATHS } from './support/admin';
import { kitchenApiParams } from './support/estimate-data';
import { adminTest as test, expect } from './support/fixtures';
import { clearEstimateLimits, submitEstimate } from './support/wp-cli';

/**
 * @param {import('@playwright/test').Response} response
 * @return {boolean} Whether it is one page of one exporter's answer.
 */
function isExporterPage(response) {
	return (
		response.url().includes('/wp-admin/admin-ajax.php') &&
		(response.request().postData() ?? '').includes(
			'action=wp-privacy-export-personal-data'
		)
	);
}

test("a privacy export lists the lead's estimate data", async ({ page }) => {
	await clearEstimateLimits();
	const params = kitchenApiParams();
	const { reference } = await submitEstimate(params);
	const exporterPages = [];
	page.on('response', (response) => {
		if (isExporterPage(response)) {
			exporterPages.push(response.json());
		}
	});

	await page.goto(ADMIN_PATHS.privacyExport);
	await page
		.getByRole('textbox', { name: 'Username or email address' })
		.fill(params.email);
	await page
		.getByRole('checkbox', {
			name: /Send personal data export confirmation email/,
		})
		.uncheck();
	await page.getByRole('button', { name: 'Send Request' }).click();
	const request = page.getByRole('row').filter({ hasText: params.email });
	await request.hover();
	const downloading = page.waitForEvent('download');
	await request
		.getByRole('button', { name: 'Download personal data' })
		.click();
	await downloading;

	const items = (await Promise.all(exporterPages)).flatMap(
		(answer) => answer.data.data
	);
	const leadItems = items.filter((item) =>
		JSON.stringify(item.data).includes(reference)
	);
	expect(leadItems.length).toBeGreaterThan(0);
	expect(leadItems[0].group_id).toMatch(/^af-estimates/);
	expect(JSON.stringify(leadItems)).toContain(params.description);
});
