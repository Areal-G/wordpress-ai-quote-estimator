import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import {
	readDraft,
	readLastEstimate,
	saveDraft,
	saveLastEstimate,
} from '../lib/storage';
import {
	BAD_NONCE,
	INVALID_REQUEST,
	KITCHEN_ESTIMATE,
	NEEDS_DETAIL,
	NOT_A_JOB,
	PRICE_BY_HAND,
	RATE_LIMITED,
} from './fixtures/answers';
import {
	KITCHEN_DESCRIPTION,
	REST_URL,
	fillForm,
	mountFullForm,
	reply,
	sentBody,
	stubFetch,
} from './helpers';

const submit = (user) =>
	user.click(screen.getByRole('button', { name: 'Get my price range' }));

const errorFor = (control) => {
	const ids = (control.getAttribute('aria-describedby') ?? '').split(' ');
	return ids
		.map((id) => document.getElementById(id))
		.find((node) => node?.matches('[data-af-error]'));
};

describe('the server markup', () => {
	it('turns off browser validation in favor of the block’s own', () => {
		mountFullForm();
		expect(document.querySelector('form')).toHaveAttribute('novalidate');
	});

	it('hides the trap field from people and assistive technology', () => {
		mountFullForm();
		const trap = document.querySelector('[name="website"]');
		expect(trap.closest('[aria-hidden="true"]')).not.toBeNull();
		expect(trap).toHaveAttribute('tabindex', '-1');
	});
});

describe('checking the form before sending', () => {
	it('flags every missing field, focuses the first and sends nothing', async () => {
		const fetch = stubFetch();
		const user = userEvent.setup();
		mountFullForm();

		await submit(user);

		expect(fetch).not.toHaveBeenCalled();
		expect(screen.getByRole('radio', { name: 'Kitchen' })).toHaveFocus();
		for (const label of ['Describe the job', 'Your name', 'Email']) {
			expect(screen.getByLabelText(label)).toHaveAttribute(
				'aria-invalid',
				'true'
			);
		}
		const consent = screen.getByRole('checkbox');
		expect(consent).toHaveAttribute('aria-invalid', 'true');
		expect(errorFor(consent)).toHaveTextContent(
			'Check the box so we can send your description to our estimating assistant.'
		);
		expect(errorFor(screen.getByLabelText('Email'))).toHaveTextContent(
			'Enter an email address like name@example.com.'
		);
		expect(
			errorFor(screen.getByRole('group', { name: 'Type of project' }))
		).toHaveTextContent('Choose the type of project.');
	});

	it('lists the problems in a summary with links to the fields', async () => {
		stubFetch();
		const user = userEvent.setup();
		mountFullForm();

		await submit(user);

		const summary = document.querySelector('[data-af-summary]');
		expect(summary).toBeVisible();
		expect(
			within(summary).getByRole('heading', {
				name: 'Some details need another look.',
			})
		).toBeInTheDocument();
		await user.click(
			within(summary).getByRole('link', {
				name: 'Enter a 5-digit ZIP code.',
			})
		);
		expect(screen.getByLabelText('ZIP code')).toHaveFocus();
	});

	it('brings the summary into view before focusing the first field', async () => {
		stubFetch();
		const user = userEvent.setup();
		mountFullForm();
		const summary = document.querySelector('[data-af-summary]');
		const scrolled = vi.spyOn(summary, 'scrollIntoView');

		await submit(user);

		expect(scrolled).toHaveBeenCalledWith({ block: 'start' });
		expect(
			screen.getByRole('radio', { name: 'Kitchen' }).closest('fieldset')
		).toContainElement(document.activeElement);
	});

	it('clears a message once the field is fixed, without flagging untouched fields again', async () => {
		stubFetch();
		const user = userEvent.setup();
		mountFullForm();
		await submit(user);

		const description = screen.getByLabelText('Describe the job');
		await user.click(description);
		await user.paste(KITCHEN_DESCRIPTION);

		expect(description).not.toHaveAttribute('aria-invalid');
		expect(errorFor(description)).toBeUndefined();
		expect(description.getAttribute('aria-describedby')).toMatch(/-hint /);
		expect(screen.getByLabelText('Email')).toHaveAttribute(
			'aria-invalid',
			'true'
		);
	});

	it('counts characters as the visitor types', async () => {
		const user = userEvent.setup();
		mountFullForm();
		await user.type(screen.getByLabelText('Describe the job'), 'New sink');
		expect(document.querySelector('[data-af-count]')).toHaveTextContent(
			'8'
		);
	});
});

