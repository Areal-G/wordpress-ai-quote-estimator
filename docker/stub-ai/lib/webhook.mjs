/**
 * The n8n side of the stand-in: the lead qualifier's intake checks (shared secret, signature, field rules).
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

/**
 * @param {string} body   Raw request body.
 * @param {string} secret Shared secret.
 * @return {string} The `X-Signature` value the plugin should send.
 */
export function signatureFor(body, secret) {
	return `sha256=${createHmac('sha256', secret)
		.update(body, 'utf8')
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
 * @param {unknown} header The `X-Signature` header.
 * @param {string}  body   Raw request body.
 * @param {string}  secret Shared secret.
 * @return {boolean} Whether the signature is the HMAC-SHA256 of the body.
 */
export function signatureMatches(header, body, secret) {
	return (
		typeof header === 'string' &&
		sameText(header.trim().toLowerCase(), signatureFor(body, secret))
	);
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
