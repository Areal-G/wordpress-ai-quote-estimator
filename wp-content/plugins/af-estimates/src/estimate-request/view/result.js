/**
 * The finished estimate: the range card, the line items, the follow-up
 * questions, the site-visit card and the small print. Every price shown comes
 * from the answer; nothing here works one out.
 */

import { __, _n, sprintf } from '@wordpress/i18n';

import { el } from '../lib/dom';
import { formatPercent, formatQuantity } from '../lib/format';
import { tierBarLayout } from '../lib/tier-bar';
import { answeredMessage } from './states';

/** Lines shown before "Show more lines" on small screens. */
const PHONE_VISIBLE_LINES = 6;

let instance = 0;

/**
 * @typedef {Object} StatusMessage
 * @property {string} message Text for the status line.
 */

/**
 * @typedef {Object} ResultContext
 * @property {import('../lib/format').MoneyFormatters}                               money        Money formatters.
 * @property {string}                                                                locale       BCP 47 locale tag.
 * @property {number}                                                                headingLevel Level of the block's main heading.
 * @property {string}                                                                bookingUrl   Where "Book a visit" goes.
 * @property {(answers: Object<string, string>) => Promise<StatusMessage|undefined>} onUpdate     Re-prices with the answers;
 *                                                                                                resolves with a message when the range could not be updated.
 * @property {() => Promise<StatusMessage>}                                          onEmail      Sends another copy.
 */

/**
 * "Your kitchen estimate, Jordan".
 *
 * @param {Object} estimate An `estimate` answer.
 * @return {string} Heading text.
 */
export function resultTitle(estimate) {
	const firstName = String(estimate.name ?? '')
		.trim()
		.split(/\s+/)[0];
	const titles = {
		/* translators: %s: the visitor's first name. */
		kitchen: __('Your kitchen estimate, %s', 'af-estimates'),
		/* translators: %s: the visitor's first name. */
		bathroom: __('Your bathroom estimate, %s', 'af-estimates'),
		/* translators: %s: the visitor's first name. */
		basement: __('Your basement estimate, %s', 'af-estimates'),
	};
	const titled =
		titles[estimate.project_type] ??
		/* translators: %s: the visitor's first name. */
		__('Your estimate, %s', 'af-estimates');

	return firstName
		? sprintf(titled, firstName)
		: __('Your estimate', 'af-estimates');
}

/**
 * "Galley kitchen remodel … · mid-range finishes · 98406 · Ref. AF-2026-0418".
 *
 * @param {Object} estimate An `estimate` answer.
 * @return {string} Summary line.
 */
export function resultLead(estimate) {
	const finishes = {
		budget: __('budget-friendly finishes', 'af-estimates'),
		mid: __('mid-range finishes', 'af-estimates'),
		premium: __('premium finishes', 'af-estimates'),
	};
	return [
		estimate.summary,
		finishes[estimate.finish],
		estimate.zip,
		/* translators: %s: estimate reference, such as AF-2026-0418. */
		sprintf(__('Ref. %s', 'af-estimates'), estimate.reference),
	]
		.filter(Boolean)
		.join(' · ');
}

function sectionHeading(level, text, extra = {}) {
	return el(`h${Math.min(level, 6)}`, { text, ...extra });
}

function setBusy(button, busy) {
	if (busy) {
		button.setAttribute('aria-disabled', 'true');
	} else {
		button.removeAttribute('aria-disabled');
	}
}

const isBusy = (button) => 'true' === button.getAttribute('aria-disabled');

function infoIcon() {
	const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
	svg.setAttribute('width', '16');
	svg.setAttribute('height', '16');
	svg.setAttribute('viewBox', '0 0 20 20');
	svg.setAttribute('aria-hidden', 'true');
	svg.setAttribute('focusable', 'false');
	svg.innerHTML =
		'<circle cx="10" cy="10" r="8.5" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M10 9v5M10 6v.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>';
	return svg;
}