describe('keeping what was typed', () => {
	it('saves the draft as the visitor types, but not the consent tick', async () => {
		const user = userEvent.setup();
		mountFullForm();
		await fillForm(user);

		expect(readDraft()).toEqual({
			project_type: 'kitchen',
			description: KITCHEN_DESCRIPTION,
			home_built: '1960-1990',
			start: '3-months',
			zip: '98406',
			finish: 'mid',
			name: 'Jordan Reyes',
			email: 'jordan@example.com',
			phone: '',
		});
	});

	it('restores the draft after a reload and shows the form, not the last result', () => {
		saveDraft({
			project_type: 'bathroom',
			description: 'Walk-in shower',
			zip: '98403',
			finish: 'premium',
			home_built: 'not-a-value',
		});
		saveLastEstimate(KITCHEN_ESTIMATE);
		const root = mountFullForm();

		expect(root.dataset.afView).toBe('form');
		expect(screen.getByRole('radio', { name: 'Bathroom' })).toBeChecked();
		expect(screen.getByLabelText('Describe the job')).toHaveValue(
			'Walk-in shower'
		);
		expect(screen.getByLabelText('ZIP code')).toHaveValue('98403');
		expect(screen.getByRole('radio', { name: /Premium/ })).toBeChecked();
		expect(screen.getByLabelText('Home built')).toHaveValue('');
		expect(document.querySelector('[data-af-count]')).toHaveTextContent(
			'14'
		);
	});

	it('takes the project type from the address when there is no draft', () => {
		window.history.replaceState(
			null,
			'',
			'/get-an-estimate/?project_type=basement'
		);
		mountFullForm();
		expect(screen.getByRole('radio', { name: 'Basement' })).toBeChecked();
		window.history.replaceState(null, '', '/');
	});
});

describe('sending the request', () => {
	it('posts the request without a nonce for visitors and shows progress while it waits', async () => {
		let answer;
		const fetch = stubFetch(
			new Promise((resolve) => {
				answer = resolve;
			})
		);
		const user = userEvent.setup();
		const root = mountFullForm();
		await fillForm(user);
		await submit(user);

		expect(fetch).toHaveBeenCalledWith(
			REST_URL,
			expect.objectContaining({
				method: 'POST',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
				},
			})
		);
		expect(sentBody(fetch)).toEqual({
			project_type: 'kitchen',
			description: KITCHEN_DESCRIPTION,
			home_built: '1960-1990',
			start: '3-months',
			zip: '98406',
			finish: 'mid',
			name: 'Jordan Reyes',
			email: 'jordan@example.com',
			phone: '',
			consent: true,
			website: '',
		});

		expect(root.dataset.afView).toBe('working');
		expect(document.querySelector('[data-af-result]')).toHaveAttribute(
			'aria-busy',
			'true'
		);
		// The progress is announced from outside anything marked busy, which
		// screen readers may keep quiet until it is done.
		expect(
			document
				.querySelector('[data-af-live]')
				.closest('[aria-busy="true"]')
		).toBeNull();
		expect(
			screen.getByRole('heading', { name: 'Pricing your kitchen…' })
		).toHaveFocus();
		expect(document.querySelector('[data-af-live]')).toHaveTextContent(
			'Reading your description'
		);

		answer({ status: 200, json: () => Promise.resolve(KITCHEN_ESTIMATE) });
		await screen.findByRole('heading', {
			name: 'Your kitchen estimate, Jordan',
		});
		expect(document.querySelector('[data-af-result]')).toHaveAttribute(
			'aria-busy',
			'false'
		);
	});

	it('moves the progress steps on by the clock and announces each one', async () => {
		stubFetch(new Promise(() => {}));
		const user = userEvent.setup();
		mountFullForm();
		await fillForm(user);
		vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
		// A plain click: the progress card starts before the first await.
		screen.getByRole('button', { name: 'Get my price range' }).click();

		const steps = () => [
			...document.querySelectorAll('.af-estimate__progress li'),
		];
		const live = document.querySelector('[data-af-live]');
		expect(steps()[0]).toHaveAttribute('aria-current', 'step');

		vi.advanceTimersByTime(5000);
		expect(steps()[0]).toHaveClass('is-done');
		expect(steps()[1]).toHaveAttribute('aria-current', 'step');
		expect(live).toHaveTextContent('Matching it to our price book');

		vi.advanceTimersByTime(60000);
		expect(steps()[2]).toHaveClass('is-current');
		expect(live).toHaveTextContent('Adding it up');
	});

	it('sends the trap field as typed, so the server can spot bots', async () => {
		const fetch = stubFetch(reply(200, KITCHEN_ESTIMATE));
		const user = userEvent.setup();
		mountFullForm();
		await fillForm(user);
		document.querySelector('[name="website"]').value =
			'https://spam.example';
		await submit(user);
		expect(sentBody(fetch).website).toBe('https://spam.example');
	});
});

