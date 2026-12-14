/**
 * The cards for everything that isn't a finished estimate: the progress view
 * while the estimate is drafted, and the messages for errors and limits.
 */

import { __, _n, sprintf } from '@wordpress/i18n';

import { el, fill } from '../lib/dom';
import { formatClockTime, formatReplyBy } from '../lib/format';

/**
 * When each progress step starts, in milliseconds. The server doesn't report
 * progress, so these follow a typical request; the last step stays open until
 * the answer arrives, and nothing on the card claims a number it doesn't know.
 */
export const PROGRESS_STEP_STARTS = [0, 5000, 14000];

const heading = (level, text, extra = {}) =>
	el(`h${Math.min(level, 6)}`, {
		className: 'af-estimate__state-title',
		tabindex: '-1',
		text,
		...extra,
	});

const tag = (text) => el('p', { className: 'af-estimate__tag', text });

const text = (...children) =>
	el('p', { className: 'af-estimate__state-text' }, children);

const telHref = (phone) => `tel:${phone.replace(/[^\d+]/g, '')}`;

const callButton = (phone) =>
	phone
		? el('a', {
				className: 'af-estimate__button af-estimate__button--secondary',
				href: telHref(phone),
				/* translators: %s: the company's phone number. */
				text: sprintf(__('Call %s', 'af-estimates'), phone),
			})
		: null;

/**
 * "Pricing your kitchen…" and friends.
 *
 * @param {string} projectType Project type key.
 * @return {string} Progress heading.
 */
export function workingTitle(projectType) {
	const titles = {
		kitchen: __('Pricing your kitchen…', 'af-estimates'),
		bathroom: __('Pricing your bathroom…', 'af-estimates'),
		basement: __('Pricing your basement…', 'af-estimates'),
		several: __('Pricing your rooms…', 'af-estimates'),
	};
	return titles[projectType] ?? __('Pricing your project…', 'af-estimates');
}

/**
 * The progress card. Steps move on by the clock; call `stop()` when the answer
 * is in so no timer outlives the card.
 *
 * @param {Object}                 options
 * @param {string}                 options.projectType  Project type key.
 * @param {number}                 options.headingLevel Heading level for the card title.
 * @param {(text: string) => void} options.announce     Sends a message to the live region.
 * @return {{node: HTMLElement, title: HTMLElement, stop: () => void}} The card and its controls.
 */
export function createProgress({ projectType, headingLevel, announce }) {
	const labels = [
		__('Reading your description', 'af-estimates'),
		__('Matching it to our price book', 'af-estimates'),
		__('Adding it up', 'af-estimates'),
	];
	const steps = labels.map((label) => el('li', { text: label }));
	const title = heading(headingLevel, workingTitle(projectType));
	const node = el(
		'section',
		{ className: 'af-estimate__state' },
		tag(__('Usually 20 to 40 seconds', 'af-estimates')),
		title,
		el('ol', { className: 'af-estimate__progress' }, steps),
		el(
			'div',
			{ className: 'af-estimate__skeleton', 'aria-hidden': 'true' },
			el('span'),
			el('span'),
			el('span'),
			el('span')
		)
	);

	const show = (current) => {
		steps.forEach((step, index) => {
			step.classList.toggle('is-done', index < current);
			step.classList.toggle('is-current', index === current);
			if (index === current) {
				step.setAttribute('aria-current', 'step');
			} else {
				step.removeAttribute('aria-current');
			}
		});
		announce(labels[current]);
	};

	const timers = PROGRESS_STEP_STARTS.slice(1).map((start, index) =>
		window.setTimeout(() => show(index + 1), start)
	);
	show(0);

	return {
		node,
		title,
		stop: () => timers.forEach((timer) => window.clearTimeout(timer)),
	};
}

/**
 * The time a visitor may try again, in their own locale.
 *
 * @param {number} retryAfter Seconds to wait, from the 429 answer.
 * @param {number} now        Current time in milliseconds.
 * @return {string} Clock time, such as "3:40 PM".
 */
export function retryTime(retryAfter, now = Date.now()) {
	return formatClockTime(new Date(now + retryAfter * 1000));
}

