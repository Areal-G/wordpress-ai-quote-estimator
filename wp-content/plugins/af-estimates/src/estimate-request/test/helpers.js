/**
 * Shared setup for the view tests: the real server markup, a fetch stub and
 * a quick way to fill the form.
 */

import { screen, within } from '@testing-library/react';
import { vi } from 'vitest';

import { initEstimateForm } from '../view/estimate-form';
import { initHandoff } from '../view/handoff';
import FULL_FORM from './fixtures/full-form.html?raw';
import COMPACT_FORM from './fixtures/compact-form.html?raw';
import ONE_TYPE_CARD from './fixtures/compact-one-type.html?raw';

export const REST_URL = 'https://site/wp-json/af-estimates/v1/estimates';

/**
 * A fetch answer with a JSON body.
 *
 * @param {number} status HTTP status.
 * @param {Object} body   JSON body.
 * @return {Promise<Object>} Something shaped like a Response.
 */
export function reply(status, body) {
	return Promise.resolve({
		status,
		json: () => Promise.resolve(body),
	});
}

/**
 * Replaces fetch with a stub that answers each call in turn.
 *
 * @param {...(Promise|(() => Promise))} answers Answers from `reply()`, or functions returning one
 *                                               (use those for rejections, so none is left unhandled).
 * @return {import('vitest').Mock} The stub.
 */
export function stubFetch(...answers) {
	const fetch = vi.fn();
	answers.forEach((answer) =>
		fetch.mockImplementationOnce(
			'function' === typeof answer ? answer : () => answer
		)
	);
	vi.stubGlobal('fetch', fetch);
	return fetch;
}

/**
 * The config render.php prints for the full form: the server's own choices
 * and limits, so tests check the rules the server really applies.
 *
 * @return {Object} The parsed `data-af-config`.
 */
export function fullFormConfig() {
	const page = new window.DOMParser().parseFromString(FULL_FORM, 'text/html');
	return JSON.parse(page.querySelector('[data-af-config]').dataset.afConfig);
}

/**
 * Puts the full form on the page and enhances it.
 *
 * @param {Object} [options] Passed to initEstimateForm().
 * @return {HTMLElement} The block wrapper.
 */
export function mountFullForm(options) {
	document.documentElement.lang = 'en-US';
	document.body.innerHTML = FULL_FORM;
	const root = document.querySelector('.af-estimate--full');
	initEstimateForm(root, options);
	return root;
}

/**
 * Puts the hero card on the page and enhances it.
 *
 * @param {Object}  [options]      Passed to initHandoff().
 * @param {Object}  [card]
 * @param {boolean} [card.oneType] The service-page card, for a single project type.
 * @return {HTMLFormElement} The card's form.
 */
export function mountCompactForm(options, { oneType = false } = {}) {
	document.body.innerHTML = oneType ? ONE_TYPE_CARD : COMPACT_FORM;
	const form = document.querySelector('[data-af-handoff]');
	initHandoff(form, options);
	return form;
}

export const KITCHEN_DESCRIPTION =
	'Galley kitchen, about 12 x 10 ft, house built in 1978. New cabinets and quartz counters, move the fridge.';

/**
 * Fills every required field with the kitchen request from the boards.
 *
 * @param {import('@testing-library/user-event').UserEvent} user                  User session.
 * @param {Object}                                          [changes]
 * @param {string}                                          [changes.description] Description to type.
 */
export async function fillForm(
	user,
	{ description = KITCHEN_DESCRIPTION } = {}
) {
	const form = screen.getByRole('group', { name: 'Type of project' });
	await user.click(within(form).getByRole('radio', { name: 'Kitchen' }));
	// Pasting is the quick way to fill long text; typing is tested on its own.
	await user.click(screen.getByLabelText('Describe the job'));
	await user.paste(description);
	await user.selectOptions(
		screen.getByLabelText('Home built'),
		'1960 to 1990'
	);
	await user.selectOptions(
		screen.getByLabelText('Start'),
		'In the next 3 months'
	);
	await user.type(screen.getByLabelText('ZIP code'), '98406');
	await user.click(screen.getByRole('radio', { name: /Mid-range/ }));
	await user.click(screen.getByLabelText('Your name'));
	await user.paste('Jordan Reyes');
	await user.click(screen.getByLabelText('Email'));
	await user.paste('jordan@example.com');
	await user.click(
		screen.getByRole('checkbox', {
			name: /Send my description to our estimating assistant/,
		})
	);
}

/**
 * @param {import('vitest').Mock} fetch The fetch stub.
 * @param {number}                call  Which call, from 0.
 * @return {Object} The parsed JSON body of that call.
 */
export function sentBody(fetch, call = 0) {
	return JSON.parse(fetch.mock.calls[call][1].body);
}
