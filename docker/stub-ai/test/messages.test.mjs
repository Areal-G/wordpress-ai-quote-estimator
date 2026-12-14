import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import {
	checkBody,
	checkHeaders,
	extractRequest,
	FALLBACK_BETA,
	pickFixture,
} from '../lib/messages.mjs';

const goodHeaders = {
	'x-api-key': 'local-stand-in-key',
	'anthropic-version': '2023-06-01',
	'anthropic-beta': FALLBACK_BETA,
	'content-type': 'application/json',
};

const goodBody = () => ({
	model: 'claude-opus-5-5',
	max_tokens: 16000,
	system: 'You price renovation jobs from a price book.',
	messages: [{ role: 'user', content: '<request>{}</request>' }],
	output_config: {
		effort: 'medium',
		format: { type: 'json_schema', schema: { type: 'object' } },
	},
	fallbacks: 'default',
});

describe('checkHeaders', () => {
	it('accepts the headers the plugin sends', () => {
		assert.equal(checkHeaders(goodHeaders), null);
	});

	it('accepts a JSON content type with a charset', () => {
		const headers = {
			...goodHeaders,
			'content-type': 'application/json; charset=utf-8',
		};
		assert.equal(checkHeaders(headers), null);
	});

	it('answers 401 without an API key', () => {
		const { 'x-api-key': _key, ...headers } = goodHeaders;
		assert.deepEqual(checkHeaders(headers), {
			status: 401,
			type: 'authentication_error',
			message: 'x-api-key header is required',
		});
	});

	for (const [name, value] of [
		['anthropic-version', undefined],
		['content-type', 'text/plain'],
		['content-type', undefined],
	]) {
		it(`answers 400 when ${name} is ${value ?? 'missing'}`, () => {
			const headers = { ...goodHeaders, [name]: value };
			const problem = checkHeaders(headers);
			assert.equal(problem.status, 400);
			assert.equal(problem.type, 'invalid_request_error');
			assert.match(problem.message, new RegExp(name.split('-')[1]));
		});
	}
});

describe('checkBody', () => {
	it('accepts the request the plugin sends', () => {
		assert.equal(checkBody(goodBody(), goodHeaders), null);
	});

	it('accepts a system prompt as text blocks and a list of fallbacks', () => {
		const body = {
			...goodBody(),
			system: [{ type: 'text', text: 'Price book follows.' }],
			fallbacks: [{ model: 'claude-fable-5-2' }],
		};
		assert.equal(checkBody(body, goodHeaders), null);
	});

	it('accepts content blocks and automatic tool choice', () => {
		const body = {
			...goodBody(),
			messages: [
				{
					role: 'user',
					content: [{ type: 'text', text: '<request>{}</request>' }],
				},
			],
			tool_choice: { type: 'auto' },
			thinking: { type: 'adaptive' },
		};
		assert.equal(checkBody(body, goodHeaders), null);
	});

	const broken = {
		'a body that is not an object': () => [],
		'no model': (body) => delete body.model,
		'max_tokens of zero': (body) => (body.max_tokens = 0),
		'max_tokens as text': (body) => (body.max_tokens = '16000'),
		'no system prompt': (body) => delete body.system,
		'an empty system prompt': (body) => (body.system = '  '),
		'system blocks that are not text': (body) =>
			(body.system = [{ type: 'image' }]),
		'no messages': (body) => (body.messages = []),
		'a message with no role': (body) =>
			(body.messages = [{ content: 'hi' }]),
		'a message with empty content': (body) =>
			(body.messages = [{ role: 'user', content: '' }]),
		'an assistant message first': (body) =>
			(body.messages = [{ role: 'assistant', content: 'hi' }]),
		temperature: (body) => (body.temperature = 0),
		'tool_choice any': (body) => (body.tool_choice = { type: 'any' }),
		'tool_choice tool': (body) =>
			(body.tool_choice = { type: 'tool', name: 'estimate' }),
		'thinking disabled': (body) => (body.thinking = { type: 'disabled' }),
		'no output_config': (body) => delete body.output_config,
		'a json_object format': (body) =>
			(body.output_config.format = { type: 'json_object' }),
		'a json_schema format with no schema': (body) =>
			delete body.output_config.format.schema,
		'no fallbacks with a model that has a fallback': (body) =>
			delete body.fallbacks,
		'an empty fallbacks list': (body) => (body.fallbacks = []),
	};

	it('accepts the fallback beta among others', () => {
		const headers = {
			...goodHeaders,
			'anthropic-beta': `other-beta-2026-01-01, ${FALLBACK_BETA}`,
		};
		assert.equal(checkBody(goodBody(), headers), null);
	});

	for (const beta of [undefined, 'some-other-beta']) {
		it(`answers 400 for fallbacks with the anthropic-beta header ${
			beta ?? 'missing'
		}`, () => {
			const headers = { ...goodHeaders, 'anthropic-beta': beta };
			const problem = checkBody(goodBody(), headers);
			assert.equal(problem?.status, 400);
			assert.match(problem.message, /anthropic-beta/);
		});
	}

	it('accepts Haiku with no fallbacks and no beta, as it has no fallback model', () => {
		const { fallbacks: _fallbacks, ...body } = {
			...goodBody(),
			model: 'claude-haiku-5-5',
		};
		const { 'anthropic-beta': _beta, ...headers } = goodHeaders;
		assert.equal(checkBody(body, headers), null);
	});

	for (const [what, breakIt] of Object.entries(broken)) {
		it(`answers 400 for ${what}`, () => {
			let body = goodBody();
			const replaced = breakIt(body);
			if (Array.isArray(replaced)) {
				body = replaced;
			}
			const problem = checkBody(body, goodHeaders);
			assert.equal(problem?.status, 400);
			assert.equal(problem.type, 'invalid_request_error');
		});
	}
});

