/**
 * The webhook: the n8n lead qualifier payload, its secret and signature, and
 * the WP-Cron retries after a failed send.
 */
import { createHmac } from 'node:crypto';

import { LeadPage, LeadsPage } from './support/admin';
import {
	KITCHEN_HIGH,
	KITCHEN_LOW,
	kitchenApiParams,
	kitchenRequest,
} from './support/estimate-data';
import { adminTest, expect, test } from './support/fixtures';
import {
	clearEstimateLimits,
	getSetting,
	runWebhookRetries,
	submitEstimate,
} from './support/wp-cli';

/**
 * @param {import('./support/stand-in').StandIn} standIn
 * @param {string}                               reference Estimate reference.
 * @return {Promise<import('./support/stand-in').RecordedCall[]>} Sends of that lead.
 */
async function sendsOf(standIn, reference) {
	const calls = await standIn.webhookCalls();
	return calls.filter(
		(call) => JSON.parse(call.body).estimate_id === reference
	);
}

test.beforeEach(async () => {
	await clearEstimateLimits();
});

test('an estimate reaches the intake as a signed n8n lead', async ({
	estimatePage,
	standIn,
}) => {
	const request = kitchenRequest();
	const estimate = await estimatePage.getEstimate(request);

	await expect
		.poll(async () => (await sendsOf(standIn, estimate.reference)).length)
		.toBe(1);
	const [send] = await sendsOf(standIn, estimate.reference);
	const secret = await getSetting('webhook_secret');
	const signature = createHmac('sha256', secret)
		.update(send.body)
		.digest('hex');

	expect(send.method).toBe('POST');
	expect(send.headers['content-type']).toMatch(/^application\/json/);
	expect(send.headers['x-webhook-secret']).toBe(secret);
	expect(send.headers['x-signature']).toBe(`sha256=${signature}`);
	expect(JSON.parse(send.body)).toEqual({
		name: request.name,
		email: request.email,
		company: '',
		phone: '',
		// Plain digits: the qualifier reads every digit in the field as one number.
		budget: String(KITCHEN_LOW),
		message: expect.stringMatching(/^Kitchen: Galley kitchen/),
		source: 'alder-finch-estimate',
		estimate_id: estimate.reference,
		estimate: {
			low: KITCHEN_LOW,
			high: KITCHEN_HIGH,
			currency: 'USD',
			pricing: 'ai',
		},
	});
});

adminTest(
	'a failed send is retried from WP-Cron and every attempt is logged',
	async ({ page, standIn }) => {
		await standIn.setMode({ webhook: 'fail' });
		const params = kitchenApiParams();
		const lead = await submitEstimate(params);
		await expect
			.poll(async () => (await sendsOf(standIn, lead.reference)).length)
			.toBe(1);

		const leadPage = new LeadPage(page);
		await new LeadsPage(page).open(lead.reference, params.name);

		await expect(page.getByText(/^Retrying/)).toBeVisible();
		await expect(leadPage.webhookAttempts).toHaveCount(1);

		await standIn.setMode({ webhook: 'ok' });
		await runWebhookRetries();

		await expect
			.poll(async () => (await sendsOf(standIn, lead.reference)).length)
			.toBe(2);
		await page.reload();
		await expect(leadPage.webhookAttempts).toHaveCount(2);
		await expect(page.getByText(/^Delivered/)).toBeVisible();
	}
);
