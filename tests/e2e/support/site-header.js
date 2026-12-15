/**
 * Page object for the theme's header: the desktop Services menu and the
 * phone menu.
 */

export const SERVICE_LINKS = [
	'Kitchen remodels',
	'Bathroom remodels',
	'Whole-home renovations',
];

/**
 * Menu links may carry a short description or a price after their name, so
 * links are matched on how their name starts.
 *
 * @param {string} name Link text.
 * @return {RegExp} Matches names that start with it.
 */
export function startingWith(name) {
	return new RegExp(`^${name}`);
}

export class SiteHeader {
	/** @param {import('@playwright/test').Page} page */
	constructor(page) {
		this.page = page;
		this.banner = page.getByRole('banner');
		this.servicesButton = this.banner.getByRole('button', {
			name: 'Services',
		});
		this.menuButton = this.banner.getByRole('button', { name: /menu/i });
		this.estimateLink = this.banner.getByRole('link', {
			name: 'Get an estimate',
			exact: true,
		});
		this.utilityStrip = this.banner.getByText(
			'Licensed, bonded and insured',
			{ exact: true }
		);
	}

	/**
	 * @param {string} name Link text.
	 * @return {import('@playwright/test').Locator} A link inside the header.
	 */
	link(name) {
		return this.banner.getByRole('link', { name: startingWith(name) });
	}

	/**
	 * The phone menu panel: whatever element the menu button controls.
	 *
	 * @return {Promise<import('@playwright/test').Locator>} The panel.
	 */
	async phoneMenu() {
		const id = await this.menuButton.getAttribute('aria-controls');
		return this.page.locator(`[id="${id}"]`);
	}

	/**
	 * @return {Promise<boolean>} Whether keyboard focus is in the phone menu
	 * or on the button that closes it.
	 */
	async focusIsInPhoneMenu() {
		const id = await this.menuButton.getAttribute('aria-controls');
		return this.page.evaluate((panelId) => {
			const panel = document.getElementById(panelId);
			const focused = panel.ownerDocument.activeElement;
			return (
				panel.contains(focused) ||
				focused.getAttribute('aria-controls') === panelId
			);
		}, id);
	}

	/** @return {Promise<boolean>} Whether the page behind the menu can scroll. */
	async pageScrollIsLocked() {
		return this.page.evaluate(() =>
			[document.documentElement, document.body].some((element) =>
				['hidden', 'clip'].includes(
					window.getComputedStyle(element).overflowY
				)
			)
		);
	}
}
