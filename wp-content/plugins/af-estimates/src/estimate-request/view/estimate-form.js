/**
 * The full estimate form: checks what was typed, sends it, shows progress and
 * then the answer, whatever it is. Nothing the visitor typed is ever cleared.
 */

import { __, sprintf } from '@wordpress/i18n';

import { createEstimateApi } from '../lib/api';
import { focusElement } from '../lib/dom';
import { createMoney, pageLocale } from '../lib/format';
import {
	readDraft,
	readLastEstimate,
	saveDraft,
	saveLastEstimate,
} from '../lib/storage';
import { validateRequest } from '../lib/validation';
import {
	FIELDS,
	controlFor,
	defaultSummaryTitle,
	fieldsWithErrors,
	readDraftValues,
	readValues,
	showFieldErrors,
	showSummary,
	updateCount,
	writeValues,
} from './form-fields';
import { renderEstimate, resultLead, resultTitle } from './result';
import {
	byHandCard,
	createProgress,
	failureCard,
	limitReachedMessage,
	notAJobCard,
	rateLimitCard,
	reloadCard,
} from './states';

const STEP_FOR_VIEW = {
	form: 'project',
	working: 'project',
	result: 'estimate',
};

/**
 * @param {HTMLElement} node Element.
 * @return {boolean} Whether all of it is inside the window.
 */
function isOnScreen(node) {
	const box = node.getBoundingClientRect();
	return box.top >= 0 && box.bottom <= window.innerHeight;
}

/**
 * Reads the block's settings from its `data-af-config` attribute.
 *
 * @param {HTMLElement} root Block wrapper.
 * @return {Object} Settings printed by render.php.
 */
function readConfig(root) {
	return JSON.parse(root.dataset.afConfig);
}

/**
 * Enhances one server-rendered estimate form.
 *
 * @param {HTMLElement} root             Block wrapper (`.af-estimate--full`).
 * @param {Object}      [options]
 * @param {() => void}  [options.reload] Reloads the page; tests replace it.
 */
