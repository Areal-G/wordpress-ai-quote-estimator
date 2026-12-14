/**
 * The REST answers from the estimate API contract, word for word, so the tests
 * render exactly what the plugin sends.
 */

import kitchenEstimate from './kitchen-estimate.json';

export const KITCHEN_ESTIMATE = kitchenEstimate;

export const NEEDS_DETAIL = {
	status: 'needs_detail',
	questions: [
		{
			question: "What's changing, and roughly how big is the room?",
			options: [],
			why: 'Two sentences is plenty.',
		},
	],
};

export const PRICE_BY_HAND = {
	unavailable: {
		status: 'price_by_hand',
		reference: 'AF-2026-0419',
		reason: 'unavailable',
		reply_by: '2026-12-15T12:00:00-08:00',
		email_sent: true,
	},
	site_limit: {
		status: 'price_by_hand',
		reference: 'AF-2026-0420',
		reason: 'site_limit',
		reply_by: '2026-12-15T12:00:00-08:00',
		email_sent: true,
	},
	outside_area: {
		status: 'price_by_hand',
		reference: 'AF-2026-0421',
		reason: 'outside_area',
		reply_by: '2026-12-16T12:00:00-08:00',
		email_sent: true,
	},
};

export const NOT_A_JOB = {
	status: 'not_a_job',
	message:
		"This form is for renovation estimates. If you have a project in mind, tell us about it and we'll price it.",
};

export const INVALID_REQUEST = {
	code: 'af_invalid_request',
	message: 'Some details need another look.',
	data: {
		status: 400,
		params: {
			description:
				"Add a little more: what's changing and roughly how big the room is.",
			email: 'Enter an email address like name@example.com.',
		},
	},
};

export const BAD_NONCE = {
	code: 'af_bad_nonce',
	message: 'This page has been open for a while. Reload it and try again.',
	data: { status: 403 },
};

export const RATE_LIMITED = {
	code: 'af_rate_limited',
	message: "That's 5 estimates in an hour.",
	data: { status: 429, retry_after: 1260, limit: 5 },
};

export const NOT_FOUND = {
	code: 'af_not_found',
	message: "We couldn't find that estimate.",
	data: { status: 404 },
};

export const EMAIL_SENT = { sent: true, email: 'jordan@example.com' };

export const BLOCK_CONFIG = {
	rest_url: 'https://site/wp-json/af-estimates/v1/estimates',
	nonce: 'nonce-for-tests',
	booking_url: 'https://site/about/#visit',
	privacy_url: 'https://site/privacy-policy/',
	phone: '(253) 555-0142',
	project_types: {
		kitchen: 'Kitchen',
		bathroom: 'Bathroom',
		basement: 'Basement',
		several: 'Several rooms',
		other: 'Something else',
	},
	visitor_limit: 5,
	retention_months: 12,
	max_description: 2000,
	min_description: 30,
};
