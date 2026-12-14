/**
 * The Messages API side of the stand-in: request checks that mirror the real API for the plugin's call, and the
 * rule that picks which recorded answer to send back.
 */
import { isObject } from './http.mjs';

export const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

/** Descriptions shorter than this get the "needs more detail" answer. */
export const NEEDS_DETAIL_BELOW = 60;

/** Models with no fallback model, so the plugin sends no `fallbacks` for them. */
const NO_FALLBACK_MODEL = /haiku/i;

const NOT_A_JOB = /\b(?:offers?|seo|backlinks?)\b/i;
const BATHROOM = /\bbathroom\b/i;
const REQUEST_BLOCK = /<request>([\s\S]*?)<\/request>/g;

/**
 * @typedef {Object} ApiError
 * @property {number} status  HTTP status.
 * @property {string} type    The API's error type, for example `invalid_request_error`.
 * @property {string} message What went wrong.
 */

/**
 * @param {string} message
 * @return {ApiError} A 400 invalid_request_error.
 */
const invalid = (message) => ({
	status: 400,
	type: 'invalid_request_error',
	message,
});

/**
 * Checks the headers the plugin must send.
 *
 * @param {import('node:http').IncomingHttpHeaders} headers
 * @return {ApiError|null} The first problem, or null.
 */
export function checkHeaders(headers) {
	if (!headers['x-api-key']) {
		return {
			status: 401,
			type: 'authentication_error',
			message: 'x-api-key header is required',
		};
	}
	if (!headers['anthropic-version']) {
		return invalid('anthropic-version: header is required');
	}
	const contentType = String(headers['content-type'] ?? '');
	if (!/^application\/json\b/i.test(contentType)) {
		return invalid('content-type: must be application/json');
	}
	return null;
}

/**
 * @param {unknown} system
 * @return {boolean} Whether it is a non-empty string or a list of text blocks.
 */
function isValidSystem(system) {
	if (typeof system === 'string') {
		return system.trim() !== '';
	}
	return (
		Array.isArray(system) &&
		system.length > 0 &&
		system.every(
			(block) =>
				isObject(block) &&
				block.type === 'text' &&
				typeof block.text === 'string'
		)
	);
}

/**
 * @param {unknown} message
 * @return {boolean} Whether it is a well-formed message.
 */
function isValidMessage(message) {
	if (!isObject(message)) {
		return false;
	}
	if (message.role !== 'user' && message.role !== 'assistant') {
		return false;
	}
	if (typeof message.content === 'string') {
		return message.content !== '';
	}
	return Array.isArray(message.content) && message.content.length > 0;
}

/**
 * @param {import('node:http').IncomingHttpHeaders} headers
 * @return {boolean} Whether the server-side fallback beta is switched on.
 */
function hasFallbackBeta(headers) {
	return String(headers['anthropic-beta'] ?? '')
		.split(',')
		.map((beta) => beta.trim())
		.includes(FALLBACK_BETA);
}

/**
 * Checks the body the way the real API would for this call.
 *
 * The plugin asks for server-side fallbacks with every model that has a fallback model (all but Haiku), so the
 * stand-in insists on them there: a request without them would lose the retry on a declined answer.
 *
 * @param {unknown}                                 body    Parsed JSON body.
 * @param {import('node:http').IncomingHttpHeaders} headers Request headers.
 * @return {ApiError|null} The first problem, or null.
 */
export function checkBody(body, headers) {
	if (!isObject(body)) {
		return invalid('The request body must be a JSON object');
	}
	if (typeof body.model !== 'string' || body.model === '') {
		return invalid('model: Field required');
	}
	if (!Number.isInteger(body.max_tokens) || body.max_tokens < 1) {
		return invalid('max_tokens: must be a positive integer');
	}
	if (!isValidSystem(body.system)) {
		return invalid(
			'system: must be a non-empty string or a list of text blocks'
		);
	}
	if (!Array.isArray(body.messages) || body.messages.length === 0) {
		return invalid('messages: at least one message is required');
	}
	if (!body.messages.every(isValidMessage)) {
		return invalid(
			'messages: each message needs a role (user or assistant) and content'
		);
	}
	if (body.messages[0].role !== 'user') {
		return invalid('messages: the first message must use the "user" role');
	}
	if ('temperature' in body) {
		return invalid('temperature: is not supported for this model');
	}
	if (
		isObject(body.tool_choice) &&
		(body.tool_choice.type === 'any' || body.tool_choice.type === 'tool')
	) {
		return invalid(
			'tool_choice: forcing a tool is not supported while thinking is on'
		);
	}
	if (isObject(body.thinking) && body.thinking.type === 'disabled') {
		return invalid(
			'thinking.type: "disabled" is not supported for this model'
		);
	}
	const format = isObject(body.output_config)
		? body.output_config.format
		: undefined;
	if (!isObject(format) || format.type !== 'json_schema') {
		return invalid('output_config.format.type: must be "json_schema"');
	}
	if (!isObject(format.schema)) {
		return invalid('output_config.format.schema: Field required');
	}
	if (!('fallbacks' in body)) {
		return NO_FALLBACK_MODEL.test(body.model)
			? null
			: invalid(
					'Stand-in server: fallbacks is required for this model (send "default")'
				);
	}
	const { fallbacks } = body;
	const fallbacksOk =
		fallbacks === 'default' ||
		(Array.isArray(fallbacks) && fallbacks.length > 0);
	if (!fallbacksOk) {
		return invalid(
			'fallbacks: must be "default" or a list of fallback models'
		);
	}
	if (!hasFallbackBeta(headers)) {
		return invalid(
			`fallbacks: requires the anthropic-beta header "${FALLBACK_BETA}"`
		);
	}
	return null;
}

/**
 * @param {unknown} content A message's content.
 * @return {string} Its text.
 */
function textOf(content) {
	if (typeof content === 'string') {
		return content;
	}
	return content
		.filter((block) => isObject(block) && block.type === 'text')
		.map((block) => String(block.text))
		.join('\n');
}

/**
 * Finds the visitor's request: the JSON between `<request>` and `</request>` in the latest user message that has one.
 *
 * @param {Array<{role: string, content: unknown}>} messages
 * @return {Record<string, unknown>|null} The request, or null when there is none or it is not a JSON object.
 */
export function extractRequest(messages) {
	const userTexts = messages
		.filter((message) => message.role === 'user')
		.map((message) => textOf(message.content));
	for (const text of userTexts.reverse()) {
		const blocks = [...text.matchAll(REQUEST_BLOCK)];
		if (blocks.length === 0) {
			continue;
		}
		try {
			const request = JSON.parse(blocks.at(-1)[1]);
			return isObject(request) ? request : null;
		} catch {
			return null;
		}
	}
	return null;
}

/**
 * Picks the recorded answer for a visitor's request.
 *
 * Follow-up answers always get a priced answer, because the visitor has already been asked for more.
 *
 * @param {Record<string, unknown>} request
 * @return {'not-a-job'|'needs-detail'|'bathroom-walk-in'|'kitchen-galley'} Fixture name.
 */
export function pickFixture(request) {
	const description = String(request.description ?? '').trim();
	const answers = isObject(request.answers) ? request.answers : {};
	const answered = Object.keys(answers).length > 0;

	if (!answered) {
		if (NOT_A_JOB.test(description)) {
			return 'not-a-job';
		}
		if (description.length < NEEDS_DETAIL_BELOW) {
			return 'needs-detail';
		}
	}
	const bathroom =
		request.project_type === 'bathroom' || BATHROOM.test(description);
	return bathroom ? 'bathroom-walk-in' : 'kitchen-galley';
}
