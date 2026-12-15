/**
 * Every answer the estimate API can give, as the visitor sees it: a priced
 * estimate and its follow-ups, more detail needed, not a job, priced by hand
 * and the hourly limits.
 */
import { expectNoAxeViolations } from './support/accessibility';
import {
	DISCLOSURE,
	KITCHEN_LINES,
	KITCHEN_QUESTIONS,
	KITCHEN_RANGE,
	OFFER_DESCRIPTION,
	REFERENCE_PATTERN,
	SHORT_DESCRIPTION,
	kitchenRequest,
	priceRange,
} from './support/estimate-data';
import { choose, selectedChoice } from './support/estimate-page';
import { expect, test } from './support/fixtures';
import { isEstimateActionUrl } from './support/rest';
import {
	OptionBackup,
	SETTINGS_OPTION,
	backdateLeadEvents,
	clearEstimateLimits,
	updateSettings,
} from './support/wp-cli';

const PHONE = '(253) 555-0142';

test.beforeEach(async () => {
	await clearEstimateLimits();
});

test.describe('a priced estimate', () => {
	test('shows the range, every line, the questions and where it came from', async ({
		page,
		estimatePage,
	}) => {
		const request = kitchenRequest();

		const estimate = await estimatePage.getEstimate(request);

		expect(estimate.reference).toMatch(REFERENCE_PATTERN);
		await expect(estimatePage.resultHeading).toHaveText(
			`Your kitchen estimate, ${request.firstName}`
		);
		await expect(page.getByText(estimate.reference)).toBeVisible();
		await expect(estimatePage.guidePrice).toContainText(KITCHEN_RANGE);

		await estimatePage.showAllLines();
		// Eleven price-book lines, project management and the total.
		await expect(estimatePage.itemRows).toHaveCount(
			KITCHEN_LINES.length + 2
		);
		for (const line of KITCHEN_LINES) {
			await expect(estimatePage.itemRow(line)).toBeVisible();
		}
		await expect(
			estimatePage.itemRow('Recessed light, wired and installed')
		).toContainText('6');
		const management = estimatePage.itemRow(/Project management/);
		await expect(management).toContainText('12%');
		const total = estimatePage.itemRow(/^Total/);
		if (await estimatePage.showsItemsTable()) {
			await expect(management).toContainText('$3,250');
			await expect(management).toContainText('$4,572');
			await expect(total).toContainText('$30,300');
			await expect(total).toContainText('$42,700');
		} else {
			await expect(total).toContainText('$30.3–42.7K');
		}

		await estimatePage.expectQuestions(KITCHEN_QUESTIONS);
		await expect(
			page.getByText(/Asbestos test, if needed\W+\$350\s*–\s*\$600/)
		).toBeVisible();
		await expect(page.getByText(DISCLOSURE)).toBeVisible();
		await expect(
			page.getByText(`We sent a copy to ${request.email}.`)
		).toBeVisible();
		await expectNoAxeViolations(page);
	});

	test('answering a question and updating re-prices it', async ({
		page,
		estimatePage,
		standIn,
	}) => {
		const estimate = await estimatePage.getEstimate(kitchenRequest());
		const [fridgeQuestion] = KITCHEN_QUESTIONS;
		const fridge = estimatePage.question(fridgeQuestion);

		await choose(fridge, 'Inside wall');
		await expect(page.getByText('1 of 3 answered')).toBeVisible();
		await estimatePage.revealUpdateRange();
		const answered = page.waitForResponse((response) =>
			isEstimateActionUrl(response.url(), 'answers')
		);
		await estimatePage.updateRange.click();
		const response = await answered;

		expect(response.status()).toBe(200);
		expect(response.request().postDataJSON()).toEqual({
			token: estimate.token,
			answers: { [fridgeQuestion]: 'Inside wall' },
		});
		const repriced = await response.json();
		expect(repriced).toMatchObject({
			status: 'estimate',
			reference: estimate.reference,
			answers: { [fridgeQuestion]: 'Inside wall' },
		});
		await expect(estimatePage.guidePrice).toContainText(
			priceRange(repriced.low, repriced.high)
		);
		await expect(selectedChoice(fridge, 'Inside wall')).toBeVisible();

		const [, secondCall] = await standIn.messagesCalls();
		expect(secondCall.body).toContain('Inside wall');
	});

	test('emails another copy, at most once every 10 minutes', async ({
		page,
		estimatePage,
	}) => {
		const request = kitchenRequest();
		const estimate = await estimatePage.getEstimate(request);
		const emailed = async () => {
			const answer = page.waitForResponse((response) =>
				isEstimateActionUrl(response.url(), 'email')
			);
			await estimatePage.emailCopy.click();
			return answer;
		};

		// The request itself starts the 10 minutes: its email goes out right after.
		const tooSoon = await emailed();
		expect(tooSoon.status()).toBe(429);
		await expect(
			page.getByRole('status').filter({ hasText: /10 minutes/ })
		).toBeVisible();

		await backdateLeadEvents(estimate.reference, 11);
		const sent = await emailed();

		expect(sent.status()).toBe(200);
		expect(await sent.json()).toEqual({
			sent: true,
			email: request.email,
		});
		await expect(
			page.getByRole('status').filter({ hasText: request.email })
		).toBeVisible();
	});
});

