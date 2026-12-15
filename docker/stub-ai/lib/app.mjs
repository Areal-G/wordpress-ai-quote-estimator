/**
 * The stand-in server: answers the plugin's Messages API call from recorded answers, takes webhook posts like the
 * n8n lead qualifier's intake, records every request, and lets tests switch on outages.
 */
import { readFileSync, readdirSync } from 'node:fs';
import { createServer } from 'node:http';
import { join } from 'node:path';
import { setTimeout as wait } from 'node:timers/promises';

import {
	isObject,
	newRequestId,
	parseJson,
	readBody,
	sendJson,
} from './http.mjs';
import {
	checkBody,
	checkHeaders,
	extractRequest,
	pickFixture,
} from './messages.mjs';
import { checkLead, secretMatches, signatureProblem } from './webhook.mjs';

export const MESSAGES_MODES = ['ok', 'down', 'slow', 'refuse'];
export const WEBHOOK_MODES = ['ok', 'fail'];

// API keys are masked. The webhook secret is not: it is the stack's own fixed value, and tests compare it.
const MASKED_HEADERS = ['x-api-key', 'authorization'];
const MAX_CALLS = 500;

/**
 * @typedef {Object} StubOptions
 * @property {string} fixturesDir   Folder with the recorded Messages API answers.
 * @property {string} webhookSecret Expected `X-Webhook-Secret` in header mode; the HMAC key for `X-Signature` in signed mode.
 * @property {number} delayMs       Wait before a Messages API answer, so the visitor sees the working state.
 * @property {number} slowMs        Wait in "slow" mode: longer than the plugin's timeout.
 */

/**
 * @typedef {Object} Mode
 * @property {'ok'|'down'|'slow'|'refuse'} messages How the Messages API answers.
 * @property {'ok'|'fail'}                 webhook  How the lead intake answers.
 * @property {number}                      delay_ms Wait before a normal Messages API answer.
 * @property {number}                      slow_ms  Wait in "slow" mode.
 */

/**
 * Loads every `*.json` answer in the fixtures folder, keyed by file name without the extension.
 *
 * @param {string} dir
 * @return {Map<string, object>} Recorded answers.
 */
export function loadFixtures(dir) {
	const fixtures = new Map();
	for (const file of readdirSync(dir)) {
		if (file.endsWith('.json')) {
			fixtures.set(
				file.slice(0, -'.json'.length),
				JSON.parse(readFileSync(join(dir, file), 'utf8'))
			);
		}
	}
	const needed = [
		'kitchen-galley',
		'bathroom-walk-in',
		'needs-detail',
		'not-a-job',
		'refusal',
	];
	const missing = needed.filter((name) => !fixtures.has(name));
	if (missing.length > 0) {
		throw new Error(
			`Recorded answers missing in ${dir}: ${missing.join(', ')}`
		);
	}
	return fixtures;
}

/**
 * @param {import('node:http').IncomingHttpHeaders} headers
 * @return {Record<string, string>} The headers with API keys replaced by `***`.
 */
function maskHeaders(headers) {
	const masked = {};
	for (const [name, value] of Object.entries(headers)) {
		masked[name] = MASKED_HEADERS.includes(name) ? '***' : String(value);
	}
	return masked;
}

/**
 * Validates a `POST /__mode` body.
 *
 * @param {unknown} body
 * @return {string|null} What is wrong, or null.
 */
function modeError(body) {
	if (!isObject(body)) {
		return 'Send a JSON object, for example {"messages":"down"}.';
	}
	const allowed = ['messages', 'webhook', 'delay_ms', 'slow_ms'];
	const unknown = Object.keys(body).filter((key) => !allowed.includes(key));
	if (unknown.length > 0) {
		return `Unknown setting: ${unknown.join(', ')}.`;
	}
	if ('messages' in body && !MESSAGES_MODES.includes(body.messages)) {
		return `messages must be one of ${MESSAGES_MODES.join(', ')}.`;
	}
	if ('webhook' in body && !WEBHOOK_MODES.includes(body.webhook)) {
		return `webhook must be one of ${WEBHOOK_MODES.join(', ')}.`;
	}
	for (const key of ['delay_ms', 'slow_ms']) {
		if (key in body && (!Number.isInteger(body[key]) || body[key] < 0)) {
			return `${key} must be a whole number of milliseconds.`;
		}
	}
	return null;
}

/**
 * Creates the stand-in server (not yet listening).
 *
 * @param {StubOptions} options
 * @return {import('node:http').Server} The server.
 */
