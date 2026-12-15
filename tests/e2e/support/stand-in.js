/**
 * Client for the stand-in server. It answers the plugin's Messages API calls
 * with the recorded answers and receives the webhook, so the suite never
 * reaches api.anthropic.com or a real CRM.
 */

export const STAND_IN_URL =
	process.env.AF_STAND_IN_URL ||
	`http://localhost:${process.env.STUB_PORT || 8641}`;

const MESSAGES_PATH = '/v1/messages';

/**
 * @typedef {Object} RecordedCall
 * @property {string}                 method  HTTP method.
 * @property {string}                 path    Request path.
 * @property {Record<string, string>} headers Lower-case header names.
 * @property {string}                 body    Raw request body, as sent.
 */

export class StandIn {
	/**
	 * @param {import('@playwright/test').APIRequestContext} request
	 */
	constructor(request) {
		this.request = request;
	}

	/** Forgets the recorded calls and answers normally again. */
	async reset() {
		await this.#post('/__reset');
	}

	/**
	 * Switches how the stand-in answers from now on.
	 *
	 * @param {Object}                      modes
	 * @param {'ok'|'down'|'slow'|'refuse'} [modes.messages] Messages API.
	 * @param {'ok'|'fail'}                 [modes.webhook]  Webhook intake.
	 */
	async setMode({ messages = 'ok', webhook = 'ok' } = {}) {
		await this.#post('/__mode', { messages, webhook });
	}

	/** @return {Promise<RecordedCall[]>} Every call since the last reset. */
	async calls() {
		const response = await this.request.get(`${STAND_IN_URL}/__calls`);
		await this.#assertOk(response);
		return response.json();
	}

	/** @return {Promise<RecordedCall[]>} Messages API calls, oldest first. */
	async messagesCalls() {
		const calls = await this.calls();
		return calls.filter((call) => call.path === MESSAGES_PATH);
	}

	/** @return {Promise<RecordedCall[]>} Calls the webhook intake received. */
	async webhookCalls() {
		const calls = await this.calls();
		return calls.filter((call) => call.path !== MESSAGES_PATH);
	}

	/**
	 * The cron container may send an earlier test's lead at any moment, so
	 * tests look only at the sends of their own lead.
	 *
	 * @param {string} reference Estimate reference, or AF-TEST for a test lead.
	 * @return {Promise<RecordedCall[]>} Webhook sends of that lead.
	 */
	async webhookSendsOf(reference) {
		const calls = await this.webhookCalls();
		return calls.filter(
			(call) => JSON.parse(call.body).estimate_id === reference
		);
	}

	async #post(path, data) {
		const response = await this.request.post(`${STAND_IN_URL}${path}`, {
			data,
		});
		await this.#assertOk(response);
	}

	async #assertOk(response) {
		if (!response.ok()) {
			throw new Error(
				`Stand-in server answered ${response.status()} for ${response.url()}: ${await response.text()}`
			);
		}
	}
}
