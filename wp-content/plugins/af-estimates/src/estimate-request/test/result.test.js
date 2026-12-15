import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import { readLastEstimate } from '../lib/storage';
import {
	EMAIL_SENT,
	KITCHEN_ESTIMATE,
	NOT_FOUND,
	PRICE_BY_HAND,
	RATE_LIMITED,
} from './fixtures/answers';
import {
	REST_URL,
	fillForm,
	mountFullForm,
	reply,
	sentBody,
	stubFetch,
} from './helpers';

/**
 * Sends the kitchen request and waits for its result.
 *
 * @param {...(Promise|(() => Promise))} later Answers for the calls made from the result view.
 * @return {Promise<{user: Object, fetch: Object, root: HTMLElement}>} Session, fetch stub and block.
 */
async function showKitchen(...later) {
	const fetch = stubFetch(reply(200, KITCHEN_ESTIMATE), ...later);
	const user = userEvent.setup();
	const root = mountFullForm();
	await fillForm(user);
	await user.click(
		screen.getByRole('button', { name: 'Get my price range' })
	);
	await screen.findByRole('heading', {
		name: 'Your kitchen estimate, Jordan',
	});
	return { user, fetch, root };
}

const UPDATED = {
	...KITCHEN_ESTIMATE,
	low: 29800,
	high: 40100,
	answers: {
		'Is the fridge moving to an outside wall or an inside wall?':
			'Inside wall',
	},
};

describe('the estimate result', () => {
	it('opens on the heading with the summary line and the right step', async () => {
		const { root } = await showKitchen();

		expect(screen.getByRole('heading', { level: 1 })).toHaveFocus();
		expect(root.querySelector('[data-af-lead]')).toHaveTextContent(
			'Galley kitchen remodel, about 120 sq ft, fridge moved to another wall · mid-range finishes · 98406 · Ref. AF-2026-0418'
		);
		expect(root.querySelector('[data-af-step="estimate"]')).toHaveAttribute(
			'aria-current',
			'step'
		);
		expect(
			root.querySelector('[data-af-step="project"]')
		).not.toHaveAttribute('aria-current');
		expect(document.querySelector('[data-af-live]')).toHaveTextContent(
			'Your estimate is ready: $30,300 – $42,700.'
		);
		expect(readLastEstimate()).toEqual(KITCHEN_ESTIMATE);
	});

	it('shows the guide price, its validity and where it sits among the tiers', async () => {
		await showKitchen();

		const range = screen.getByRole('region', {
			name: 'Guide price for the whole job',
		});
		expect(
			within(range).getByText('$30,300 – $42,700')
		).toBeInTheDocument();
		expect(within(range).getByText('Valid 30 days')).toBeInTheDocument();
		expect(
			within(range).getByText(
				'Answer these to narrow the range. The fixed price comes after your site visit.'
			)
		).toBeInTheDocument();

		const band = range.querySelector('.af-estimate__bar-band');
		expect(band.style.getPropertyValue('--af-band-start')).toBe('13.4%');
		expect(band.style.getPropertyValue('--af-band-end')).toBe('73.2%');
		expect(
			[...range.querySelectorAll('.af-estimate__tiers span')].map(
				(span) => span.textContent
			)
		).toEqual(['Refresh $18k', 'Remodel', 'Full rebuild $110k']);
		expect(range).toHaveTextContent(
			'Typical ranges for this kind of job: Refresh $18,000 – $30,000; Remodel $38,000 – $65,000; Full rebuild $65,000 – $110,000.'
		);
	});

	it('lists every line with its amount, management and the rounded total', async () => {
		await showKitchen();

		const table = screen.getByRole('table', { name: "What's in it" });
		const rows = within(table).getAllByRole('row');
		// Header, 11 lines, management, total.
		expect(rows).toHaveLength(14);
		expect(rows[2]).toHaveTextContent(
			'Semi-custom cabinets, installed'
		);
		expect(rows[2]).toHaveTextContent('22 lin ft');
		expect(rows[2]).toHaveTextContent('$13,200');
		expect(rows[3]).toHaveTextContent('38 sq ft');
		expect(rows[8]).toHaveTextContent('Recessed light, wired and installed');
		expect(within(rows[8]).getAllByRole('cell')[0]).toHaveTextContent(
			/^6$/
		);
		expect(rows[12]).toHaveTextContent(
			'Project management and site care12%$3,250$4,572'
		);
		expect(rows[13]).toHaveTextContent('Total, rounded$30,300$42,700');
	});

	it('gives small screens a shorter list with the rest behind "Show 6 more lines"', async () => {
		await showKitchen();

		const list = document.querySelector('.af-estimate__list');
		expect(list.querySelectorAll(':scope > ul > li')).toHaveLength(6);
		const more = within(list).getByText('Show 6 more lines');
		expect(more.closest('details').querySelectorAll('li')).toHaveLength(6);
		expect(list).toHaveTextContent('$1.8k–$2.6k');
		// Single items show the note instead of a lone "1".
		const rows = list.querySelectorAll(':scope > ul > li');
		expect(rows[0]).toHaveTextContent('Whole kitchen, floor protected');
		expect(rows[1]).toHaveTextContent('22 lin ft');
		expect(rows[5]).toHaveTextContent('From your note: move the fridge');
		expect(
			list.querySelector('.af-estimate__list-total')
		).toHaveTextContent('Total, rounded$30k–$43k');
	});

	it('shows the assumptions, exclusions with their prices only when given, and the disclosure', async () => {
		await showKitchen();

		const assumed = screen.getByRole('region', { name: 'We assumed' });
		expect(
			within(assumed).getByText('The subfloor is sound')
		).toBeInTheDocument();
		expect(
			within(assumed).getByText('Appliances themselves')
		).toBeInTheDocument();
		expect(
			within(assumed).getByText('Asbestos test, if needed: $350–$600')
		).toBeInTheDocument();
		expect(
			screen.getByText(KITCHEN_ESTIMATE.disclosure)
		).toBeInTheDocument();
	});

	it('offers the site visit and says where the copy went', async () => {
		await showKitchen();

		const visit = screen.getByRole('region', {
			name: 'Next: a free site visit',
		});
		expect(
			within(visit).getByRole('link', { name: 'Book a visit' })
		).toHaveAttribute('href', 'https://site/about/#visit');
		expect(within(visit).getByRole('status')).toHaveTextContent(
			'We sent a copy to jordan@example.com.'
		);
		// A copy is already on its way, so the button offers another one.
		expect(
			within(visit).getByRole('button', { name: 'Send it again' })
		).toBeInTheDocument();
	});
});

