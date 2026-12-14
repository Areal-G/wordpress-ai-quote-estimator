/**
 * The first check that the stack serves the site: the front page answers and passes the WCAG 2.2 AA checks axe
 * can run.
 */
import { expect, test } from '@playwright/test';

import { expectNoAxeViolations } from './support/accessibility';

test('the front page answers 200 with no axe violations', async ({ page }) => {
	const response = await page.goto('/');

	expect(response?.status()).toBe(200);
	await expectNoAxeViolations(page);
});
