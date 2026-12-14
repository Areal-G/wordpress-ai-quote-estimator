/**
 * Runs axe-core with the WCAG 2.2 AA rule set and fails with a readable list
 * of what broke and where.
 */
import { AxeBuilder } from '@axe-core/playwright';
import { expect } from '@playwright/test';

const WCAG_22_AA = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

/**
 * @param {import('@playwright/test').Page} page
 */
export async function expectNoAxeViolations(page) {
	const { violations } = await new AxeBuilder({ page })
		.withTags(WCAG_22_AA)
		.analyze();
	const readable = violations.map(
		(violation) =>
			`${violation.id}: ${violation.help} at ${violation.nodes
				.map((node) => node.target.join(' '))
				.join(', ')}`
	);
	expect(readable).toEqual([]);
}