/**
 * Too many estimates from this visitor for now.
 *
 * @param {Object}       options
 * @param {Object|null}  options.error        The 429 answer body.
 * @param {number}       options.headingLevel Heading level.
 * @param {string}       options.phone        Company phone number.
 * @param {(() => void)} [options.onShowLast] Shows the saved estimate; omitted when there is none.
 * @return {HTMLElement} The card.
 */
export function rateLimitCard({ error, headingLevel, phone, onShowLast }) {
	const retryAfter = Number(error?.data?.retry_after ?? 0);
	const when = retryAfter
		? fill(
				/* translators: %1$s: a clock time, such as 3:40 PM. */
				__(
					'To keep the tool fast for everyone, you can ask again at %1$s.',
					'af-estimates'
				),
				el('strong', { text: retryTime(retryAfter) })
			)
		: __(
				'To keep the tool fast for everyone, please try again a little later.',
				'af-estimates'
			);
	const kept = onShowLast
		? __(
				"Your last estimate is still here, and we've kept what you typed.",
				'af-estimates'
			)
		: __("We've kept what you typed.", 'af-estimates');

	return el(
		'section',
		{ className: 'af-estimate__state' },
		tag(__('Too many tries', 'af-estimates')),
		heading(
			headingLevel,
			error?.message ??
				__("You've reached the limit for now", 'af-estimates')
		),
		text(when, ' ', kept),
		el(
			'div',
			{ className: 'af-estimate__actions' },
			onShowLast &&
				el('button', {
					type: 'button',
					className:
						'af-estimate__button af-estimate__button--secondary',
					text: __('See my last estimate', 'af-estimates'),
					onClick: onShowLast,
				}),
			callButton(phone)
		)
	);
}

/**
 * The request never got an answer, or the server failed.
 *
 * @param {Object}     options
 * @param {boolean}    options.reached      Whether the server answered at all.
 * @param {number}     options.headingLevel Heading level.
 * @param {string}     options.phone        Company phone number.
 * @param {() => void} options.onRetry      Sends the request again.
 * @return {HTMLElement} The card.
 */
export function failureCard({ reached, headingLevel, phone, onRetry }) {
	return el(
		'section',
		{ className: 'af-estimate__state' },
		heading(
			headingLevel,
			reached
				? __('Something went wrong on our side', 'af-estimates')
				: __("We couldn't reach our server", 'af-estimates')
		),
		text(
			__(
				'Everything you typed is still here. Try again in a moment, or give us a call.',
				'af-estimates'
			)
		),
		el(
			'div',
			{ className: 'af-estimate__actions' },
			el('button', {
				type: 'button',
				className: 'af-estimate__button af-estimate__button--secondary',
				text: __('Try again', 'af-estimates'),
				onClick: onRetry,
			}),
			callButton(phone)
		)
	);
}

/**
 * The page's REST nonce has expired, or the request was refused for another
 * reason a reload fixes.
 *
 * @param {Object}     options
 * @param {number}     options.headingLevel Heading level.
 * @param {() => void} options.onReload     Reloads the page.
 * @return {HTMLElement} The card.
 */
export function reloadCard({ headingLevel, onReload }) {
	return el(
		'section',
		{ className: 'af-estimate__state' },
		heading(headingLevel, __('Please reload the page', 'af-estimates')),
		// Core can refuse a stale nonce before the plugin sees the request, with
		// its own wording, so every 403 gets the same plain explanation.
		text(
			__(
				'This page has been open for a while. Reload it and try again.',
				'af-estimates'
			),
			' ',
			__("We've kept what you typed.", 'af-estimates')
		),
		el(
			'div',
			{ className: 'af-estimate__actions' },
			el('button', {
				type: 'button',
				className: 'af-estimate__button af-estimate__button--secondary',
				text: __('Reload the page', 'af-estimates'),
				onClick: onReload,
			})
		)
	);
}

/**
 * The description wasn't a renovation request.
 *
 * @param {Object} options
 * @param {Object} options.answer       The `not_a_job` answer.
 * @param {number} options.headingLevel Heading level.
 * @return {HTMLElement} The card.
 */
