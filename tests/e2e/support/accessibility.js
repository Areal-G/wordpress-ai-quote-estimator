/**
 * Runs axe-core with the WCAG 2.2 AA rule set and fails with a readable list
 * of what broke and where.
 */
import { AxeBuilder } from '@axe-core/playwright';
import { expect } from '@playwright/test';

const WCAG_22_AA = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

/**
 * WordPress core's "Collapse Menu" button in the admin menu fails
 * label-content-name-mismatch (its accessible name differs from its visible
 * text). It is core's markup, not the plugin's, so admin checks leave out
 * that one element and nothing else.
 */
export const CORE_ADMIN_EXCLUDES = ['#collapse-button'];

/**
 * @param {import('@playwright/test').Page} page
 * @param {Object}                          [options]
 * @param {string[]}                        [options.exclude] CSS selectors axe skips.
 */
export async function expectNoAxeViolations(page, { exclude = [] } = {}) {
	let builder = new AxeBuilder({ page }).withTags(WCAG_22_AA);
	for (const selector of exclude) {
		builder = builder.exclude(selector);
	}
	const { violations } = await builder.analyze();
	const readable = violations.map(
		(violation) =>
			`${violation.id}: ${violation.help} at ${violation.nodes
				.map((node) => node.target.join(' '))
				.join(', ')}`
	);
	expect(readable).toEqual([]);
}
