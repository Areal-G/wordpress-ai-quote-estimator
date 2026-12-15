/**
 * The follow-up questions on a finished estimate: one chip group per
 * question, "Update my range", and on small screens a stepper that shows one
 * question at a time.
 */

import { __, _n, sprintf } from '@wordpress/i18n';

import { el } from '../lib/dom';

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

/**
 * Marks a button busy without disabling it, so it keeps focus and stays in
 * the tab order while its request runs.
 *
 * @param {HTMLButtonElement} button Button.
 * @param {boolean}           busy   Whether its request is running.
 */
export function setBusy(button, busy) {
	if (busy) {
		button.setAttribute('aria-disabled', 'true');
	} else {
		button.removeAttribute('aria-disabled');
	}
}

/**
 * @param {HTMLButtonElement} button Button.
 * @return {boolean} Whether its request is still running.
 */
export const isBusy = (button) =>
	'true' === button.getAttribute('aria-disabled');

/**
 * @typedef {Object} QuestionsContext
 * @property {number}                                                                    headingLevel Level of the block's main heading.
 * @property {(answers: Object<string, string>) => Promise<{message: string}|undefined>} onUpdate     Re-prices with the answers;
 *                                                                                                    resolves with a message when the range could not be updated.
 */

/**
 * The "Tighten the range" card.
 *
 * @param {Object}           estimate    An `estimate` answer.
 * @param {QuestionsContext} context     Heading level and the update callback.
 * @param {Object}           ids         Element ids for this result.
 * @param {string}           ids.prefix  Prefix for the questions' names.
 * @param {string}           ids.section Id for the card's heading.
 * @return {HTMLElement|null} The card, or nothing when no question has choices.
 */
export function questionsCard(estimate, { headingLevel, onUpdate }, ids) {
	const questions = (estimate.questions ?? []).filter(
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
			'aria-labelledby': ids.section,
		},
		el(
			'div',
			{ className: 'af-estimate__card-head' },
			el(`h${Math.min(headingLevel + 1, 6)}`, {
				id: ids.section,
				className: 'af-estimate__card-title',
				text: __('Tighten the range', 'af-estimates'),
			}),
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
	const currentAnswer = () => fieldsets[step].querySelector('input:checked');
	const showAnswered = () => {
		answered.textContent = answeredMessage(
			Object.keys(chosen()).length,
			total
		);
	};

	// "Skip" never drops a choice without saying so: with an answer picked it
	// reads "Clear and skip".
	const skip = el('button', {
		type: 'button',
		className: 'af-estimate__button af-estimate__button--secondary',
		onClick: () => {
			const answer = currentAnswer();
			if (answer) {
				answer.checked = false;
				showAnswered();
			}
			goTo(step + 1, true);
		},
	});
	const labelSkip = () => {
		skip.textContent = currentAnswer()
			? __('Clear and skip', 'af-estimates')
			: __('Skip', 'af-estimates');
	};
	const back = el('button', {
		type: 'button',
		className: 'af-estimate__back',
		text: __('Previous question', 'af-estimates'),
		onClick: () => goTo(step - 1, true),
	});

	function goTo(next, moveFocus) {
		step = Math.max(0, Math.min(next, total - 1));
		fieldsets.forEach((fieldset, index) =>
			fieldset.classList.toggle('is-current', index === step)
		);
		section.classList.toggle('is-last-step', step === total - 1);
		back.hidden = 0 === step;
		labelSkip();
		stepCount.textContent = sprintf(
			/* translators: 1: number of the question shown, 2: questions asked. */
			__('%1$s of %2$s', 'af-estimates'),
			step + 1,
			total
		);
		if (moveFocus) {
			(currentAnswer() ?? fieldsets[step].querySelector('input')).focus();
		}
	}

	const stepper = el(
		'div',
		{ className: 'af-estimate__stepper' },
		skip,
		el('button', {
			type: 'button',
			className: 'af-estimate__button af-estimate__button--secondary',
			text: __('Next question', 'af-estimates'),
			onClick: () => goTo(step + 1, true),
		})
	);
	goTo(0, false);

	section.addEventListener('change', () => {
		showAnswered();
		labelSkip();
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
		back,
		el('div', { className: 'af-estimate__actions' }, update, answered),
		status
	);
	return section;
}