export function initEstimateForm(
	root,
	{ reload = () => window.location.reload() } = {}
) {
	const config = readConfig(root);
	const locale = pageLocale();
	const api = createEstimateApi(config);
	const headingLevel = Number(config.headingLevel) || 1;
	const rules = {
		projectTypes: config.projectTypes,
		homeBuilt: config.homeBuilt,
		start: config.start,
		finish: config.finish,
		minDescription: config.minDescription,
		maxDescription: config.maxDescription,
		maxName: config.maxName,
		maxPhone: config.maxPhone,
		locale,
	};

	const form = root.querySelector('[data-af-form]');
	const title = root.querySelector('[data-af-title]');
	const lead = root.querySelector('[data-af-lead]');
	const notice = root.querySelector('[data-af-notice]');
	const summary = root.querySelector('[data-af-summary]');
	const working = root.querySelector('[data-af-working]');
	const result = root.querySelector('[data-af-result]');
	const live = root.querySelector('[data-af-live]');
	const submitButton = form.querySelector('[type="submit"]');
	const estimateStep = root.querySelector('[data-af-step="estimate"]');
	const original = {
		title: title.textContent,
		lead: lead.textContent,
		estimateStep: estimateStep.textContent,
	};
	let submitHold = 0;

	let progress = null;
	let checkedOnce = false;

	const announce = (message) => {
		live.textContent = message;
	};

	const setView = (view) => {
		root.dataset.afView = view;
		form.hidden = 'form' !== view;
		working.hidden = 'working' !== view;
		result.hidden = 'result' !== view;
		if ('form' !== view) {
			notice.replaceChildren();
			summary.hidden = true;
		}
		if ('result' !== view) {
			title.textContent = original.title;
			lead.textContent = original.lead;
			lead.hidden = false;
		}
		estimateStep.textContent = original.estimateStep;
		// Only the result is busy while it is worked out; the progress card and
		// the live region stay readable.
		result.setAttribute('aria-busy', String('working' === view));
		for (const step of root.querySelectorAll('[data-af-step]')) {
			if (step.dataset.afStep === STEP_FOR_VIEW[view]) {
				step.setAttribute('aria-current', 'step');
			} else {
				step.removeAttribute('aria-current');
			}
		}
	};

	const showNotice = (card) => {
		setView('form');
		notice.replaceChildren(card);
		focusElement(card.querySelector('[tabindex="-1"]'));
	};

	// Without a summary title the field's own message is enough: the server
	// asking for more detail is one question, not a list of problems.
	const showErrors = (errors, summaryTitle = null) => {
		setView('form');
		checkedOnce = true;
		showFieldErrors(form, errors);
		if (summaryTitle) {
			showSummary(summary, form, errors, summaryTitle, headingLevel + 1);
		} else {
			summary.hidden = true;
		}
		const first = FIELDS.find((field) => errors[field]);
		if (first && summaryTitle) {
			// Show the summary's heading first, then move focus to the field
			// without scrolling the summary away if the field is on screen.
			summary.scrollIntoView({ block: 'start' });
			const control = controlFor(form, first);
			control.focus({ preventScroll: isOnScreen(control) });
		} else if (first) {
			controlFor(form, first).focus();
		} else {
			focusElement(summary);
		}
		const count = Object.keys(errors).length;
		announce(
			summaryTitle
				? sprintf(
						/* translators: %s: number of fields with a problem. */
						__(
							'Some details need another look: %s to fix.',
							'af-estimates'
						),
						count
					)
				: Object.values(errors).join(' ')
		);
	};

	const money = (estimate) =>
		createMoney({ locale, currency: estimate.currency || 'USD' });

	const showEstimate = (estimate, { focus, previous = null }) => {
		saveLastEstimate(estimate);
		const view = renderEstimate(estimate, {
			money: money(estimate),
			locale,
			headingLevel,
			previous,
			bookingUrl: config.bookingUrl,
			onUpdate: (answers) => updateAnswers(estimate, answers),
			onEmail: () => emailCopy(estimate),
		});
		result.replaceChildren(view.node);
		setView('result');
		title.textContent = resultTitle(estimate);
		lead.textContent = resultLead(estimate);
		const range = money(estimate).range(estimate.low, estimate.high);
		if ('range' === focus) {
			focusElement(view.range);
			announce(
				/* translators: %s: the new price range. */
				sprintf(__('Your range is now %s.', 'af-estimates'), range)
			);
		} else {
			focusElement(title);
			announce(
				sprintf(
					/* translators: %s: the price range. */
					__('Your estimate is ready: %s.', 'af-estimates'),
					range
				)
			);
		}
	};

	const showByHand = (answer) => {
		const card = byHandCard({
			answer,
			headingLevel: headingLevel + 1,
			homeUrl: config.homeUrl,
			phone: config.phone,
		});
		result.replaceChildren(card.node);
		setView('result');
		// There is no estimate yet: step 2 is the saved request.
		estimateStep.textContent = __('2 Request received', 'af-estimates');
		const firstName = readValues(form).name.trim().split(/\s+/)[0];
		title.textContent = firstName
			? /* translators: %s: the visitor's first name. */
				sprintf(__('Thanks, %s', 'af-estimates'), firstName)
			: __('Thanks', 'af-estimates');
		lead.hidden = true;
		focusElement(card.title);
	};

	// One place that turns any answer from the estimate route into a view.
	const handleAnswer = ({ status, data }) => {
		if (200 === status && 'estimate' === data?.status) {
			showEstimate(data, { focus: 'title' });
		} else if (200 === status && 'needs_detail' === data?.status) {
			const question = data.questions?.[0];
			showErrors({
				description: [question?.question, question?.why]
					.filter(Boolean)
					.join(' '),
			});
		} else if (200 === status && 'price_by_hand' === data?.status) {
			showByHand(data);
		} else if (200 === status && 'not_a_job' === data?.status) {
			showNotice(
				notAJobCard({ answer: data, headingLevel: headingLevel + 1 })
			);
		} else if (400 === status && data?.data?.params) {
			showErrors(data.data.params, data.message ?? defaultSummaryTitle());
		} else if (403 === status) {
			showNotice(
				reloadCard({
					headingLevel: headingLevel + 1,
					onReload: reload,
				})
			);
		} else if (429 === status) {
			holdSubmit(Number(data?.data?.retry_after ?? 0));
			const last = readLastEstimate();
			showNotice(
				rateLimitCard({
					error: data,
					headingLevel: headingLevel + 1,
					phone: config.phone,
					onShowLast: last
						? () => showEstimate(last, { focus: 'title' })
						: null,
				})
			);
		} else {
			showFailure(true);
		}
	};

	// After a 429 the button rests until the time the card gives, so a second
	// click can't hit the same limit.
	const holdSubmit = (seconds) => {
		if (seconds <= 0) {
			return;
		}
		window.clearTimeout(submitHold);
		submitButton.disabled = true;
		submitHold = window.setTimeout(() => {
			submitButton.disabled = false;
		}, seconds * 1000);
	};

	const send = async () => {
		const values = readValues(form);
		setView('working');
		progress = createProgress({
			projectType: values.project_type,
			headingLevel: headingLevel + 1,
			announce,
		});
		working.replaceChildren(progress.node);
		focusElement(progress.title);

		let answer;
		try {
			answer = await api.requestEstimate(values);
		} catch {
			answer = null;
		} finally {
			progress.stop();
			working.replaceChildren();
		}

		if (answer) {
			handleAnswer(answer);
		} else {
			showFailure(false);
		}
	};

	function showFailure(reached) {
		showNotice(
			failureCard({
				reached,
				headingLevel: headingLevel + 1,
				phone: config.phone,
				onRetry: send,
			})
		);
	}

	async function updateAnswers(estimate, answers) {
		let response;
		try {
			response = await api.answerQuestions(
				estimate.reference,
				estimate.token,
				answers
			);
		} catch {
			return {
				message: __(
					"We couldn't reach our server. Your answers are still picked; try again in a moment.",
					'af-estimates'
				),
			};
		}

		const { status, data } = response;
		if (200 === status && 'estimate' === data?.status) {
			showEstimate(data, { focus: 'range', previous: estimate });
			return undefined;
		}
		if (200 === status) {
			handleAnswer(response);
			return undefined;
		}
		if (429 === status) {
			return { message: limitReachedMessage(data) };
		}
		if (404 === status) {
			return {
				message: __(
					"We couldn't find this estimate any more. Please ask for a new one.",
					'af-estimates'
				),
			};
		}
		if (403 === status) {
			return {
				message: __(
					'This page has been open for a while. Reload it and try again.',
					'af-estimates'
				),
			};
		}
		return {
			message: __(
				'Something went wrong on our side. Please try again in a moment.',
				'af-estimates'
			),
		};
	}

	async function emailCopy(estimate) {
		let response;
		try {
			response = await api.emailEstimate(
				estimate.reference,
				estimate.token
			);
		} catch {
			return {
				message: __(
					"We couldn't reach our server. Try again in a moment.",
					'af-estimates'
				),
			};
		}

		const { status, data } = response;
		if (200 === status && data?.sent) {
			return {
				sent: true,
				message: sprintf(
					/* translators: %s: the visitor's email address. */
					__('We sent another copy to %s.', 'af-estimates'),
					data.email
				),
			};
		}
		if (429 === status) {
			return {
				message: __(
					'We can send one copy every 10 minutes. Please try again a little later.',
					'af-estimates'
				),
			};
		}
		if (403 === status) {
			return {
				message: __(
					'This page has been open for a while. Reload it and try again.',
					'af-estimates'
				),
			};
		}
		return {
			message: __(
				"We couldn't send the email just now. Please try again in a moment.",
				'af-estimates'
			),
		};
	}

	const onEdit = (event) => {
		if ('website' === event.target.name) {
			return;
		}
		saveDraft(readDraftValues(form));
		updateCount(form, locale);
		if (!checkedOnce) {
			return;
		}
		// After a failed send, keep messages current, but only for fields already
		// flagged: nobody wants errors on fields they haven't reached yet.
		const errors = validateRequest(readValues(form), rules);
		const shown = Object.fromEntries(
			fieldsWithErrors(form)
				.filter((field) => errors[field])
				.map((field) => [field, errors[field]])
		);
		showFieldErrors(form, shown);
		showSummary(
			summary,
			form,
			shown,
			defaultSummaryTitle(),
			headingLevel + 1
		);
	};

	const onSubmit = (event) => {
		event.preventDefault();
		notice.replaceChildren();
		const errors = validateRequest(readValues(form), rules);
		if (Object.keys(errors).length) {
			showErrors(errors, defaultSummaryTitle());
			return;
		}
		showFieldErrors(form, {});
		summary.hidden = true;
		send();
	};

	// A choice made on the home page card arrives in the address when scripts
	// were off there; the saved draft wins because it is newer.
	const draft = readDraft();
	const typeFromAddress = new URLSearchParams(window.location.search).get(
		'project_type'
	);
	writeValues(form, {
		...(typeFromAddress ? { project_type: typeFromAddress } : {}),
		...draft,
	});
	updateCount(form, locale);

	form.noValidate = true;
	form.addEventListener('input', onEdit);
	form.addEventListener('change', onEdit);
	form.addEventListener('submit', onSubmit);
}