function rangeCard(estimate, { money, headingLevel }, ids) {
	const layout = tierBarLayout(estimate.low, estimate.high, estimate.tiers);
	const tiers = Array.isArray(estimate.tiers) ? estimate.tiers : [];
	const tierLabel = (tier, index) => {
		if (0 === index) {
			return sprintf(
				/* translators: 1: tier name, such as Refresh. 2: its low end, such as $18K. */
				__('%1$s %2$s', 'af-estimates'),
				tier.label,
				money.compact(layout.min)
			);
		}
		if (tiers.length - 1 === index) {
			return sprintf(
				/* translators: 1: tier name, such as Full rebuild. 2: its high end, such as $110K. */
				__('%1$s %2$s', 'af-estimates'),
				tier.label,
				money.compact(layout.max)
			);
		}
		return tier.label;
	};

	const bar = layout
		? [
				el(
					'div',
					{ className: 'af-estimate__bar', 'aria-hidden': 'true' },
					el('span', {
						className: 'af-estimate__bar-band',
						style: `--af-band-start: ${layout.start}%; --af-band-end: ${layout.end}%`,
					})
				),
				el(
					'div',
					{ className: 'af-estimate__tiers', 'aria-hidden': 'true' },
					tiers.map((tier, index) =>
						el('span', { text: tierLabel(tier, index) })
					)
				),
				el('p', {
					className: 'af-estimate__sr-only',
					text: sprintf(
						/* translators: %s: list of typical ranges, such as "Refresh $18,000 – $30,000; Remodel …". */
						__(
							'Typical ranges for this kind of job: %s.',
							'af-estimates'
						),
						tiers
							.map((tier) =>
								sprintf(
									/* translators: 1: tier name, 2: its price range. */
									__('%1$s %2$s', 'af-estimates'),
									tier.label,
									money.range(tier.low, tier.high)
								)
							)
							.join('; ')
					),
				}),
			]
		: [];

	const hasQuestions =
		Array.isArray(estimate.questions) && estimate.questions.length > 0;

	return el(
		'section',
		{
			className: 'af-estimate__range',
			'aria-labelledby': ids.range,
			tabindex: '-1',
		},
		el(
			'div',
			{ className: 'af-estimate__range-top' },
			sectionHeading(
				headingLevel + 1,
				__('Guide price for the whole job', 'af-estimates'),
				{
					id: ids.range,
					className: 'af-estimate__range-title',
				}
			),
			estimate.valid_days &&
				el('span', {
					className: 'af-estimate__badge',
					text: sprintf(
						/* translators: %s: number of days the estimate is valid for. */
						_n(
							'Valid %s day',
							'Valid %s days',
							estimate.valid_days,
							'af-estimates'
						),
						estimate.valid_days
					),
				})
		),
		el('p', {
			className: 'af-estimate__range-amount',
			text: money.range(estimate.low, estimate.high),
		}),
		bar,
		el('p', {
			className: 'af-estimate__range-note',
			text: hasQuestions
				? __(
						'Answer these to narrow the range. The fixed price comes after your site visit.',
						'af-estimates'
					)
				: __(
						'The fixed price comes after your site visit.',
						'af-estimates'
					),
		})
	);
}