describe('answers other than an estimate', () => {
	it('asks for more detail on the description and keeps the text', async () => {
		stubFetch(reply(200, NEEDS_DETAIL));
		const user = userEvent.setup();
		const root = mountFullForm();
		await fillForm(user);
		await submit(user);

		const description = screen.getByLabelText('Describe the job');
		await waitFor(() => expect(description).toHaveFocus());
		expect(root.dataset.afView).toBe('form');
		expect(description).toHaveValue(KITCHEN_DESCRIPTION);
		expect(description).toHaveAttribute('aria-invalid', 'true');
		expect(errorFor(description)).toHaveTextContent(
			"What's changing, and roughly how big is the room? Two sentences is plenty."
		);
		expect(document.querySelector('[data-af-summary]')).not.toBeVisible();
		expect(document.querySelector('[data-af-live]')).toHaveTextContent(
			'Two sentences is plenty.'
		);
	});

	it('shows the server’s field messages for a 400', async () => {
		stubFetch(reply(400, INVALID_REQUEST));
		const user = userEvent.setup();
		mountFullForm();
		await fillForm(user);
		await submit(user);

		const description = screen.getByLabelText('Describe the job');
		await waitFor(() => expect(description).toHaveFocus());
		expect(errorFor(description)).toHaveTextContent(
			"Add a little more: what's changing and roughly how big the room is."
		);
		expect(errorFor(screen.getByLabelText('Email'))).toHaveTextContent(
			'Enter an email address like name@example.com.'
		);
		expect(
			screen.getByRole('heading', {
				name: 'Some details need another look.',
			})
		).toBeInTheDocument();
	});

	it('shows the not-a-job message above the form and keeps the text', async () => {
		stubFetch(reply(200, NOT_A_JOB));
		const user = userEvent.setup();
		mountFullForm();
		await fillForm(user);
		await submit(user);

		await screen.findByText(NOT_A_JOB.message);
		expect(
			screen.getByRole('heading', { name: 'Tell us about a renovation' })
		).toHaveFocus();
		expect(screen.getByLabelText('Describe the job')).toHaveValue(
			KITCHEN_DESCRIPTION
		);
	});

	it.each([
		[
			'unavailable',
			"We'll price this by hand instead",
			'Assistant unavailable',
			'AF-2026-0419',
		],
		[
			'site_limit',
			"We'll price this by hand instead",
			'A busy day',
			'AF-2026-0420',
		],
		[
			'outside_area',
			"We'll check this one by hand",
			'Outside our usual area',
			'AF-2026-0421',
		],
	])(
		'says a %s request will be priced by hand',
		async (reason, heading, tag, reference) => {
			vi.useFakeTimers({ toFake: ['Date'] });
			vi.setSystemTime(new Date('2026-12-14T09:00:00-08:00'));
			stubFetch(reply(200, PRICE_BY_HAND[reason]));
			const user = userEvent.setup();
			mountFullForm();
			await fillForm(user);
			await submit(user);

			const title = await screen.findByRole('heading', { name: heading });
			expect(title).toHaveFocus();
			const card = title.closest('section');
			expect(card).toHaveTextContent(tag);
			expect(card).toHaveTextContent(reference);
			expect(card).toHaveTextContent(
				'outside_area' === reason
					? 'by noon on Wednesday'
					: 'by noon tomorrow'
			);
			expect(
				within(card).getByRole('link', { name: 'Back to the site' })
			).toHaveAttribute('href', 'https://site/');
			expect(
				within(card).getByRole('link', { name: 'Call (253) 555-0142' })
			).toHaveAttribute('href', 'tel:2535550142');
			expect(
				document.querySelector('[aria-current="step"]')
			).toHaveTextContent('2 Request received');
			expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent(
				'Thanks, Jordan'
			);
			vi.useRealTimers();
		}
	);
});

