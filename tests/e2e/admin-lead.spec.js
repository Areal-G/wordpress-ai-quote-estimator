/**
 * One lead's page: the request, the estimate with its price-book keys, the
 * webhook log and payload, status and notes, and Resend now.
 */
import {
	CORE_ADMIN_EXCLUDES,
	expectNoAxeViolations,
} from './support/accessibility';
import { LeadPage, LeadsPage } from './support/admin';
import {
	KITCHEN_KEYS,
	KITCHEN_RANGE,
	kitchenApiParams,
} from './support/estimate-data';
import { adminTest, expect } from './support/fixtures';
import {
	clearEstimateLimits,
	sendDueWebhooks,
	submitEstimate,
} from './support/wp-cli';

const test = adminTest.extend({
	// A new lead for each test, opened from the leads list.
	lead: async ({ page }, provide) => {
		await clearEstimateLimits();
		const params = kitchenApiParams();
		const { reference } = await submitEstimate(params);
		await sendDueWebhooks();
		await new LeadsPage(page).open(reference, params.name);
		await provide({ ...params, reference });
	},
});

test('shows the request, the estimate and what went to the webhook', async ({
	page,
	lead,
}) => {
	const leadPage = new LeadPage(page);

	await expect(
		page.getByRole('heading', { level: 1, name: new RegExp(lead.name) })
	).toContainText(lead.reference);
	await expect(
		page.getByText(lead.description, { exact: true })
	).toBeVisible();
	await expect(
		page.getByRole('link', { name: lead.email, exact: true })
	).toHaveAttribute('href', `mailto:${lead.email}`);
	await expect(
		page.getByRole('heading', { name: /^Estimate/ })
	).toContainText(KITCHEN_RANGE);
	for (const key of KITCHEN_KEYS) {
		await expect(leadPage.estimateTable).toContainText(key);
	}

	await expect(leadPage.section('Sent to webhook')).toBeVisible();
	await expect(leadPage.webhookAttempts).toHaveCount(1);
	await expect(leadPage.webhookAttempts).toContainText(/\b2\d\d\b/);
	await leadPage.payload.click();
	await expect(
		page.getByText(new RegExp(`"estimate_id":\\s*"${lead.reference}"`))
	).toBeVisible();
	await expectNoAxeViolations(page, { exclude: CORE_ADMIN_EXCLUDES });
});

test('saves the status and the notes', async ({ page, lead }) => {
	const leadPage = new LeadPage(page);
	const note = 'Called, left a voicemail. Try again Tuesday.';
	await expect(page.getByRole('heading', { level: 1 })).toContainText(
		lead.reference
	);

	await leadPage.status.selectOption({ label: 'Contacted' });
	await leadPage.notes.fill(note);
	await leadPage.save.click();

	await expect(page.getByText(/saved/i)).toBeVisible();
	await page.reload();
	await expect(leadPage.status).toHaveValue('contacted');
	await expect(leadPage.notes).toHaveValue(note);
});

test('Resend now sends the lead again and logs the attempt', async ({
	page,
	standIn,
	lead,
}) => {
	const leadPage = new LeadPage(page);
	await expect(leadPage.webhookAttempts).toHaveCount(1);
	await standIn.reset();

	await leadPage.resendNow.click();

	await expect(leadPage.webhookAttempts).toHaveCount(2);
	expect(await standIn.webhookSendsOf(lead.reference)).toHaveLength(1);
});
