/**
 * The estimate form before an answer: the home page card, validation, the
 * saved text, the working state and an expired nonce.
 */
import { expectNoAxeViolations } from './support/accessibility';
import { KITCHEN_DESCRIPTION, kitchenRequest } from './support/estimate-data';
import { ESTIMATE_PATH, choose, selectedChoice } from './support/estimate-page';
import { expect, test } from './support/fixtures';
import { isNewEstimateUrl } from './support/rest';
import { clearEstimateLimits } from './support/wp-cli';

test.beforeEach(async () => {
	await clearEstimateLimits();
});

test('the home page card carries the project and the text to the form', async ({
	page,
	estimatePage,
}) => {
	await page.goto('/');
	const card = page.getByRole('main');
	await choose(
		card.getByRole('group', { name: 'What are we renovating?' }),
		'Bathroom'
	);
	const description =
		'Small bathroom, about 5 x 8 ft. Swap the tub for a walk-in shower and retile the floor.';
	await card
		.getByRole('textbox', { name: 'Describe the job in your own words' })
		.fill(description);

	await card.getByRole('button', { name: 'Get my price range' }).click();

	await expect(page).toHaveURL(new RegExp(ESTIMATE_PATH));
	await expect(
		selectedChoice(estimatePage.projectTypes, 'Bathroom')
	).toBeVisible();
	await expect(estimatePage.description).toHaveValue(description);
});

test('explains each field that needs fixing, without sending anything', async ({
	page,
	estimatePage,
}) => {
	const sent = [];
	page.on('request', (request) => {
		if (isNewEstimateUrl(request.url())) {
			sent.push(request);
		}
	});
	await estimatePage.goto();
	await choose(estimatePage.projectTypes, 'Kitchen');
	await estimatePage.description.fill('New kitchen');
	await estimatePage.email.fill('robin@');

	await estimatePage.submit.click();

	const { description, email, name, consent } = estimatePage;
	await expect(description).toBeFocused();
	await expect(description).toHaveAttribute('aria-invalid', 'true');
	await expect(description).toHaveAccessibleDescription(
		/Add a little more: what's changing and roughly how big the room is\./
	);
	await expect(email).toHaveAttribute('aria-invalid', 'true');
	await expect(email).toHaveAccessibleDescription(
		/Enter an email address like name@example\.com\./
	);
	await expect(name).toHaveAttribute('aria-invalid', 'true');
	await expect(consent).toHaveAttribute('aria-invalid', 'true');
	await expectNoAxeViolations(page);
	expect(sent).toEqual([]);
});

test('a fixed field loses its error', async ({ estimatePage }) => {
	await estimatePage.goto();
	await estimatePage.description.fill('New kitchen');
	await estimatePage.submit.click();
	await expect(estimatePage.description).toHaveAttribute(
		'aria-invalid',
		'true'
	);

	await estimatePage.description.fill(KITCHEN_DESCRIPTION);
	await estimatePage.submit.click();

	await expect(estimatePage.description).not.toHaveAttribute(
		'aria-invalid',
		'true'
	);
});

test('keeps what the visitor typed after a reload', async ({
	page,
	estimatePage,
}) => {
	await estimatePage.goto();
	await estimatePage.description.fill(KITCHEN_DESCRIPTION);

	await page.reload();

	await expect(estimatePage.description).toHaveValue(KITCHEN_DESCRIPTION);
});

test('shows its progress while the estimate is priced', async ({
	page,
	estimatePage,
}) => {
	let release;
	const held = new Promise((resolve) => {
		release = resolve;
	});
	await page.route(isNewEstimateUrl, async (route) => {
		await held;
		await route.continue();
	});
	await estimatePage.goto();
	await estimatePage.fill(kitchenRequest());

	await estimatePage.submit.click();

	await expect(estimatePage.working).toBeVisible();
	await expectNoAxeViolations(page);
	release();
	await expect(estimatePage.resultHeading).toBeVisible();
});

test('asks for a reload when the page has been open too long', async ({
	page,
	estimatePage,
}) => {
	await page.route(isNewEstimateUrl, async (route) => {
		await route.continue({
			headers: {
				...route.request().headers(),
				'x-wp-nonce': 'expired',
			},
		});
	});
	await estimatePage.goto();
	await estimatePage.fill(kitchenRequest());

	const response = await estimatePage.send();

	expect(response.status()).toBe(403);
	await expect(
		page.getByText(
			'This page has been open for a while. Reload it and try again.'
		)
	).toBeVisible();
	await expect(estimatePage.description).toHaveValue(KITCHEN_DESCRIPTION);
});