describe('errors and limits', () => {
	it.each([
		['the plugin', BAD_NONCE],
		[
			'WordPress core',
			{
				code: 'rest_cookie_invalid_nonce',
				message: 'Cookie check failed',
				data: { status: 403 },
			},
		],
	])('asks for a reload when %s refuses the nonce', async (_source, body) => {
		stubFetch(reply(403, body));
		const reload = vi.fn();
		const user = userEvent.setup();
		mountFullForm({ reload });
		await fillForm(user);
		await submit(user);

		await screen.findByText(
			/This page has been open for a while\. Reload it and try again\./
		);
		expect(screen.queryByText(/Cookie check failed/)).toBeNull();
		expect(screen.getByLabelText('Describe the job')).toHaveValue(
			KITCHEN_DESCRIPTION
		);
		await user.click(
			screen.getByRole('button', { name: 'Reload the page' })
		);
		expect(reload).toHaveBeenCalledTimes(1);
	});

	it('gives the time to try again after a 429 and offers the last estimate', async () => {
		vi.useFakeTimers({ toFake: ['Date'] });
		const now = new Date('2026-12-14T15:19:00');
		vi.setSystemTime(now);
		saveLastEstimate(KITCHEN_ESTIMATE);
		stubFetch(reply(429, RATE_LIMITED));
		const user = userEvent.setup();
		mountFullForm();
		await fillForm(user);
		await submit(user);

		const heading = await screen.findByRole('heading', {
			name: "That's 5 estimates in an hour.",
		});
		expect(heading).toHaveFocus();
		const card = heading.closest('section');
		const at = new Intl.DateTimeFormat(undefined, {
			hour: 'numeric',
			minute: '2-digit',
		}).format(new Date(now.getTime() + 1260 * 1000));
		expect(card).toHaveTextContent(`you can ask again at ${at}.`);
		expect(
			within(card).getByRole('link', { name: 'Call (253) 555-0142' })
		).toHaveAttribute('href', 'tel:2535550142');

		await user.click(
			within(card).getByRole('button', { name: 'See my last estimate' })
		);
		expect(
			await screen.findByRole('heading', {
				name: 'Your kitchen estimate, Jordan',
			})
		).toHaveFocus();
		vi.useRealTimers();
	});

	it('rests the send button until the time the limit card gives', async () => {
		// Fake timers that still tick, so the queries' own polling keeps running.
		vi.useFakeTimers({ shouldAdvanceTime: true });
		stubFetch(reply(429, RATE_LIMITED));
		const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
		mountFullForm();
		await fillForm(user);
		await submit(user);
		await screen.findByRole('heading', {
			name: "That's 5 estimates in an hour.",
		});

		const button = screen.getByRole('button', {
			name: 'Get my price range',
		});
		const wait = RATE_LIMITED.data.retry_after * 1000;
		expect(button).toBeDisabled();
		vi.advanceTimersByTime(wait - 1000);
		expect(button).toBeDisabled();
		vi.advanceTimersByTime(2000);
		expect(button).toBeEnabled();
		vi.useRealTimers();
	});

	it('offers no last estimate when there is none', async () => {
		stubFetch(reply(429, RATE_LIMITED));
		const user = userEvent.setup();
		mountFullForm();
		await fillForm(user);
		await submit(user);

		const heading = await screen.findByRole('heading', {
			name: "That's 5 estimates in an hour.",
		});
		expect(
			within(heading.closest('section')).queryByRole('button', {
				name: 'See my last estimate',
			})
		).toBeNull();
		expect(readLastEstimate()).toBeNull();
	});

	it('keeps everything when the server can’t be reached, and tries again', async () => {
		const fetch = stubFetch(
			() => Promise.reject(new TypeError('Failed to fetch')),
			reply(200, KITCHEN_ESTIMATE)
		);
		const user = userEvent.setup();
		mountFullForm();
		await fillForm(user);
		await submit(user);

		const heading = await screen.findByRole('heading', {
			name: "We couldn't reach our server",
		});
		expect(heading).toHaveFocus();
		expect(screen.getByLabelText('Describe the job')).toHaveValue(
			KITCHEN_DESCRIPTION
		);
		expect(
			within(heading.closest('section')).getByRole('link', {
				name: 'Call (253) 555-0142',
			})
		).toBeInTheDocument();

		await user.click(screen.getByRole('button', { name: 'Try again' }));
		await screen.findByRole('heading', {
			name: 'Your kitchen estimate, Jordan',
		});
		expect(sentBody(fetch, 1)).toEqual(sentBody(fetch, 0));
	});

	it('says when the server failed', async () => {
		stubFetch(reply(500, null));
		const user = userEvent.setup();
		mountFullForm();
		await fillForm(user);
		await submit(user);
		await expect(
			screen.findByRole('heading', {
				name: 'Something went wrong on our side',
			})
		).resolves.toHaveFocus();
		expect(screen.getByLabelText('Describe the job')).toHaveValue(
			KITCHEN_DESCRIPTION
		);
	});
});
