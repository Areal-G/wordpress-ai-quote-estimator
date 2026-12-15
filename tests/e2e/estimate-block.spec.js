/**
 * The estimate block's own promises: what each page downloads, the error
 * summary below the sticky header, the chosen chip in Windows contrast themes
 * and the phone question stepper.
 */
import { expectNoAxeViolations } from './support/accessibility';
import { KITCHEN_QUESTIONS, kitchenRequest } from './support/estimate-data';
import { choose } from './support/estimate-page';
import { expect, test } from './support/fixtures';
import { clearEstimateLimits } from './support/wp-cli';

const BLOCK_ASSETS = /\/af-estimates\/build\/|\/wp-includes\/js\/dist\//;

/**
 * Collects the block's and core's script and style downloads while a page loads.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string}                          path Page to open.
 * @return {Promise<string[]>} File names, such as "handoff.js".
 */
async function downloadsOn(page, path) {
	const files = [];
	page.on('request', (request) => {
		const url = new URL(request.url());
		if (BLOCK_ASSETS.test(url.pathname)) {
			files.push(url.pathname.split('/').pop());
		}
	});
	await page.goto(path, { waitUntil: 'load' });
	return files;
}

test.beforeEach(async () => {
	await clearEstimateLimits();
});

test.describe('what each page downloads', () => {
	for (const path of ['/', '/kitchen-remodels/']) {
		test(`the card on ${path} loads only its small script`, async ({
			page,
		}) => {
			const files = await downloadsOn(page, path);

			expect(files).toContain('handoff.js');
			expect(files).not.toContain('form.js');
			expect(files).not.toContain('i18n.min.js');
			expect(files).not.toContain('hooks.min.js');
			// No script of the block's sits in the head.
			await expect(
				page.locator('head script[src*="af-estimates"]')
			).toHaveCount(0);
		});
	}

	test('the estimate page loads the full form, deferred in the footer', async ({
		page,
	}) => {
		const files = await downloadsOn(page, '/get-an-estimate/');

		expect(files).toContain('form.js');
		expect(files).not.toContain('handoff.js');
		await expect(
			page.locator('head script[src*="/wp-includes/js/dist/"]')
		).toHaveCount(0);
		await expect(
			page.locator('body script[src*="form.js"][defer]')
		).toHaveCount(1);
	});
});

test('the error summary shows below the sticky header', async ({
	page,
	estimatePage,
	siteHeader,
}) => {
	await estimatePage.goto();
	await estimatePage.submit.click();

	const summary = page.getByRole('heading', {
		name: 'Some details need another look.',
	});
	await expect(summary).toBeInViewport();
	const header = await siteHeader.banner.boundingBox();
	const heading = await summary.boundingBox();
	expect(heading.y).toBeGreaterThanOrEqual(header.y + header.height);
	await expect(
		estimatePage.projectTypes.getByRole('radio').first()
	).toBeFocused();
});

test('the chosen chip stands out in a Windows contrast theme', async ({
	page,
	estimatePage,
}) => {
	await page.emulateMedia({ forcedColors: 'active' });
	await estimatePage.goto();
	await choose(estimatePage.projectTypes, 'Kitchen');

	const background = (name) =>
		estimatePage.projectTypes
			.locator('label', { hasText: name })
			.evaluate(
				(label) => window.getComputedStyle(label).backgroundColor
			);
	expect(await background('Kitchen')).not.toBe(await background('Bathroom'));
});

test('the focus ring follows the site focus color', async ({
	page,
	estimatePage,
}) => {
	await estimatePage.goto();
	await page.addStyleTag({
		content: ':root { --af-focus-color: rgb(1, 2, 3); }',
	});
	await estimatePage.description.focus();
	await page.keyboard.press('Shift+Tab');

	const outline = (locator) =>
		locator.evaluate((node) => window.getComputedStyle(node).outlineColor);
	const chip = estimatePage.projectTypes
		.locator('label')
		.filter({ has: page.locator(':focus-visible') });
	expect(await outline(chip)).toBe('rgb(1, 2, 3)');
});

test('the phone stepper goes back without losing an answer', async ({
	page,
	estimatePage,
}, testInfo) => {
	test.skip(
		'phone' !== testInfo.project.name,
		'Wide screens show every question at once.'
	);
	await estimatePage.getEstimate(kitchenRequest());

	const questions = page.getByRole('region', { name: 'Tighten the range' });
	const first = estimatePage.question(KITCHEN_QUESTIONS[0]);
	await choose(first, 'Inside wall');
	await expect(
		questions.getByRole('button', { name: 'Clear and skip' })
	).toBeVisible();
	await questions.getByRole('button', { name: 'Next question' }).click();
	await expect(first).toBeHidden();

	await questions.getByRole('button', { name: 'Previous question' }).click();
	await expect(first).toBeVisible();
	await expect(
		first.getByRole('radio', { name: 'Inside wall' })
	).toBeChecked();
	await expectNoAxeViolations(page);
});
