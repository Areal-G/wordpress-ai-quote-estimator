/**
 * Page object for the estimate request block on /get-an-estimate/: the form,
 * its result and the states in between.
 */
import { expect } from '@playwright/test';

import { isNewEstimateResponse } from './rest';

export const ESTIMATE_PATH = '/get-an-estimate/';

/**
 * Chips can be radio inputs or toggle buttons; both read the same to a
 * visitor, so the tests accept either.
 *
 * @param {import('@playwright/test').Locator} group Fieldset of choices.
 * @param {string}                             name  Visible choice text.
 * @return {import('@playwright/test').Locator} The choice, when it is selected.
 */
export function selectedChoice(group, name) {
	return group
		.getByRole('radio', { name, checked: true })
		.or(group.getByRole('button', { name, pressed: true }));
}

/**
 * Picks a choice the way a visitor does, by clicking its label. The label's
 * own radio input covers the text, so clicking the text alone would land on
 * the input instead.
 *
 * @param {import('@playwright/test').Locator} group Fieldset of choices.
 * @param {string}                             name  Visible choice text.
 */
export async function choose(group, name) {
	const text = group.page().getByText(name, { exact: true });
	await group
		.locator('label', { has: text })
		.or(group.getByRole('button', { name, exact: true }))
		.click();
}

export class EstimatePage {
	/** @param {import('@playwright/test').Page} page */
	constructor(page) {
		this.page = page;

		this.projectTypes = page.getByRole('group', {
			name: 'Type of project',
		});
		this.description = page.getByRole('textbox', {
			name: 'Describe the job',
		});
		this.homeBuilt = page.getByRole('combobox', { name: 'Home built' });
		this.start = page.getByRole('combobox', { name: 'Start', exact: true });
		this.zip = page.getByRole('textbox', { name: 'ZIP code' });
		this.finishes = page.getByRole('group', { name: 'Finishes' });
		this.name = page.getByRole('textbox', { name: 'Your name' });
		this.email = page.getByRole('textbox', { name: 'Email', exact: true });
		this.phone = page.getByRole('textbox', { name: /^Phone/ });
		this.consent = page.getByRole('checkbox', {
			name: /Send my description to our estimating assistant/,
		});
		this.submit = page.getByRole('button', { name: 'Get my price range' });

		this.working = page.getByText(/^Pricing your/);
		this.resultHeading = page.getByRole('heading', {
			name: /^Your \w+ estimate/,
		});
		this.guidePrice = page.getByRole('region', { name: /^Guide price/ });
		// Wide screens show the lines as a table, small ones as a list with
		// short amounts and a total line under it. Only one of them is shown.
		this.items = page.getByRole('region', { name: "What's in it" });
		this.itemsTable = this.items.getByRole('table');
		this.itemRows = this.itemsTable
			.getByRole('row')
			.filter({ has: page.getByRole('cell') })
			.or(this.items.getByRole('listitem'))
			.or(
				this.items.getByRole('paragraph').filter({ hasText: /^Total/ })
			);
		this.moreLines = this.items.getByText(/^Show \d+ more lines?$/);
		this.updateRange = page.getByRole('button', {
			name: 'Update my range',
		});
		// Small screens ask the follow-up questions one at a time.
		this.nextQuestion = page.getByRole('button', { name: 'Next question' });
		// "Send it again" once a copy has gone out.
		this.emailCopy = page.getByRole('button', {
			name: /^(Email me this estimate|Send it again)$/,
		});
		// "We'll price this by hand instead", or "We'll check this one by
		// hand" when the home is outside the service area.
		this.byHandHeading = page.getByRole('heading', {
			name: /^We'll (price|check) this .*by hand/,
		});
		this.limitHeading = page.getByRole('heading', {
			name: /^That's \d+ estimates? in an hour/,
		});
		this.lastEstimate = page.getByRole('button', {
			name: 'See my last estimate',
		});
	}

	async goto() {
		await this.page.goto(ESTIMATE_PATH);
	}

	/**
	 * @param {string} question Legend of the follow-up question.
	 * @return {import('@playwright/test').Locator} Its fieldset.
	 */
	question(question) {
		return this.page.getByRole('group', { name: question });
	}

	/**
	 * @param {string|RegExp} text Text in the row, for example an item label.
	 * @return {import('@playwright/test').Locator} That row of the estimate.
	 */
	itemRow(text) {
		return this.itemRows.filter({ hasText: text });
	}

	/** Phones show the first lines only, behind a "Show more" summary. */
	async showAllLines() {
		if (await this.moreLines.isVisible()) {
			await this.moreLines.click();
		}
	}

	/** Whether the lines show as the wide table rather than the phone list. */
	async showsItemsTable() {
		return this.itemsTable.isVisible();
	}

	/**
	 * Checks each follow-up question is shown, moving on to the next one where
	 * the screen shows one at a time.
	 *
	 * @param {string[]} questions Legends, in order.
	 */
	async expectQuestions(questions) {
		for (const question of questions) {
			await expect(this.question(question)).toBeVisible();
			if (await this.nextQuestion.isVisible()) {
				await this.nextQuestion.click();
			}
		}
	}

	/** Moves through the questions until "Update my range" is shown. */
	async revealUpdateRange() {
		while (!(await this.updateRange.isVisible())) {
			await this.nextQuestion.click();
		}
	}

	/**
	 * Fills every field the way a visitor would.
	 *
	 * @param {Record<string, string>} request From `kitchenRequest()`.
	 */
	async fill(request) {
		await choose(this.projectTypes, request.projectType);
		await this.description.fill(request.description);
		await this.homeBuilt.selectOption({ label: request.homeBuilt });
		await this.start.selectOption({ label: request.start });
		await this.zip.fill(request.zip);
		await choose(this.finishes, request.finish);
		await this.name.fill(request.name);
		await this.email.fill(request.email);
		await this.phone.fill(request.phone);
		await this.consent.check();
	}

	/**
	 * Sends the form and waits for the API's answer.
	 *
	 * @return {Promise<import('@playwright/test').Response>} The answer.
	 */
	async send() {
		const response = this.page.waitForResponse(isNewEstimateResponse);
		await this.submit.click();
		return response;
	}

	/**
	 * Fills and sends a request that the stand-in prices as the galley
	 * kitchen, and waits until the result is on screen.
	 *
	 * @param {Record<string, string>} request From `kitchenRequest()`.
	 * @return {Promise<Record<string, unknown>>} The estimate the API returned.
	 */
	async getEstimate(request) {
		await this.goto();
		await this.fill(request);
		const response = await this.send();
		const estimate = await response.json();
		expect(estimate.status).toBe('estimate');
		await expect(this.resultHeading).toBeVisible();
		return estimate;
	}
}