export function createStubServer(options) {
	const fixtures = loadFixtures(options.fixturesDir);
	const defaults = {
		messages: 'ok',
		webhook: 'ok',
		delay_ms: options.delayMs,
		slow_ms: options.slowMs,
	};
	/** @type {Mode} */
	let mode = { ...defaults };
	const calls = [];
	const closing = new AbortController();

	/**
	 * Waits, unless the server is shutting down.
	 *
	 * @param {number} ms
	 */
	const pause = async (ms) => {
		if (ms > 0) {
			await wait(ms, undefined, { signal: closing.signal });
		}
	};

	/**
	 * @param {import('node:http').ServerResponse} response
	 * @param {Object}                             call
	 * @param {number}                             status
	 * @param {string}                             type
	 * @param {string}                             message
	 */
	const apiError = (response, call, status, type, message) => {
		const requestId = newRequestId();
		call.status = status;
		call.error = message;
		sendJson(
			response,
			status,
			{ type: 'error', error: { type, message }, request_id: requestId },
			{ 'request-id': requestId }
		);
	};

	const handleMessages = async (request, response, raw, call) => {
		const headerProblem = checkHeaders(request.headers);
		if (headerProblem) {
			return apiError(
				response,
				call,
				headerProblem.status,
				headerProblem.type,
				headerProblem.message
			);
		}
		const body = parseJson(raw);
		if (body === undefined) {
			return apiError(
				response,
				call,
				400,
				'invalid_request_error',
				'There was an error parsing the body of your request: it is not valid JSON'
			);
		}
		const bodyProblem = checkBody(body, request.headers);
		if (bodyProblem) {
			return apiError(
				response,
				call,
				bodyProblem.status,
				bodyProblem.type,
				bodyProblem.message
			);
		}
		const visitorRequest = extractRequest(body.messages);
		if (!visitorRequest) {
			return apiError(
				response,
				call,
				400,
				'invalid_request_error',
				'Stand-in server: the user message has no <request>{...}</request> JSON to answer from'
			);
		}

		if (mode.messages === 'down') {
			return apiError(
				response,
				call,
				529,
				'overloaded_error',
				'Overloaded'
			);
		}
		await pause(mode.messages === 'slow' ? mode.slow_ms : mode.delay_ms);

		const name =
			mode.messages === 'refuse'
				? 'refusal'
				: pickFixture(visitorRequest);
		const requestId = newRequestId();
		call.status = 200;
		call.answer = name;
		sendJson(response, 200, fixtures.get(name), {
			'request-id': requestId,
		});
	};

	const handleWebhook = (request, response, raw, call) => {
		const reply = (status, body) => {
			call.status = status;
			sendJson(response, status, body);
		};
		if (mode.webhook === 'fail') {
			return reply(502, { message: 'Bad gateway' });
		}
		const secretHeader = request.headers['x-webhook-secret'];
		if (secretHeader !== undefined) {
			// Header mode, as n8n's Header Auth checks it.
			if (!secretMatches(secretHeader, options.webhookSecret)) {
				return reply(403, { message: 'Authorization data is wrong!' });
			}
		} else if (request.headers['x-signature'] === undefined) {
			return reply(403, { message: 'Authorization data is wrong!' });
		} else {
			const problem = signatureProblem(
				request.headers['x-signature'],
				request.headers['x-webhook-timestamp'],
				raw,
				options.webhookSecret
			);
			if (problem) {
				return reply(401, { accepted: false, errors: [problem] });
			}
		}
		const body = parseJson(raw);
		if (body === undefined) {
			return reply(400, {
				accepted: false,
				errors: ['body is not valid JSON'],
			});
		}
		const lead = checkLead(body);
		call.route = lead.route;
		if (lead.route === 'invalid') {
			return reply(422, { accepted: false, errors: lead.errors });
		}
		// The qualifier answers bots like a normal lead so they learn nothing; it just does not store them.
		return reply(lead.route === 'bot' ? 200 : 202, { accepted: true });
	};

	const server = createServer(async (request, response) => {
		const url = new URL(request.url, 'http://stub.local');
		const route = `${request.method} ${url.pathname}`;

		if (route === 'GET /__health') {
			return sendJson(response, 200, { ok: true });
		}
		if (route === 'GET /__calls') {
			const path = url.searchParams.get('path');
			return sendJson(
				response,
				200,
				path ? calls.filter((call) => call.path === path) : calls
			);
		}
		if (route === 'POST /__reset') {
			calls.length = 0;
			mode = { ...defaults };
			return sendJson(response, 200, mode);
		}
		if (route === 'GET /__mode') {
			return sendJson(response, 200, mode);
		}

		const raw = await readBody(request);

		if (route === 'POST /__mode') {
			const body = parseJson(raw);
			const problem = modeError(body);
			if (problem) {
				return sendJson(response, 400, { error: problem });
			}
			mode = { ...mode, ...body };
			return sendJson(response, 200, mode);
		}

		if (route !== 'POST /v1/messages' && route !== 'POST /webhook/lead') {
			return sendJson(response, 404, {
				error: `Nothing at ${route}`,
			});
		}

		const call = {
			at: new Date().toISOString(),
			method: request.method,
			path: url.pathname,
			headers: maskHeaders(request.headers),
			// Exactly as received, so a test can check the HMAC signature against it.
			body: raw,
			status: null,
		};
		calls.push(call);
		calls.splice(0, calls.length - MAX_CALLS);

		try {
			if (url.pathname === '/v1/messages') {
				await handleMessages(request, response, raw, call);
			} else {
				handleWebhook(request, response, raw, call);
			}
		} catch (error) {
			// Shutting down mid-wait: drop the connection like a server that went away.
			if (error.name === 'AbortError') {
				response.destroy();
				return;
			}
			call.status = 500;
			call.error = error.message;
			if (!response.headersSent) {
				sendJson(response, 500, { error: error.message });
			}
		}
	});

	server.on('close', () => closing.abort());
	return server;
}
