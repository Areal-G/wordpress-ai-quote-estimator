/**
 * Reading, restoring and marking up the server-rendered estimate form.
 */

import { __ } from '@wordpress/i18n';

import { el } from '../lib/dom';
import { formatCount } from '../lib/format';
import { characterCount } from '../lib/validation';

/** Fields in the order they appear, which is the order errors are listed in. */
export const FIELDS = [
	'project_type',
	'description',
	'home_built',
	'start',
	'zip',
	'finish',
	'name',
	'email',
	'phone',
	'consent',
];

/** Everything typed or picked, minus the consent tick, which must be given each time. */
const DRAFT_FIELDS = FIELDS.filter((field) => 'consent' !== field);

/** Fields whose controls are a group of radio buttons inside a fieldset. */
const GROUPS = ['project_type', 'finish'];

/**
 * @param {HTMLFormElement} form The estimate form.
 * @return {Object} The request body for the REST route.
 */
export function readValues(form) {
	const data = new window.FormData(form);
	const text = (name) => String(data.get(name) ?? '');

	return {
		project_type: text('project_type'),
		description: text('description'),
		home_built: text('home_built'),
		start: text('start'),
		zip: text('zip').trim(),
		finish: text('finish'),
		name: text('name'),
		email: text('email').trim(),
		phone: text('phone'),
		consent: data.has('consent'),
		website: text('website'),
	};
}

/**
 * @param {HTMLFormElement} form The estimate form.
 * @return {Object<string, string>} The values worth keeping between page loads.
 */
export function readDraftValues(form) {
	const values = readValues(form);
	return Object.fromEntries(
		DRAFT_FIELDS.map((field) => [field, values[field]])
	);
}

/**
 * Puts saved values back. Values the form doesn't offer are skipped, so an
 * old or edited draft can't select something invalid.
 *
 * @param {HTMLFormElement}        form   The estimate form.
 * @param {Object<string, string>} values Field name to value.
 */
export function writeValues(form, values) {
	for (const field of DRAFT_FIELDS) {
		const value = values[field];
		if ('string' !== typeof value || '' === value) {
			continue;
		}

		const controls = [...form.querySelectorAll(`[name="${field}"]`)];
		if ('radio' === controls[0]?.type) {
			const match = controls.find((radio) => radio.value === value);
			if (match) {
				match.checked = true;
			}
		} else if ('SELECT' === controls[0]?.tagName) {
			const offered = [...controls[0].options].some(
				(option) => option.value === value
			);
			if (offered) {
				controls[0].value = value;
			}
		} else if (controls[0]) {
			controls[0].value = value;
		}
	}
}

/**
 * The control that should take focus for a field: the chosen radio button in
 * a group (or the first one), otherwise the field's own control.
 *
 * @param {HTMLFormElement} form  The estimate form.
 * @param {string}          field Field name.
 * @return {HTMLElement|null} The control.
 */
export function controlFor(form, field) {
	return (
		form.querySelector(`[name="${field}"]:checked`) ??
		form.querySelector(`[name="${field}"]`)
	);
}

function describedBy(node, id, add) {
	const ids = (node.getAttribute('aria-describedby') ?? '')
		.split(/\s+/)
		.filter((existing) => existing && existing !== id);
	if (add) {
		ids.push(id);
	}
	if (ids.length) {
		node.setAttribute('aria-describedby', ids.join(' '));
	} else {
		node.removeAttribute('aria-describedby');
	}
}

/**
 * Shows each field's message under it and marks it invalid; fields without a
 * message are cleared.
 *
 * @param {HTMLFormElement}        form   The estimate form.
 * @param {Object<string, string>} errors Field name to message.
 */
export function showFieldErrors(form, errors) {
	for (const field of FIELDS) {
		const message = errors[field];
		const line = form.querySelector(`[data-af-error="${field}"]`);
		const controls = form.querySelectorAll(`[name="${field}"]`);
		// A group's message describes the whole fieldset, not each radio button.
		const describes = GROUPS.includes(field)
			? form.querySelector(`[data-af-field="${field}"]`)
			: controls[0];

		if (!line || !describes) {
			continue;
		}

		line.querySelector('[data-af-error-text]').textContent = message ?? '';
		line.hidden = !message;
		describedBy(describes, line.id, Boolean(message));
		for (const control of controls) {
			if (message) {
				control.setAttribute('aria-invalid', 'true');
			} else {
				control.removeAttribute('aria-invalid');
			}
		}
	}
}

/**
 * @param {HTMLFormElement} form The estimate form.
 * @return {string[]} Fields currently showing a message.
 */
export function fieldsWithErrors(form) {
	return FIELDS.filter((field) => {
		const line = form.querySelector(`[data-af-error="${field}"]`);
		return line && !line.hidden;
	});
}

/**
 * Fills the error summary: a heading and one link per problem, each taking
 * the visitor to the field. Messages for fields the form doesn't have are
 * listed as plain text so nothing the server says is dropped.
 *
 * @param {HTMLElement}            summary      The summary container.
 * @param {HTMLFormElement}        form         The estimate form.
 * @param {Object<string, string>} errors       Field name to message.
 * @param {string}                 title        Summary heading.
 * @param {number}                 headingLevel Heading level for the summary title.
 */
export function showSummary(summary, form, errors, title, headingLevel) {
	const known = FIELDS.filter((field) => errors[field]);
	const unknown = Object.keys(errors).filter(
		(field) => !FIELDS.includes(field)
	);

	if (!known.length && !unknown.length) {
		summary.hidden = true;
		summary.replaceChildren();
		return;
	}

	const items = known.map((field) => {
		const control = controlFor(form, field);
		return el(
			'li',
			{},
			el('a', {
				href: `#${control.id || form.querySelector(`[data-af-error="${field}"]`).id}`,
				text: errors[field],
				onClick: (event) => {
					event.preventDefault();
					control.focus();
				},
			})
		);
	});
	const extras = unknown.map((field) => el('li', { text: errors[field] }));

	summary.replaceChildren(
		el(`h${Math.min(headingLevel, 6)}`, {
			className: 'af-estimate__summary-title',
			text: title,
		}),
		el('ul', {}, items, extras)
	);
	summary.hidden = false;
}

/**
 * The default summary heading, matching the server's 400 message.
 *
 * @return {string} Heading text.
 */
export function defaultSummaryTitle() {
	return __('Some details need another look.', 'af-estimates');
}

/**
 * Updates the live character count under the description.
 *
 * @param {HTMLFormElement} form   The estimate form.
 * @param {string}          locale BCP 47 locale tag.
 */
export function updateCount(form, locale) {
	const description = form.querySelector('[name="description"]');
	const count = form.querySelector('[data-af-count]');
	if (description && count) {
		count.textContent = formatCount(
			characterCount(description.value),
			locale
		);
	}
}