function linesCard(estimate, { money, locale, headingLevel }, ids) {
	const items = Array.isArray(estimate.items) ? estimate.items : [];
	const management = estimate.management;
	const managementLabel = __(
		'Project management and site care',
		'af-estimates'
	);
	const totalLabel = __('Total, rounded', 'af-estimates');

	const tableRows = items.map((item) =>
		el(
			'tr',
			{},
			el(
				'th',
				{ scope: 'row' },
				item.label,
				item.note &&
					el('span', {
						className: 'af-estimate__line-note',
						text: item.note,
					})
			),
			el('td', {
				text: formatQuantity(item.quantity, item.unit, locale),
			}),
			el('td', { className: 'is-number', text: money.format(item.low) }),
			el('td', { className: 'is-number', text: money.format(item.high) })
		)
	);
	if (management) {
		tableRows.push(
			el(
				'tr',
				{},
				el('th', { scope: 'row', text: managementLabel }),
				el('td', { text: formatPercent(management.percent, locale) }),
				el('td', {
					className: 'is-number',
					text: money.format(management.low),
				}),
				el('td', {
					className: 'is-number',
					text: money.format(management.high),
				})
			)
		);
	}

	const table = el(
		'table',
		{ className: 'af-estimate__table', 'aria-labelledby': ids.lines },
		el(
			'thead',
			{},
			el(
				'tr',
				{},
				el('th', { scope: 'col', text: __('Item', 'af-estimates') }),
				el('th', { scope: 'col', text: __('Amount', 'af-estimates') }),
				el('th', {
					scope: 'col',
					className: 'is-number',
					text: __('Low', 'af-estimates'),
				}),
				el('th', {
					scope: 'col',
					className: 'is-number',
					text: __('High', 'af-estimates'),
				})
			)
		),
		el('tbody', {}, tableRows),
		el(
			'tfoot',
			{},
			el(
				'tr',
				{},
				el('th', { scope: 'row', colspan: '2', text: totalLabel }),
				el('td', {
					className: 'is-number',
					text: money.format(estimate.low),
				}),
				el('td', {
					className: 'is-number',
					text: money.format(estimate.high),
				})
			)
		)
	);

	const listRow = (label, detail, low, high) =>
		el(
			'li',
			{ className: 'af-estimate__list-row' },
			el(
				'span',
				{},
				label,
				detail &&
					el('small', {
						className: 'af-estimate__line-note',
						text: detail,
					})
			),
			el('span', {
				className: 'af-estimate__list-amount',
				text: money.compactRange(low, high),
			})
		);
	// A lone "1" says nothing on a small screen; the visitor's note says more.
	const listDetail = (item) =>
		'each' === item.unit && 1 === item.quantity && item.note
			? item.note
			: formatQuantity(item.quantity, item.unit, locale);
	const listRows = items.map((item) =>
		listRow(item.label, listDetail(item), item.low, item.high)
	);
	if (management) {
		listRows.push(
			listRow(
				managementLabel,
				formatPercent(management.percent, locale),
				management.low,
				management.high
			)
		);
	}
	const visible = listRows.slice(0, PHONE_VISIBLE_LINES);
	const more = listRows.slice(PHONE_VISIBLE_LINES);

	const list = el(
		'div',
		{ className: 'af-estimate__list' },
		el('ul', {}, visible),
		more.length > 0 &&
			el(
				'details',
				{ className: 'af-estimate__list-more' },
				el('summary', {
					text: sprintf(
						/* translators: %s: number of hidden lines. */
						_n(
							'Show %s more line',
							'Show %s more lines',
							more.length,
							'af-estimates'
						),
						more.length
					),
				}),
				el('ul', {}, more)
			),
		el(
			'p',
			{ className: 'af-estimate__list-row af-estimate__list-total' },
			el('span', { text: totalLabel }),
			el('span', {
				className: 'af-estimate__list-amount',
				text: money.compactRange(estimate.low, estimate.high),
			})
		)
	);

	return el(
		'section',
		{
			className: 'af-estimate__card af-estimate__lines',
			'aria-labelledby': ids.lines,
		},
		el(
			'div',
			{ className: 'af-estimate__card-head' },
			sectionHeading(
				headingLevel + 1,
				__("What's in it", 'af-estimates'),
				{
					id: ids.lines,
					className: 'af-estimate__card-title',
				}
			),
			el('p', {
				className: 'af-estimate__hint',
				text: __('Prices from our price book', 'af-estimates'),
			})
		),
		table,
		list
	);
}

