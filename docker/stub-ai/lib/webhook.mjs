/**
 * The n8n side of the stand-in: the lead qualifier's intake checks (shared secret or signature, field rules).
 *
 * The plugin proves a lead is its own in one of two ways, and this server accepts either:
 * - signed: `X-Webhook-Timestamp` and `X-Signature: sha256=<HMAC-SHA256 of "<timestamp>.<body>">`, with the
 *   timestamp no more than five minutes from now, so a captured request cannot be replayed later;
 * - header: `X-Webhook-Secret`, the secret itself, as n8n's Header Auth credential checks it.
 *
 * The field rules follow `src/validate-lead.js` in the n8n AI lead qualifier, so a lead this server accepts is one
 * the real intake accepts too.
 */
import { createHmac, timingSafeEqual } from 'node:crypto';
import { isObject } from './http.mjs';

const EMAIL = /^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i;

/**
 * Collapses whitespace and trims, like the qualifier's `clean()`.
 *
 * @param {unknown} value
 * @param {number}  [max]
 * @return {string} The cleaned text.
 */
const clean = (value, max = 500) =>
	String(value ?? '')
		.replace(/\s+/g, ' ')
		.trim()
		.slice(0, max);

/**
 * Compares two strings in constant time.
 *
 * @param {string} given
 * @param {string} expected
 * @return {boolean} Whether they are equal.
 */
function sameText(given, expected) {
	const a = Buffer.from(given);
	const b = Buffer.from(expected);
	return a.length === b.length && timingSafeEqual(a, b);
}

/** How far a signed timestamp may be from now, in seconds. */
export const TIMESTAMP_TOLERANCE = 300;

/**
 * @param {string}        body      Raw request body.
 * @param {string}        secret    Shared secret.
 * @param {string|number} timestamp The `X-Webhook-Timestamp` value.
 * @return {string} The `X-Signature` value the plugin should send.
 */
export function signatureFor(body, secret, timestamp) {
	return `sha256=${createHmac('sha256', secret)
		.update(`${timestamp}.${body}`, 'utf8')
		.digest('hex')}`;
}

/**
 * @param {unknown} header The `X-Webhook-Secret` header.
 * @param {string}  secret The expected secret.
 * @return {boolean} Whether the secret matches.
 */
export function secretMatches(header, secret) {
	return typeof header === 'string' && sameText(header, secret);
}

/**
 * @param {unknown} signature The `X-Signature` header.
 * @param {unknown} timestamp The `X-Webhook-Timestamp` header.
 * @param {string}  body      Raw request body.
 * @param {string}  secret    Shared secret.
 * @param {number}  [now]     Current Unix time in seconds.
 * @return {string} Empty when the signature is good, otherwise what is wrong.
 */
export function signatureProblem(
	signature,
	timestamp,
	body,
	secret,
	now = Math.floor(Date.now() / 1000)
) {
	if (typeof timestamp !== 'string' || !/^\d{1,12}$/.test(timestamp)) {
		return 'X-Webhook-Timestamp is missing';
	}
	if (Math.abs(now - Number(timestamp)) > TIMESTAMP_TOLERANCE) {
		return 'X-Webhook-Timestamp is more than five minutes from now';
	}
	if (
		typeof signature !== 'string' ||
		!sameText(
			signature.trim().toLowerCase(),
			signatureFor(body, secret, timestamp)
		)
	) {
		return 'X-Signature is not the HMAC-SHA256 of the timestamp and body';
	}
	return '';
}

/**
 * @typedef {Object} LeadCheck
 * @property {'valid'|'invalid'|'bot'} route  Where the qualifier would send the lead.
 * @property {string[]}                errors Problems, when invalid.
 */

/**
 * Applies the qualifier's field rules.
 *
 * @param {unknown} body Parsed JSON body.
 * @return {LeadCheck} The outcome.
 */
export function checkLead(body) {
	const lead = isObject(body) ? body : {};
	const errors = [];

	const name = clean(lead.name, 120);
	const email = clean(lead.email, 254).toLowerCase();
	const message = String(lead.message ?? '')
		.trim()
		.slice(0, 5000);
	const phone = clean(lead.phone, 40).replace(/[^\d+]/g, '');

	if (!name) {
		errors.push('name is required');
	}
	if (!EMAIL.test(email)) {
		errors.push('email is not valid');
	}
	if (message.length < 10) {
		errors.push('message must be at least 10 characters');
	}
	if (phone && phone.replace('+', '').length < 7) {
		errors.push('phone number is too short');
	}

	if (clean(lead.website_url_confirm) !== '') {
		return { route: 'bot', errors: [] };
	}
	return { route: errors.length ? 'invalid' : 'valid', errors };
}
