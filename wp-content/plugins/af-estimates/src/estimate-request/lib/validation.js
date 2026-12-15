/**
 * The estimate request rules, checked in the browser before anything is sent.
 * They mirror the REST route's rules (docs/architecture.md), so a visitor sees
 * the same message whether the browser or the server catches a mistake. The
 * allowed choices and the length limits come from the server through the
 * block's config, so the two sides cannot drift apart.
 */

import { __, sprintf } from '@wordpress/i18n';

import { formatCount } from './format';

const ZIP_PATTERN = /^\d{5}$/;
// Close to WordPress's is_email(): one @, a dot in the domain, no spaces.
const EMAIL_PATTERN = /^[^\s@]+@[^\s@.]+(\.[^\s@.]+)+$/;

/**
 * Length in characters as PHP's mb_strlen() counts them, so an emoji is one
 * character on both sides.
 *
 * @param {string} text Text to measure.
 * @return {number} Number of Unicode code points.
 */
export function characterCount(text) {
	return [...text].length;
}

/**
 * Checks a request and returns a message for every field that needs another look.
 *
 * @param {Object}   values               Form values, as sent to the REST route.
 * @param {Object}   rules
 * @param {string[]} rules.projectTypes   Allowed project type keys.
 * @param {string[]} rules.homeBuilt      Allowed "home built" keys.
 * @param {string[]} rules.start          Allowed start keys.
 * @param {string[]} rules.finish         Allowed finish keys.
 * @param {number}   rules.minDescription Fewest characters in the description.
 * @param {number}   rules.maxDescription Most characters in the description.
 * @param {number}   rules.maxName        Most characters in the name.
 * @param {number}   rules.maxPhone       Most characters in the phone number.
 * @param {string}   [rules.locale]       Locale for numbers in messages.
 * @return {Object<string, string>} Field name to message; empty when all is well.
 */
export function validateRequest(
	values,
	{
		projectTypes,
		homeBuilt,
		start,
		finish,
		minDescription,
		maxDescription,
		maxName,
		maxPhone,
		locale,
	}
) {
	const errors = {};
	const description = String(values.description ?? '').trim();
	const name = String(values.name ?? '').trim();
	const email = String(values.email ?? '').trim();
	const phone = String(values.phone ?? '').trim();

	if (!projectTypes.includes(values.project_type)) {
		errors.project_type = __('Choose the type of project.', 'af-estimates');
	}

	if (characterCount(description) < minDescription) {
		errors.description = __(
			"Add a little more: what's changing and roughly how big the room is.",
			'af-estimates'
		);
	} else if (characterCount(description) > maxDescription) {
		errors.description = sprintf(
			/* translators: %s: the most characters allowed, for example 2,000. */
			__(
				'Keep the description to %s characters or fewer.',
				'af-estimates'
			),
			formatCount(maxDescription, locale)
		);
	}

	if (!homeBuilt.includes(values.home_built)) {
		errors.home_built = __(
			'Choose when your home was built, or Not sure.',
			'af-estimates'
		);
	}

	if (!start.includes(values.start)) {
		errors.start = __("Choose when you'd like to start.", 'af-estimates');
	}

	if (!ZIP_PATTERN.test(String(values.zip ?? '').trim())) {
		errors.zip = __('Enter a 5-digit ZIP code.', 'af-estimates');
	}

	if (!finish.includes(values.finish)) {
		errors.finish = __('Choose a finish level.', 'af-estimates');
	}

	if ('' === name) {
		errors.name = __('Enter your name.', 'af-estimates');
	} else if (characterCount(name) > maxName) {
		errors.name = sprintf(
			/* translators: %s: the most characters allowed, for example 120. */
			__('Keep your name to %s characters or fewer.', 'af-estimates'),
			formatCount(maxName, locale)
		);
	}

	if (!EMAIL_PATTERN.test(email)) {
		errors.email = __(
			'Enter an email address like name@example.com.',
			'af-estimates'
		);
	}

	if (characterCount(phone) > maxPhone) {
		errors.phone = sprintf(
			/* translators: %s: the most characters allowed, for example 30. */
			__(
				'Keep the phone number to %s characters or fewer.',
				'af-estimates'
			),
			formatCount(maxPhone, locale)
		);
	}

	if (true !== values.consent) {
		errors.consent = __(
			'Check the box so we can send your description to our estimating assistant.',
			'af-estimates'
		);
	}

	return errors;
}