export function notAJobCard({ answer, headingLevel }) {
	return el(
		'section',
		{ className: 'af-estimate__state' },
		heading(headingLevel, __('Tell us about a renovation', 'af-estimates')),
		text(answer.message)
	);
}

/**
 * The request is saved and a person will price it.
 *
 * @param {Object} options
 * @param {Object} options.answer       The `price_by_hand` answer.
 * @param {number} options.headingLevel Heading level.
 * @param {string} options.homeUrl      The site's home page.
 * @return {{node: HTMLElement, title: HTMLElement}} The card and its heading.
 */
export function byHandCard({ answer, headingLevel, homeUrl }) {
	const reference = el('strong', { text: answer.reference });
	const replyBy = el('strong', { text: formatReplyBy(answer.reply_by) });

	const copy = {
		unavailable: {
			tag: __('Assistant unavailable', 'af-estimates'),
			title: __("We'll price this by hand instead", 'af-estimates'),
			/* translators: %1$s: request reference, such as AF-2026-0419. %2$s: day and time of the reply. */
			text: __(
				"Our estimating assistant couldn't price this one. Your request is saved as %1$s, and Sam will email your price range by %2$s.",
				'af-estimates'
			),
		},
		site_limit: {
			tag: __('A busy day', 'af-estimates'),
			title: __("We'll price this by hand instead", 'af-estimates'),
			/* translators: %1$s: request reference, such as AF-2026-0420. %2$s: day and time of the reply. */
			text: __(
				"We've had a lot of requests today, so this one goes straight to Sam. Your request is saved as %1$s, and Sam will email your price range by %2$s.",
				'af-estimates'
			),
		},
		outside_area: {
			tag: __('Outside our usual area', 'af-estimates'),
			title: __("We'll check this one by hand", 'af-estimates'),
			/* translators: %1$s: request reference, such as AF-2026-0421. %2$s: day and time of the reply. */
			text: __(
				"Your ZIP code is outside the area we usually cover, so Sam will check whether we can take the job. Your request is saved as %1$s, and you'll hear from us by %2$s.",
				'af-estimates'
			),
		},
	};
	const reason = copy[answer.reason] ?? copy.unavailable;
	const title = heading(headingLevel, reason.title);

	const node = el(
		'section',
		{
			className:
				'af-estimate__state af-estimate__state--note af-estimate__state--narrow',
		},
		tag(reason.tag),
		title,
		text(fill(reason.text, reference, replyBy)),
		el('p', {
			className: 'af-estimate__hint',
			text: answer.email_sent
				? __(
						"Nothing to do on your side. If you'd like to add photos, reply to the email we just sent.",
						'af-estimates'
					)
				: __(
						'Nothing to do on your side. Sam will be in touch by email.',
						'af-estimates'
					),
		}),
		el(
			'div',
			{ className: 'af-estimate__actions' },
			el('a', {
				className: 'af-estimate__button af-estimate__button--secondary',
				href: homeUrl,
				text: __('Back to the site', 'af-estimates'),
			})
		)
	);

	return { node, title };
}

/**
 * How long until the visitor can ask again, as a sentence for a status line.
 *
 * @param {Object|null} error The 429 answer body.
 * @return {string} Message.
 */
export function limitReachedMessage(error) {
	const retryAfter = Number(error?.data?.retry_after ?? 0);
	return retryAfter
		? sprintf(
				/* translators: %s: a clock time, such as 3:40 PM. */
				__(
					"That's the limit for now. You can try again at %s.",
					'af-estimates'
				),
				retryTime(retryAfter)
			)
		: __(
				"That's the limit for now. Please try again later.",
				'af-estimates'
			);
}

/**
 * How many questions have an answer, for the status next to "Update my range".
 *
 * @param {number} answered Questions answered.
 * @param {number} total    Questions asked.
 * @return {string} Message.
 */
export function answeredMessage(answered, total) {
	return sprintf(
		/* translators: 1: questions answered, 2: questions asked. */
		_n(
			'%1$s of %2$s answered',
			'%1$s of %2$s answered',
			total,
			'af-estimates'
		),
		answered,
		total
	);
}
