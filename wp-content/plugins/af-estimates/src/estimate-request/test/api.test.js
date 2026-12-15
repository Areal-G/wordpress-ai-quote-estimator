import { describe, expect, it, vi } from 'vitest';

import { createEstimateApi } from '../lib/api';
import { reply, stubFetch } from './helpers';

const api = () =>
	createEstimateApi({
		restUrl: 'https://site/wp-json/af-estimates/v1/estimates',
		nonce: 'nonce-for-tests',
	});

describe('the estimate API calls', () => {
	it('names the reference safely in the answers and email routes', async () => {
		const fetch = stubFetch(reply(200, {}), reply(200, {}));
		await api().answerQuestions('AF 1/2', 'token', { a: 'b' });
		await api().emailEstimate('AF-2026-0418', 'token');

		expect(fetch.mock.calls[0][0]).toBe(
			'https://site/wp-json/af-estimates/v1/estimates/AF%201%2F2/answers'
		);
		expect(fetch.mock.calls[1][0]).toBe(
			'https://site/wp-json/af-estimates/v1/estimates/AF-2026-0418/email'
		);
		expect(fetch.mock.calls[0][1]).toMatchObject({
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': 'nonce-for-tests' },
		});
	});

	it('sends no nonce header for visitors who are not signed in', async () => {
		const fetch = stubFetch(reply(200, {}));
		await createEstimateApi({
			restUrl: 'https://site/wp-json/af-estimates/v1/estimates',
		}).requestEstimate({});

		expect(fetch.mock.calls[0][1].headers).not.toHaveProperty(
			'X-WP-Nonce'
		);
		expect(fetch.mock.calls[0][1].headers).toMatchObject({
			'Content-Type': 'application/json',
		});
	});

	it('returns the status alone when the body is not JSON', async () => {
		stubFetch(
			Promise.resolve({
				status: 502,
				json: () => Promise.reject(new SyntaxError('Unexpected <')),
			})
		);
		await expect(api().requestEstimate({})).resolves.toEqual({
			status: 502,
			data: null,
		});
	});

	it('throws only when no answer came back', async () => {
		stubFetch(() => Promise.reject(new TypeError('Failed to fetch')));
		await expect(api().requestEstimate({})).rejects.toThrow(
			'Failed to fetch'
		);
	});

	it('gives up after 90 seconds', async () => {
		const timeout = vi.spyOn(AbortSignal, 'timeout');
		stubFetch(reply(200, {}));
		await api().requestEstimate({});
		expect(timeout).toHaveBeenCalledWith(90000);
	});
});