function questionsCard(estimate, { headingLevel, onUpdate }, ids) {
	const questions = estimate.questions.filter(
		(question) =>
			Array.isArray(question.options) && question.options.length > 0
	);
	if (0 === questions.length) {
		return null;
	}

	const previous = estimate.answers ?? {};
	const total = questions.length;
	const fieldsets = questions.map((question, index) => {
		const name = `${ids.prefix}-q${index}`;
		const whyId = `${name}-why`;
		return el(
			'fieldset',
			{
				className: 'af-estimate__question',
				'aria-describedby': question.why ? whyId : null,
			},
			el('legend', { text: question.question }),
			el(
				'div',
				{ className: 'af-estimate__chips' },
				question.options.map((option) =>
					el(
						'label',
						{ className: 'af-estimate__chip' },
						el('input', {
							type: 'radio',
							name,
							value: option,
							checked: previous[question.question] === option,
						}),
						el('span', { text: option })
					)
				)
			),
			question.why &&
				el('p', {
					className: 'af-estimate__hint',
					id: whyId,
					text: question.why,
				})
		);
	});

	const chosen = () =>
		Object.fromEntries(
			questions
				.map((question, index) => [
					question.question,
					fieldsets[index].querySelector('input:checked')?.value,
				])
				.filter(([, value]) => value)
		);

	const answered = el('p', {
		className: 'af-estimate__hint',
		role: 'status',
		text: answeredMessage(Object.keys(chosen()).length, total),
	});
	const status = el('p', { className: 'af-estimate__hint', role: 'status' });
	const stepCount = el('span', { className: 'af-estimate__step-count' });

	const update = el('button', {
		type: 'button',
		className:
			'af-estimate__button af-estimate__button--secondary af-estimate__update',
		text: __('Update my range', 'af-estimates'),
	});

	const section = el(
		'section',
		{
			className: 'af-estimate__card af-estimate__questions',
			'aria-labelledby': ids.questions,
		},
		el(
			'div',
			{ className: 'af-estimate__card-head' },
			sectionHeading(
				headingLevel + 1,
				__('Tighten the range', 'af-estimates'),
				{
					id: ids.questions,
					className: 'af-estimate__card-title',
				}
			),
			stepCount
		),
		el('p', {
			className: 'af-estimate__hint',
			text: __(
				"Answer any you know. Skip the rest; we'll ask at the visit.",
				'af-estimates'
			),
		}),
		fieldsets
	);

	// Small screens show one question at a time; CSS hides the others there.
	let step = 0;
	const goTo = (next, moveFocus) => {
		step = Math.min(next, total - 1);
		fieldsets.forEach((fieldset, index) =>
			fieldset.classList.toggle('is-current', index === step)
		);
		section.classList.toggle('is-last-step', step === total - 1);
		stepCount.textContent = sprintf(
			/* translators: 1: number of the question shown, 2: questions asked. */
			__('%1$s of %2$s', 'af-estimates'),
			step + 1,
			total
		);
		if (moveFocus) {
			(
				fieldsets[step].querySelector('input:checked') ??
				fieldsets[step].querySelector('input')
			).focus();
		}
	};
	const stepper = el(
		'div',
		{ className: 'af-estimate__stepper' },
		el('button', {
			type: 'button',
			className: 'af-estimate__button af-estimate__button--secondary',
			text: __('Skip', 'af-estimates'),
			onClick: () => {
				fieldsets[step].querySelectorAll('input').forEach((input) => {
					input.checked = false;
				});
				answered.textContent = answeredMessage(
					Object.keys(chosen()).length,
					total
				);
				goTo(step + 1, true);
			},
		}),
		el('button', {
			type: 'button',
			className: 'af-estimate__button af-estimate__button--secondary',
			text: __('Next question', 'af-estimates'),
			onClick: () => goTo(step + 1, true),
		})
	);
	goTo(0, false);

	section.addEventListener('change', () => {
		answered.textContent = answeredMessage(
			Object.keys(chosen()).length,
			total
		);
		status.textContent = '';
	});

	update.addEventListener('click', async () => {
		if (isBusy(update)) {
			return;
		}
		const answers = chosen();
		if (0 === Object.keys(answers).length) {
			status.textContent = __(
				'Choose an answer to at least one question first.',
				'af-estimates'
			);
			return;
		}
		setBusy(update, true);
		status.textContent = __('Updating your range…', 'af-estimates');
		const outcome = await onUpdate(answers);
		setBusy(update, false);
		status.textContent = outcome?.message ?? '';
	});

	section.append(
		stepper,
		el('div', { className: 'af-estimate__actions' }, update, answered),
		status
	);
	return section;
}

