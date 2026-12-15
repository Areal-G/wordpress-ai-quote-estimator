import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { describe, it } from 'node:test';

import {
	checkLead,
	secretMatches,
	signatureFor,
	signatureProblem,
	TIMESTAMP_TOLERANCE,
} from '../lib/webhook.mjs';

const secret = 'alder-finch-local-webhook-secret';
const lead = {
	name: 'Jordan Reyes',
	email: 'jordan@example.com',
	company: '',
	phone: '',
	budget: '30300',
	message: 'Kitchen: Galley kitchen, about 12 x 10 ft.',
	source: 'alder-finch-estimate',
	estimate_id: 'AF-2026-0418',
};

describe('signatures', () => {
	const body = JSON.stringify(lead);
	const now = 1_800_000_000;
	const timestamp = String(now);

	it('signs "<timestamp>.<body>" with HMAC-SHA256 of the shared secret', () => {
		const expected = createHmac('sha256', secret)
			.update(`${timestamp}.${body}`)
			.digest('hex');
		assert.equal(
			signatureFor(body, secret, timestamp),
			`sha256=${expected}`
		);
	});

	it('accepts the right signature, in either letter case', () => {
		const signature = signatureFor(body, secret, timestamp);
		assert.equal(
			signatureProblem(signature, timestamp, body, secret, now),
			''
		);
		assert.equal(
			signatureProblem(
				signature.toUpperCase().replace('SHA256', 'sha256'),
				timestamp,
				body,
				secret,
				now
			),
			''
		);
	});

	it('rejects a missing signature, another key, a changed body or timestamp', () => {
		const good = signatureFor(body, secret, timestamp);
		const check = (signature, stamp = timestamp, text = body) =>
			signatureProblem(signature, stamp, text, secret, now);

		assert.match(check(undefined), /X-Signature/);
		assert.match(
			check(signatureFor(body, 'other', timestamp)),
			/X-Signature/
		);
		assert.match(check(good, timestamp, `${body} `), /X-Signature/);
		assert.match(check(good.slice(7)), /X-Signature/);
		assert.match(check(good, String(now + 1)), /X-Signature/);
	});

	it('rejects a missing or stale timestamp', () => {
		const signature = signatureFor(body, secret, timestamp);
		assert.match(
			signatureProblem(signature, undefined, body, secret, now),
			/missing/
		);
		assert.match(
			signatureProblem(signature, 'soon', body, secret, now),
			/missing/
		);
		assert.match(
			signatureProblem(
				signature,
				timestamp,
				body,
				secret,
				now + TIMESTAMP_TOLERANCE + 1
			),
			/five minutes/
		);
		assert.equal(
			signatureProblem(
				signature,
				timestamp,
				body,
				secret,
				now - TIMESTAMP_TOLERANCE
			),
			''
		);
	});

	it('checks the shared secret exactly', () => {
		assert.equal(secretMatches(secret, secret), true);
		assert.equal(secretMatches(`${secret}x`, secret), false);
		assert.equal(secretMatches(undefined, secret), false);
		assert.equal(secretMatches([secret], secret), false);
	});
});

describe('checkLead (the qualifier intake rules)', () => {
	it('accepts the plugin payload', () => {
		assert.deepEqual(checkLead(lead), { route: 'valid', errors: [] });
	});

	it('lists every problem', () => {
		assert.deepEqual(
			checkLead({
				name: ' ',
				email: 'not-an-email',
				message: 'short',
				phone: '12-34',
			}),
			{
				route: 'invalid',
				errors: [
					'name is required',
					'email is not valid',
					'message must be at least 10 characters',
					'phone number is too short',
				],
			}
		);
	});

	it('cleans email case and spaces before checking', () => {
		assert.equal(
			checkLead({ ...lead, email: '  Jordan@Example.COM ' }).route,
			'valid'
		);
	});

	it('accepts a phone number with formatting', () => {
		assert.equal(
			checkLead({ ...lead, phone: '(253) 555-0142' }).route,
			'valid'
		);
	});

	it('treats a filled honeypot as a bot', () => {
		assert.deepEqual(
			checkLead({ ...lead, website_url_confirm: 'http://spam.example' }),
			{ route: 'bot', errors: [] }
		);
	});

	it('rejects a body that is not an object', () => {
		assert.equal(checkLead([lead]).route, 'invalid');
		assert.equal(checkLead(null).route, 'invalid');
	});
});