describe('the follow-up questions', () => {
	it('asks each question as a radio group with its reason', async () => {
		await showKitchen();

		const groups = screen.getAllByRole('group', { name: /\?$/ });
		expect(groups).toHaveLength(3);
		expect(groups[0]).toHaveAccessibleName(
			'Is the fridge moving to an outside wall or an inside wall?'
		);
		expect(groups[0]).toHaveAccessibleDescription(
			'An inside wall usually means a shorter, cheaper circuit run.'
		);
		expect(
			within(groups[1])
				.getAllByRole('radio')
				.map((radio) => radio.value)
		).toEqual(['Yes', 'No', 'Not sure']);
		expect(screen.getByText('0 of 3 answered')).toBeInTheDocument();
	});

	it('posts the answers and shows the new range, focusing it', async () => {
		const { user, fetch } = await showKitchen(reply(200, UPDATED));

		await user.click(screen.getByRole('radio', { name: 'Inside wall' }));
		expect(screen.getByText('1 of 3 answered')).toBeInTheDocument();
		await user.click(
			screen.getByRole('button', { name: 'Update my range' })
		);

		await screen.findByText('$29,800 – $40,100');
		expect(fetch.mock.calls[1][0]).toBe(`${REST_URL}/AF-2026-0418/answers`);
		expect(sentBody(fetch, 1)).toEqual({
			token: KITCHEN_ESTIMATE.token,
			answers: {
				'Is the fridge moving to an outside wall or an inside wall?':
					'Inside wall',
			},
		});
		expect(
			screen.getByRole('region', {
				name: 'Guide price for the whole job',
			})
		).toHaveFocus();
		expect(
			screen.getByRole('radio', { name: 'Inside wall' })
		).toBeChecked();
		expect(document.querySelector('[data-af-live]')).toHaveTextContent(
			'Your range is now $29,800 – $40,100.'
		);
		expect(
			screen.getByText(
				/^Narrowed from \$30,300–\$42,700 with your answers\./
			)
		).toBeInTheDocument();
		expect(readLastEstimate()).toEqual(UPDATED);
	});

	it('says when the answers left the range as it was', async () => {
		const { user } = await showKitchen(
			reply(200, { ...KITCHEN_ESTIMATE, answers: { a: 'b' } })
		);
		await user.click(screen.getByRole('radio', { name: 'Inside wall' }));
		await user.click(
			screen.getByRole('button', { name: 'Update my range' })
		);

		expect(
			await screen.findByText(/^Your answers didn't change the range\./)
		).toBeInTheDocument();
	});

	it('asks for an answer before sending none', async () => {
		const { user, fetch } = await showKitchen();
		await user.click(
			screen.getByRole('button', { name: 'Update my range' })
		);
		expect(
			screen.getByText('Choose an answer to at least one question first.')
		).toBeInTheDocument();
		expect(fetch).toHaveBeenCalledTimes(1);
	});

	it.each([
		[
			'the limit is reached',
			() => reply(429, RATE_LIMITED),
			/That's the limit for now\. You can try again at /,
		],
		[
			'the estimate is gone',
			() => reply(404, NOT_FOUND),
			/We couldn't find this estimate any more/,
		],
		[
			'the server is out of reach',
			() => () => Promise.reject(new TypeError('offline')),
			/Your answers are still picked/,
		],
		[
			'the page is stale',
			() =>
				reply(403, {
					code: 'rest_cookie_invalid_nonce',
					data: { status: 403 },
				}),
			/Reload it and try again/,
		],
		[
			'the server fails',
			() => reply(500, null),
			/Something went wrong on our side/,
		],
	])(
		'keeps the answers and says so when %s',
		async (_case, answer, message) => {
			const { user } = await showKitchen(answer());
			await user.click(screen.getByRole('radio', { name: 'Yes' }));
			const update = screen.getByRole('button', {
				name: 'Update my range',
			});
			await user.click(update);

			await screen.findByText(message);
			expect(screen.getByRole('radio', { name: 'Yes' })).toBeChecked();
			expect(update).not.toHaveAttribute('aria-disabled');
		}
	);

	it('shows the by-hand card when re-pricing falls back to a person', async () => {
		const { user } = await showKitchen(
			reply(200, PRICE_BY_HAND.unavailable)
		);
		await user.click(screen.getByRole('radio', { name: 'Yes' }));
		await user.click(
			screen.getByRole('button', { name: 'Update my range' })
		);
		await expect(
			screen.findByRole('heading', {
				name: "We'll price this by hand instead",
			})
		).resolves.toHaveFocus();
	});

	it('steps through one question at a time on small screens', async () => {
		const { user } = await showKitchen();
		const section = screen.getByRole('region', {
			name: 'Tighten the range',
		});
		const groups = within(section).getAllByRole('group');
		const count = section.querySelector('.af-estimate__step-count');
		// Hidden on the first question, so it has no accessible name to find it by.
		const previous = section.querySelector('.af-estimate__back');
		expect(previous).toHaveTextContent('Previous question');

		expect(groups[0]).toHaveClass('is-current');
		expect(count).toHaveTextContent('1 of 3');
		expect(previous).not.toBeVisible();

		await user.click(
			within(section).getByRole('button', { name: 'Next question' })
		);
		expect(groups[1]).toHaveClass('is-current');
		expect(
			within(groups[1]).getByRole('radio', { name: 'Yes' })
		).toHaveFocus();
		expect(previous).toBeVisible();
		expect(section).not.toHaveClass('is-last-step');

		await user.click(within(section).getByRole('button', { name: 'Skip' }));
		expect(groups[2]).toHaveClass('is-current');
		expect(count).toHaveTextContent('3 of 3');
		expect(section).toHaveClass('is-last-step');
	});

	it('goes back to an earlier question with its answer still picked', async () => {
		const { user } = await showKitchen();
		const section = screen.getByRole('region', {
			name: 'Tighten the range',
		});
		const groups = within(section).getAllByRole('group');
		const outside = within(groups[0]).getByRole('radio', {
			name: 'Outside wall',
		});

		await user.click(outside);
		await user.click(
			within(section).getByRole('button', { name: 'Next question' })
		);
		await user.click(
			within(section).getByRole('button', { name: 'Previous question' })
		);

		expect(groups[0]).toHaveClass('is-current');
		expect(outside).toBeChecked();
		expect(outside).toHaveFocus();
		expect(within(section).getByText('1 of 3 answered')).toBeVisible();
	});

	it('says so when skipping would clear an answer', async () => {
		const { user } = await showKitchen();
		const section = screen.getByRole('region', {
			name: 'Tighten the range',
		});
		const groups = within(section).getAllByRole('group');
		const outside = within(groups[0]).getByRole('radio', {
			name: 'Outside wall',
		});

		await user.click(outside);
		expect(
			within(section).queryByRole('button', { name: 'Skip' })
		).toBeNull();
		await user.click(
			within(section).getByRole('button', { name: 'Clear and skip' })
		);

		expect(outside).not.toBeChecked();
		expect(within(section).getByText('0 of 3 answered')).toBeVisible();
		expect(groups[1]).toHaveClass('is-current');
		expect(
			within(section).getByRole('button', { name: 'Skip' })
		).toBeVisible();
	});
});

describe('emailing the estimate', () => {
	it('sends another copy, then explains the 10-minute limit', async () => {
		const { user, fetch } = await showKitchen(
			reply(200, EMAIL_SENT),
			reply(429, {
				code: 'af_rate_limited',
				data: { status: 429, retry_after: 540 },
			})
		);
		const button = screen.getByRole('button', {
			name: 'Send it again',
		});
		const status = within(
			screen.getByRole('region', { name: 'Next: a free site visit' })
		).getByRole('status');

		await user.click(button);
		await waitFor(() =>
			expect(status).toHaveTextContent(
				'We sent another copy to jordan@example.com.'
			)
		);
		expect(fetch.mock.calls[1][0]).toBe(`${REST_URL}/AF-2026-0418/email`);
		expect(sentBody(fetch, 1)).toEqual({ token: KITCHEN_ESTIMATE.token });

		await user.click(button);
		await waitFor(() =>
			expect(status).toHaveTextContent(
				'We can send one copy every 10 minutes.'
			)
		);
		expect(button).not.toHaveAttribute('aria-disabled');
	});

	it('offers the first copy when none was sent, then offers another', async () => {
		const fetch = stubFetch(
			reply(200, { ...KITCHEN_ESTIMATE, email_sent: false }),
			reply(200, EMAIL_SENT)
		);
		const user = userEvent.setup();
		mountFullForm();
		await fillForm(user);
		await user.click(
			screen.getByRole('button', { name: 'Get my price range' })
		);

		await user.click(
			await screen.findByRole('button', {
				name: 'Email me this estimate',
			})
		);

		expect(
			await screen.findByRole('button', { name: 'Send it again' })
		).toBeInTheDocument();
		expect(fetch).toHaveBeenCalledTimes(2);
	});

	it('says when the email could not be sent', async () => {
		const { user } = await showKitchen(
			() => Promise.reject(new TypeError('offline')),
			reply(500, null)
		);
		const button = screen.getByRole('button', {
			name: 'Send it again',
		});
		const status = within(
			screen.getByRole('region', { name: 'Next: a free site visit' })
		).getByRole('status');
		await user.click(button);
		await waitFor(() =>
			expect(status).toHaveTextContent(
				"We couldn't reach our server. Try again in a moment."
			)
		);
		await user.click(button);
		await waitFor(() =>
			expect(status).toHaveTextContent(
				"We couldn't send the email just now. Please try again in a moment."
			)
		);
	});
});
