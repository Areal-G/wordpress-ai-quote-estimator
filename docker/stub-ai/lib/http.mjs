/**
 * Small HTTP helpers shared by the stand-in routes.
 */
import { randomBytes } from 'node:crypto';

/**
 * Reads the whole request body as a UTF-8 string.
 *
 * @param {import('node:http').IncomingMessage} request
 * @return {Promise<string>} The raw body.
 */
export async function readBody(request) {
	const chunks = [];
	for await (const chunk of request) {
		chunks.push(chunk);
	}
	return Buffer.concat(chunks).toString('utf8');
}

/**
 * Parses a JSON body, returning undefined when it is not valid JSON.
 *
 * @param {string} raw
 * @return {unknown} The parsed value, or undefined.
 */
export function parseJson(raw) {
	try {
		return JSON.parse(raw);
	} catch {
		return undefined;
	}
}

/**
 * Writes a JSON answer.
 *
 * @param {import('node:http').ServerResponse} response
 * @param {number}                             status
 * @param {unknown}                            body
 * @param {Record<string, string>}             [headers]
 */
export function sendJson(response, status, body, headers = {}) {
	response.writeHead(status, {
		'content-type': 'application/json',
		...headers,
	});
	response.end(JSON.stringify(body));
}

/**
 * A request id in the shape the Messages API uses.
 *
 * @return {string} For example `req_011CSHoEeqs5C35K2UUqR7Fy`.
 */
export function newRequestId() {
	return `req_${randomBytes(12).toString('base64url')}`;
}

/**
 * True when the value is a plain object (not null, not an array).
 *
 * @param {unknown} value
 * @return {value is Record<string, unknown>} Whether it is a plain object.
 */
export function isObject(value) {
	return typeof value === 'object' && value !== null && !Array.isArray(value);
}
