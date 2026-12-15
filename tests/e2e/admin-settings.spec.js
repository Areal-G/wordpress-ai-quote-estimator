/**
 * Estimates → Settings: saving, validating the webhook URL and sending a
 * test lead.
 */
import {
	CORE_ADMIN_EXCLUDES,
	expectNoAxeViolations,
} from './support/accessibility';
import { ADMIN_PATHS } from './support/admin';
import { adminTest as test, expect } from './support/fixtures';
import {
	OptionBackup,
	SETTINGS_OPTION,
	getSetting,
	getWebhookSecret,
} from './support/wp-cli';

const settings = new OptionBackup(SETTINGS_OPTION);

test.beforeEach(async ({ page }) => {
	await settings.save();
	await page.goto(ADMIN_PATHS.settings);
	await expect(
		page.getByRole('heading', { level: 1, name: 'Estimate settings' })
	).toBeVisible();
});

test.afterEach(async () => {
	await settings.restore();
});

test('saves a changed limit', async ({ page }) => {
	const perVisitor = page.getByRole('spinbutton', {
		name: /^Estimates per visitor/,
	});
	const changed = String(Number(await perVisitor.inputValue()) + 1);

	await perVisitor.fill(changed);
	await page.getByRole('button', { name: 'Save changes' }).click();

	await expect(page.getByText('Settings saved.')).toBeVisible();
	await page.reload();
	await expect(perVisitor).toHaveValue(changed);
	expect(String(await getSetting('visitor_limit'))).toBe(changed);
});

test('refuses a webhook URL that is not http or https', async ({ page }) => {
	const saved = await getSetting('webhook_url');

	await page
		.getByRole('textbox', { name: 'Webhook URL' })
		.fill('ftp://n8n.alderfinch.example/webhook/lead');
	await page.getByRole('button', { name: 'Save changes' }).click();

	const field = page.getByRole('textbox', { name: 'Webhook URL' });
	await expect(field).toHaveAttribute('aria-invalid', 'true');
	await expect(field).toHaveAccessibleDescription(
		/webhook URL.*https?:\/\//i
	);
	// The summary at the top links to the field.
	await page
		.getByRole('alert')
		.getByRole('link', { name: /webhook URL/i })
		.click();
	await expect(field).toBeFocused();
	expect(await getSetting('webhook_url')).toBe(saved);
});

test('Send a test lead shows how the webhook answered', async ({
	page,
	standIn,
}) => {
	await page.getByRole('button', { name: 'Send a test lead' }).click();

	await expect(
		page.getByText(/^Test lead sent\. The webhook answered 2\d\d\b/)
	).toBeVisible();
	const sends = await standIn.webhookSendsOf('AF-TEST');
	expect(sends).toHaveLength(1);
	expect(sends[0].headers['x-signature']).toMatch(/^sha256=[0-9a-f]{64}$/);
	expect(sends[0].headers['x-webhook-timestamp']).toMatch(/^\d+$/);
	expect(sends[0].headers['x-webhook-secret']).toBeUndefined();
});

test('the shared secret header mode sends X-Webhook-Secret for n8n', async ({
	page,
	standIn,
}) => {
	await page
		.getByRole('combobox', { name: 'How the webhook checks leads' })
		.selectOption({ label: 'Shared secret header (n8n Header Auth)' });
	await page.getByRole('button', { name: 'Save changes' }).click();
	await expect(page.getByText('Settings saved.')).toBeVisible();

	await page.getByRole('button', { name: 'Send a test lead' }).click();

	await expect(
		page.getByText(/^Test lead sent\. The webhook answered 2\d\d\b/)
	).toBeVisible();
	const [send] = await standIn.webhookSendsOf('AF-TEST');
	expect(send.headers['x-webhook-secret']).toBe(await getWebhookSecret());
	expect(send.headers['x-signature']).toBeUndefined();
});

test('a failing webhook is reported with its status', async ({
	page,
	standIn,
}) => {
	await standIn.setMode({ webhook: 'fail' });

	await page.getByRole('button', { name: 'Send a test lead' }).click();

	await expect(
		page.getByText(/The webhook answered [45]\d\d\b/)
	).toBeVisible();
});

test('has no WCAG 2.2 AA violations', async ({ page }) => {
	await expectNoAxeViolations(page, { exclude: CORE_ADMIN_EXCLUDES });
});