test('asks for more detail and keeps the text', async ({
	page,
	estimatePage,
}) => {
	await estimatePage.goto();
	await estimatePage.fill(kitchenRequest({ description: SHORT_DESCRIPTION }));

	const response = await estimatePage.send();

	expect(await response.json()).toMatchObject({
		status: 'needs_detail',
	});
	await expect(estimatePage.description).toHaveAccessibleDescription(
		/Two sentences is plenty\./
	);
	await expect(estimatePage.description).toHaveValue(SHORT_DESCRIPTION);
	await expect(estimatePage.description).toBeFocused();
	await expectNoAxeViolations(page);
});

test('explains that an offer is not a renovation request', async ({
	page,
	estimatePage,
}) => {
	await estimatePage.goto();
	await estimatePage.fill(kitchenRequest({ description: OFFER_DESCRIPTION }));

	const response = await estimatePage.send();

	expect(await response.json()).toMatchObject({ status: 'not_a_job' });
	await expect(
		page.getByText(
			"This form is for renovation estimates. If you have a project in mind, tell us about it and we'll price it."
		)
	).toBeVisible();
	await expectNoAxeViolations(page);
});

test.describe('priced by hand', () => {
	/**
	 * @param {import('@playwright/test').Page}                page
	 * @param {import('./support/estimate-page').EstimatePage} estimatePage
	 * @param {Record<string, unknown>}                        answer       The API's answer.
	 */
	async function expectPricedByHand(page, estimatePage, answer) {
		expect(answer).toMatchObject({
			status: 'price_by_hand',
			reference: expect.stringMatching(REFERENCE_PATTERN),
			reply_by: expect.any(String),
		});
		await expect(estimatePage.byHandHeading).toBeVisible();
		await expect(page.getByText(answer.reference)).toBeVisible();
		await expect(page.getByText(/by noon/)).toBeVisible();
		await expectNoAxeViolations(page);
	}

	for (const [mode, what] of [
		['down', 'does not answer'],
		['refuse', 'declines the request'],
	]) {
		test(`when the assistant ${what}`, async ({
			page,
			estimatePage,
			standIn,
		}) => {
			await standIn.setMode({ messages: mode });
			await estimatePage.goto();
			await estimatePage.fill(kitchenRequest());

			const answer = await (await estimatePage.send()).json();

			expect(answer.reason).toBe('unavailable');
			await expectPricedByHand(page, estimatePage, answer);
		});
	}

	test('when the home is outside the service area', async ({
		page,
		estimatePage,
	}) => {
		await estimatePage.goto();
		await estimatePage.fill(kitchenRequest({ zip: '10001' }));

		const answer = await (await estimatePage.send()).json();

		expect(answer.reason).toBe('outside_area');
		await expectPricedByHand(page, estimatePage, answer);
	});
});

test.describe('hourly limits', () => {
	const settings = new OptionBackup(SETTINGS_OPTION);

	test.beforeEach(async () => {
		await settings.save();
	});

	test.afterEach(async () => {
		await settings.restore();
	});

	test('a visitor over the limit waits and can see the last estimate', async ({
		page,
		estimatePage,
	}) => {
		await updateSettings({ visitor_limit: 1 });
		await estimatePage.getEstimate(kitchenRequest());

		await estimatePage.goto();
		await estimatePage.fill(kitchenRequest());
		const response = await estimatePage.send();

		expect(response.status()).toBe(429);
		expect(await response.json()).toMatchObject({
			code: 'af_rate_limited',
			data: { status: 429, limit: 1, retry_after: expect.any(Number) },
		});
		await expect(estimatePage.limitHeading).toHaveText(
			/^That's 1 estimate in an hour/
		);
		await expect(
			page.getByText(/ask again at \d{1,2}:\d{2}\s?[ap]m/i)
		).toBeVisible();
		await expect(
			page.getByRole('main').getByRole('link', { name: `Call ${PHONE}` })
		).toHaveAttribute('href', /^tel:/);
		await expectNoAxeViolations(page);

		await estimatePage.lastEstimate.click();

		await expect(estimatePage.resultHeading).toBeVisible();
		await expect(estimatePage.guidePrice).toContainText(KITCHEN_RANGE);
	});

	test('the whole site over its limit saves the request to price by hand', async ({
		page,
		estimatePage,
	}) => {
		await updateSettings({ site_limit: 1 });
		await estimatePage.getEstimate(kitchenRequest());

		await estimatePage.goto();
		await estimatePage.fill(kitchenRequest());
		const answer = await (await estimatePage.send()).json();

		expect(answer).toMatchObject({
			status: 'price_by_hand',
			reason: 'site_limit',
		});
		await expect(estimatePage.byHandHeading).toBeVisible();
		await expect(page.getByText(answer.reference)).toBeVisible();
	});
});
