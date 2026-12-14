/**
 * What the visitor typed and their last estimate, kept in sessionStorage so a
 * reload, a slip of the back button or a failed request never loses them.
 * Storage can be full or switched off (some private windows); the form still
 * works then, it just can't remember, so those errors are deliberately ignored.
 */

const DRAFT_KEY = 'af-estimates:draft';
const LAST_ESTIMATE_KEY = 'af-estimates:last-estimate';

function read(key) {
	try {
		const stored = window.sessionStorage.getItem(key);
		return stored ? JSON.parse(stored) : null;
	} catch {
		return null;
	}
}

function write(key, value) {
	try {
		window.sessionStorage.setItem(key, JSON.stringify(value));
	} catch {
		// Nothing to tell the visitor: see the note at the top of this file.
	}
}

/**
 * @return {Object<string, string>} Saved form values, or an empty object.
 */
export function readDraft() {
	const draft = read(DRAFT_KEY);
	return draft && 'object' === typeof draft ? draft : {};
}

/**
 * Merges values into the saved draft.
 *
 * @param {Object<string, string>} values Field name to value.
 */
export function saveDraft(values) {
	write(DRAFT_KEY, { ...readDraft(), ...values });
}

/**
 * @return {Object|null} The last `estimate` answer, or null.
 */
export function readLastEstimate() {
	const estimate = read(LAST_ESTIMATE_KEY);
	return estimate && 'estimate' === estimate.status ? estimate : null;
}

/**
 * @param {Object} estimate An `estimate` answer from the REST route.
 */
export function saveLastEstimate(estimate) {
	write(LAST_ESTIMATE_KEY, estimate);
}
