/**
 * Calls to the estimate REST routes. Every answer, error or not, comes back as
 * `{ status, data }`; only a failed connection throws, so callers can tell
 * "the server said no" from "we never reached it".
 */

// The Claude call can take up to a minute on the server; give it some slack.
const TIMEOUT_MS = 90000;

/**
 * @param {string} url     Route URL.
 * @param {Object} body    JSON body.
 * @param {string} [nonce] WordPress REST nonce, printed only for signed-in users.
 * @return {Promise<{status: number, data: Object|null}>} HTTP status and parsed body.
 * @throws {Error} When the request never got an answer (offline, timed out).
 */
async function postJson(url, body, nonce) {
	const response = await window.fetch(url, {
		method: 'POST',
		credentials: 'same-origin',
		// Visitors who aren't signed in get no nonce, so a cached page never
		// carries an expired one; the server checks their requests' origin instead.
		headers: {
			Accept: 'application/json',
			'Content-Type': 'application/json',
			...(nonce ? { 'X-WP-Nonce': nonce } : {}),
		},
		body: JSON.stringify(body),
		signal: AbortSignal.timeout(TIMEOUT_MS),
	});

	let data = null;
	try {
		data = await response.json();
	} catch {
		// A proxy error page or an empty body: the status alone says what happened.
	}

	return { status: response.status, data };
}

/**
 * @typedef {Promise<{status: number, data: Object|null}>} ApiAnswer
 *
 * @typedef {Object} EstimateApi
 * @property {(request: Object) => ApiAnswer}                                   requestEstimate Asks for a new estimate.
 * @property {(reference: string, token: string, answers: Object) => ApiAnswer} answerQuestions Re-prices with the visitor's answers.
 * @property {(reference: string, token: string) => ApiAnswer}                  emailEstimate   Sends the visitor another copy.
 */

/**
 * The routes for one block, bound to its configuration.
 *
 * @param {{restUrl: string, nonce?: string}} config Route base URL, and the nonce for signed-in users.
 * @return {EstimateApi} API calls.
 */
export function createEstimateApi({ restUrl, nonce }) {
	const estimateUrl = (reference, action) =>
		`${restUrl}/${encodeURIComponent(reference)}/${action}`;

	return {
		requestEstimate: (request) => postJson(restUrl, request, nonce),
		answerQuestions: (reference, token, answers) =>
			postJson(
				estimateUrl(reference, 'answers'),
				{ token, answers },
				nonce
			),
		emailEstimate: (reference, token) =>
			postJson(estimateUrl(reference, 'email'), { token }, nonce),
	};
}
