/**
 * The header: the Services menu on desktop, the sticky bar and the phone menu.
 */
import { expect, test } from './support/fixtures';
import { SERVICE_LINKS, startingWith } from './support/site-header';

const DESKTOP_MIN_WIDTH = 1024;

test.describe('on desktop', () => {
	test.skip(
		({ viewport }) => viewport.width < DESKTOP_MIN_WIDTH,
		'The Services menu is the desktop header.'
	);

	test.beforeEach(async ({ page }) => {
		await page.goto('/');
	});

	test('Services opens on click and closes on a second click', async ({
		siteHeader,
	}) => {
		const { servicesButton } = siteHeader;
		await expect(servicesButton).toHaveAttribute('aria-expanded', 'false');
		await expect(siteHeader.link(SERVICE_LINKS[0])).toBeHidden();

		await servicesButton.click();

		await expect(servicesButton).toHaveAttribute('aria-expanded', 'true');
		for (const name of SERVICE_LINKS) {
			await expect(siteHeader.link(name)).toBeVisible();
		}

		await servicesButton.click();

		await expect(servicesButton).toHaveAttribute('aria-expanded', 'false');
		await expect(siteHeader.link(SERVICE_LINKS[0])).toBeHidden();
	});

	test('Services works from the keyboard and Esc returns focus', async ({
		page,
		siteHeader,
	}) => {
		const { servicesButton } = siteHeader;
		await servicesButton.focus();

		await page.keyboard.press('Enter');

		await expect(servicesButton).toHaveAttribute('aria-expanded', 'true');
		await page.keyboard.press('Tab');
		await expect(siteHeader.link(SERVICE_LINKS[0])).toBeFocused();

		await page.keyboard.press('Escape');

		await expect(servicesButton).toHaveAttribute('aria-expanded', 'false');
		await expect(servicesButton).toBeFocused();
		await expect(siteHeader.link(SERVICE_LINKS[0])).toBeHidden();
	});

	test('a click outside closes Services', async ({
		page,
		siteHeader,
		viewport,
	}) => {
		await siteHeader.servicesButton.click();
		await expect(siteHeader.link(SERVICE_LINKS[0])).toBeVisible();

		// The lower left corner is page content, well away from the menu.
		await page.mouse.click(5, viewport.height - 5);

		await expect(siteHeader.servicesButton).toHaveAttribute(
			'aria-expanded',
			'false'
		);
		await expect(siteHeader.link(SERVICE_LINKS[0])).toBeHidden();
	});

	test('the bar stays on screen without the top strip after scrolling', async ({
		page,
		siteHeader,
	}) => {
		await expect(siteHeader.utilityStrip).toBeInViewport();

		await page.getByRole('contentinfo').scrollIntoViewIfNeeded();

		await expect(siteHeader.estimateLink).toBeInViewport();
		await expect(siteHeader.servicesButton).toBeInViewport();
		await expect(siteHeader.utilityStrip).not.toBeInViewport();
	});
});

test.describe('the current page', () => {
	/**
	 * The desktop bar and the phone menu may each print the link, so every
	 * copy of it is checked, shown or not.
	 *
	 * @param {import('./support/site-header').SiteHeader} siteHeader
	 * @param {string}                                     name       Link text.
	 * @return {Promise<import('@playwright/test').Locator[]>} Every copy.
	 */
	async function headerLinks(siteHeader, name) {
		const links = await siteHeader.banner
			.getByRole('link', {
				name: startingWith(name),
				includeHidden: true,
			})
			.all();
		expect(links.length).toBeGreaterThan(0);
		return links;
	}

	test('is marked in the header', async ({ page, siteHeader }) => {
		await page.goto('/our-work/');

		for (const link of await headerLinks(siteHeader, 'Our work')) {
			await expect(link).toHaveAttribute('aria-current', 'page');
		}
		for (const link of await headerLinks(siteHeader, 'Prices')) {
			await expect(link).not.toHaveAttribute('aria-current', 'page');
		}
	});

	test('is marked inside Services on a service page', async ({
		page,
		siteHeader,
	}) => {
		await page.goto('/kitchen-remodels/');

		for (const link of await headerLinks(siteHeader, 'Kitchen remodels')) {
			await expect(link).toHaveAttribute('aria-current', 'page');
		}
	});
});

test.describe('on a phone', () => {
	test.skip(
		({ viewport }) => viewport.width >= DESKTOP_MIN_WIDTH,
		'The menu button is the phone header.'
	);

	test.beforeEach(async ({ page }) => {
		await page.goto('/');
	});

	test('the menu opens with every page and the estimate link', async ({
		siteHeader,
	}) => {
		const { menuButton } = siteHeader;
		await expect(menuButton).toHaveAttribute('aria-expanded', 'false');

		await menuButton.click();

		await expect(menuButton).toHaveAttribute('aria-expanded', 'true');
		const menu = await siteHeader.phoneMenu();
		for (const name of [
			...SERVICE_LINKS,
			'Our work',
			'Prices',
			'About',
			'Get an estimate',
		]) {
			await expect(menu.getByRole('link', { name })).toBeVisible();
		}
		await expect(
			menu.getByRole('link', { name: /Call \(253\) 555-0142/ })
		).toHaveAttribute('href', /^tel:/);
	});

	test('the open menu keeps focus inside and locks the page', async ({
		page,
		siteHeader,
	}) => {
		await siteHeader.menuButton.click();
		await expect(siteHeader.menuButton).toHaveAttribute(
			'aria-expanded',
			'true'
		);

		await expect.poll(() => siteHeader.pageScrollIsLocked()).toBe(true);
		const menu = await siteHeader.phoneMenu();
		const stops = await menu.getByRole('link').count();
		for (let press = 0; press <= stops + 1; press++) {
			await page.keyboard.press('Tab');
			expect(await siteHeader.focusIsInPhoneMenu()).toBe(true);
		}
		await siteHeader.menuButton.focus();
		await page.keyboard.press('Shift+Tab');
		expect(await siteHeader.focusIsInPhoneMenu()).toBe(true);
	});

	test('Esc closes the menu, returns focus and unlocks the page', async ({
		page,
		siteHeader,
	}) => {
		await siteHeader.menuButton.click();
		await expect(await siteHeader.phoneMenu()).toBeVisible();

		await page.keyboard.press('Escape');

		await expect(siteHeader.menuButton).toHaveAttribute(
			'aria-expanded',
			'false'
		);
		await expect(siteHeader.menuButton).toBeFocused();
		await expect(await siteHeader.phoneMenu()).toBeHidden();
		await expect.poll(() => siteHeader.pageScrollIsLocked()).toBe(false);
	});
});
