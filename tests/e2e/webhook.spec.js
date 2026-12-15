/**
 * The webhook: the n8n lead qualifier payload, its timestamped signature, and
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
	getWebhookSecret,
	runWebhookRetries,
	sendDueWebhooks,
	submitEstimate,
} from './support/wp-cli';

test.beforeEach(async () => {
	await clearEstimateLimits();
});

test('an estimate reaches the intake as a signed n8n lead', async ({
	estimatePage,
	standIn,
}) => {
	const request = kitchenRequest();
	const estimate = await estimatePage.getEstimate(request);
	await sendDueWebhooks();

	const [send, ...others] = await standIn.webhookSendsOf(estimate.reference);
	expect(others).toEqual([]);
	const secret = await getWebhookSecret();
	const timestamp = send.headers['x-webhook-timestamp'];
	const signature = createHmac('sha256', secret)
		.update(`${timestamp}.${send.body}`)
		.digest('hex');

	expect(send.method).toBe('POST');
	expect(send.headers['content-type']).toMatch(/^application\/json/);
	expect(Math.abs(Date.now() / 1000 - Number(timestamp))).toBeLessThan(300);
	expect(send.headers['x-webhook-secret']).toBeUndefined();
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
		await sendDueWebhooks();
		expect(await standIn.webhookSendsOf(lead.reference)).toHaveLength(1);

		const leadPage = new LeadPage(page);
		await new LeadsPage(page).open(lead.reference, params.name);

		await expect(page.getByText(/^Retrying/)).toBeVisible();
		await expect(leadPage.webhookAttempts).toHaveCount(1);

		await standIn.setMode({ webhook: 'ok' });
		await runWebhookRetries();

		expect(await standIn.webhookSendsOf(lead.reference)).toHaveLength(2);
		await page.reload();
		await expect(leadPage.webhookAttempts).toHaveCount(2);
		await expect(page.getByText(/^Delivered/)).toBeVisible();
	}
);
