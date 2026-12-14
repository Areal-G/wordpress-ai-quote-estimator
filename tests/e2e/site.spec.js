/**
 * Every public page: it answers, has one h1 and the right title, passes axe
 * and serves sized, lazy-loaded WebP photos.
 */
import { expectNoAxeViolations } from './support/accessibility';
import { expect, test } from './support/fixtures';
import { PUBLIC_PAGES } from './support/site-pages';

/**
 * Lists every image that would shift the layout, load too early or is not
 * WebP. SVG logos and icons are fine.
 *
 * @param {import('@playwright/test').Page} page
 * @return {Promise<string[]>} One line per problem.
 */
function imageProblems(page) {
	return page.evaluate(() =>
		Array.from(document.images).flatMap((image) => {
			const source = image.currentSrc || image.src;
			const problems = [];
			if (!image.getAttribute('width') || !image.getAttribute('height')) {
				problems.push(`${source} has no width and height`);
			}
			const top = image.getBoundingClientRect().top + window.scrollY;
			if (top > window.innerHeight && image.loading !== 'lazy') {
				problems.push(`${source} is below the fold but not lazy`);
			}
			if (/\.(jpe?g|png)(\?|$)/i.test(source)) {
				problems.push(`${source} is not WebP`);
			}
			return problems;
		})
	);
}

for (const { path, title, heading } of PUBLIC_PAGES) {
	test.describe(`page ${path}`, () => {
		test('renders with one h1 and its own title', async ({ page }) => {
			const response = await page.goto(path);

			expect(response.status()).toBe(200);
			await expect(page).toHaveTitle(title);
			const headings = page.getByRole('heading', { level: 1 });
			await expect(headings).toHaveCount(1);
			await expect(headings).toHaveText(heading ?? /\S/);
		});

		test('has no WCAG 2.2 AA violations', async ({ page }) => {
			await page.goto(path);

			await expectNoAxeViolations(page);
		});

		test('sizes its images and loads the lower ones lazily', async ({
			page,
		}) => {
			await page.goto(path);

			expect(await imageProblems(page)).toEqual([]);
		});
	});
}

test.describe('a missing page', () => {
	test('answers 404 with one h1 and a "not found" title', async ({
		page,
	}) => {
		const response = await page.goto('/no-such-page/');

		expect(response.status()).toBe(404);
		await expect(page).toHaveTitle(/Page not found/);
		await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
	});

	test('has no WCAG 2.2 AA violations', async ({ page }) => {
		await page.goto('/no-such-page/');

		await expectNoAxeViolations(page);
	});
});
