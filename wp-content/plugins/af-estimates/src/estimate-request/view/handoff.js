/**
 * The short hero card: carries the project type and description to the full
 * estimate page through sessionStorage, so the description never appears in
 * the page address, server logs or referrers.
 */

import { readDraft, saveDraft } from '../lib/storage';

/**
 * @param {HTMLFormElement}       form               The card's form (`[data-af-handoff]`).
 * @param {Object}                [options]
 * @param {(url: string) => void} [options.navigate] Opens the estimate page; tests replace it.
 */
export function initHandoff(
	form,
	{ navigate = (url) => window.location.assign(url) } = {}
) {
	const description = form.querySelector('[data-af-handoff-description]');
	const draft = readDraft();

	if (draft.description && !description.value) {
		description.value = draft.description;
	}
	if (draft.project_type) {
		const radio = [...form.querySelectorAll('[name="project_type"]')].find(
			(input) => input.value === draft.project_type
		);
		if (radio) {
			radio.checked = true;
		}
	}

	form.addEventListener('submit', (event) => {
		event.preventDefault();
		// A card for one project type sends it as a hidden field.
		const type = form.querySelector(
			'[name="project_type"]:is(:checked, [type="hidden"])'
		);
		const text = description.value.trim();
		saveDraft({
			...(type ? { project_type: type.value } : {}),
			...(text ? { description: text } : {}),
		});
		navigate(form.action);
	});
}