function visitCard(estimate, { headingLevel, bookingUrl, onEmail }, ids) {
	const status = el('p', {
		className: 'af-estimate__hint',
		role: 'status',
		text: estimate.email_sent
			? sprintf(
					/* translators: %s: the visitor's email address. */
					__('We sent a copy to %s.', 'af-estimates'),
					estimate.email
				)
			: '',
	});
	const email = el('button', {
		type: 'button',
		className:
			'af-estimate__button af-estimate__button--secondary af-estimate__button--block',
		text: __('Email me this estimate', 'af-estimates'),
	});
	email.addEventListener('click', async () => {
		if (isBusy(email)) {
			return;
		}
		setBusy(email, true);
		status.textContent = __('Sending…', 'af-estimates');
		const outcome = await onEmail();
		setBusy(email, false);
		status.textContent = outcome.message;
	});

	return el(
		'section',
		{ className: 'af-estimate__visit', 'aria-labelledby': ids.visit },
		sectionHeading(
			headingLevel + 1,
			__('Next: a free site visit', 'af-estimates'),
			{
				id: ids.visit,
				className: 'af-estimate__card-title',
			}
		),
		el('p', {
			text: __(
				'Sam, your project lead, measures, checks behind the walls and turns this into one fixed price. About 45 minutes.',
				'af-estimates'
			),
		}),
		bookingUrl &&
			el('a', {
				className:
					'af-estimate__button af-estimate__button--primary af-estimate__button--block',
				href: bookingUrl,
				text: __('Book a visit', 'af-estimates'),
			}),
		email,
		status
	);
}

function assumedCard(estimate, { money, headingLevel }, ids) {
	const assumptions = Array.isArray(estimate.assumptions)
		? estimate.assumptions
		: [];
	const excluded = Array.isArray(estimate.not_included)
		? estimate.not_included
		: [];
	if (!assumptions.length && !excluded.length) {
		return null;
	}

	const priced = (line) =>
		Number.isFinite(line.low) && Number.isFinite(line.high)
			? sprintf(
					/* translators: 1: something not included, 2: its price range. */
					__('%1$s: %2$s', 'af-estimates'),
					line.label,
					money.inlineRange(line.low, line.high)
				)
			: line.label;

	return el(
		'section',
		{
			className: 'af-estimate__card af-estimate__assumed',
			'aria-labelledby': ids.assumed,
		},
		assumptions.length > 0 && [
			sectionHeading(headingLevel + 1, __('We assumed', 'af-estimates'), {
				id: ids.assumed,
				className: 'af-estimate__card-title',
			}),
			el(
				'ul',
				{},
				assumptions.map((text) => el('li', { text }))
			),
		],
		excluded.length > 0 && [
			sectionHeading(
				headingLevel + 1,
				__('Not included', 'af-estimates'),
				{
					id: assumptions.length ? null : ids.assumed,
					className: 'af-estimate__card-title',
				}
			),
			el(
				'ul',
				{},
				excluded.map((line) => el('li', { text: priced(line) }))
			),
		]
	);
}

/**
 * Builds the result view for an `estimate` answer.
 *
 * @param {Object}        estimate An `estimate` answer.
 * @param {ResultContext} context  Formatters, settings and callbacks.
 * @return {{node: HTMLElement, range: HTMLElement}} The view, and the range card to focus after an update.
 */
export function renderEstimate(estimate, context) {
	instance += 1;
	const prefix = `af-result-${instance}`;
	const ids = {
		prefix,
		range: `${prefix}-range`,
		lines: `${prefix}-lines`,
		questions: `${prefix}-questions`,
		visit: `${prefix}-visit`,
		assumed: `${prefix}-assumed`,
	};

	const range = rangeCard(estimate, context, ids);
	const node = el(
		'div',
		{ className: 'af-estimate__result-grid' },
		el(
			'div',
			{ className: 'af-estimate__result-main' },
			range,
			linesCard(estimate, context, ids),
			Array.isArray(estimate.questions) &&
				questionsCard(estimate, context, ids)
		),
		el(
			'div',
			{ className: 'af-estimate__result-side' },
			visitCard(estimate, context, ids),
			assumedCard(estimate, context, ids),
			estimate.disclosure &&
				el(
					'p',
					{ className: 'af-estimate__disclosure' },
					infoIcon(),
					el('span', { text: estimate.disclosure })
				)
		)
	);

	return { node, range };
}