describe('extractRequest', () => {
	it('reads the JSON between the request tags', () => {
		const messages = [
			{
				role: 'user',
				content:
					'Price this.\n<request>{"project_type":"kitchen"}</request>',
			},
		];
		assert.deepEqual(extractRequest(messages), {
			project_type: 'kitchen',
		});
	});

	it('reads text blocks and prefers the latest user message', () => {
		const messages = [
			{ role: 'user', content: '<request>{"n":1}</request>' },
			{ role: 'assistant', content: 'ok' },
			{
				role: 'user',
				content: [
					{ type: 'text', text: 'Answers:' },
					{ type: 'text', text: '<request>{"n":2}</request>' },
				],
			},
		];
		assert.deepEqual(extractRequest(messages), { n: 2 });
	});

	it('returns null with no request, bad JSON or a non-object', () => {
		const one = (content) => [{ role: 'user', content }];
		assert.equal(extractRequest(one('no tags here')), null);
		assert.equal(extractRequest(one('<request>{oops</request>')), null);
		assert.equal(extractRequest(one('<request>[1,2]</request>')), null);
	});
});

describe('pickFixture', () => {
	const long =
		'Galley kitchen, about 12 x 10 ft. New cabinets and quartz counters, move the fridge.';

	it('answers offers, SEO and backlinks as not a job', () => {
		for (const description of [
			'We offer SEO and backlinks for contractors, page one guaranteed!',
			'Special offer on guest posts',
			'Cheap backlink packages',
		]) {
			assert.equal(
				pickFixture({ project_type: 'other', description }),
				'not-a-job'
			);
		}
	});

	it('asks for more detail under 60 characters', () => {
		assert.equal(
			pickFixture({
				project_type: 'kitchen',
				description: 'New kitchen please, soon.',
			}),
			'needs-detail'
		);
		assert.equal(
			pickFixture({
				project_type: 'kitchen',
				description: 'x'.repeat(59),
			}),
			'needs-detail'
		);
		assert.equal(
			pickFixture({
				project_type: 'kitchen',
				description: 'x'.repeat(60),
			}),
			'kitchen-galley'
		);
	});

	it('counts the description after trimming', () => {
		const padded = `   ${'x'.repeat(40)}                         `;
		assert.equal(
			pickFixture({ project_type: 'kitchen', description: padded }),
			'needs-detail'
		);
	});

	it('prices bathrooms with the walk-in shower answer', () => {
		assert.equal(
			pickFixture({
				project_type: 'bathroom',
				description:
					'Swap the old tub for a walk-in shower, new tile floor and vanity.',
			}),
			'bathroom-walk-in'
		);
		assert.equal(
			pickFixture({
				project_type: 'other',
				description:
					'Upstairs bathroom needs a full redo, about 5 by 9 feet, tub out.',
			}),
			'bathroom-walk-in'
		);
	});

	it('prices everything else with the galley kitchen answer', () => {
		for (const projectType of ['kitchen', 'basement', 'several']) {
			assert.equal(
				pickFixture({ project_type: projectType, description: long }),
				'kitchen-galley'
			);
		}
	});

	it('still prices the job when the request carries answers', () => {
		const answers = { 'Is the fridge moving?': 'Inside wall' };
		assert.equal(
			pickFixture({
				project_type: 'kitchen',
				description: 'Short one.',
				answers,
			}),
			'kitchen-galley'
		);
		assert.equal(
			pickFixture({
				project_type: 'bathroom',
				description: 'We offer nothing',
				answers,
			}),
			'bathroom-walk-in'
		);
	});

	it('treats empty answers as no answers', () => {
		assert.equal(
			pickFixture({
				project_type: 'kitchen',
				description: 'Short one.',
				answers: {},
			}),
			'needs-detail'
		);
	});
});
