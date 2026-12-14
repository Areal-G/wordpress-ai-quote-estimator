import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { describe, it } from 'node:test';

import {
	checkLead,
	secretMatches,
	signatureFor,
	signatureMatches,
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
	it('signs the raw body with HMAC-SHA256 of the shared secret', () => {
		const body = JSON.stringify(lead);
		const expected = createHmac('sha256', secret)
			.update(body)
			.digest('hex');
		assert.equal(signatureFor(body, secret), `sha256=${expected}`);
	});

	it('accepts the right signature, in either letter case', () => {
		const body = JSON.stringify(lead);
		const signature = signatureFor(body, secret);
		assert.equal(signatureMatches(signature, body, secret), true);
		assert.equal(
			signatureMatches(
				signature.toUpperCase().replace('SHA256', 'sha256'),
				body,
				secret
			),
			true
		);
	});

	it('rejects a missing signature, another key or a changed body', () => {
		const body = JSON.stringify(lead);
		assert.equal(signatureMatches(undefined, body, secret), false);
		assert.equal(
			signatureMatches(signatureFor(body, 'other'), body, secret),
			false
		);
		assert.equal(
			signatureMatches(signatureFor(body, secret), `${body} `, secret),
			false
		);
		assert.equal(
			signatureMatches(signatureFor(body, secret).slice(7), body, secret),
			false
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
