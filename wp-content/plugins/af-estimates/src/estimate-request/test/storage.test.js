import { describe, expect, it, vi } from 'vitest';

import {
	readDraft,
	readLastEstimate,
	saveDraft,
	saveLastEstimate,
} from '../lib/storage';
import { KITCHEN_ESTIMATE, NOT_A_JOB } from './fixtures/answers';

describe('draft storage', () => {
	it('starts empty and merges what is saved', () => {
		expect(readDraft()).toEqual({});
		saveDraft({ project_type: 'kitchen' });
		saveDraft({ description: 'New cabinets' });
		expect(readDraft()).toEqual({
			project_type: 'kitchen',
			description: 'New cabinets',
		});
	});

	it('ignores a damaged entry', () => {
		window.sessionStorage.setItem('af-estimates:draft', '{not json');
		expect(readDraft()).toEqual({});
	});

	it('keeps working when storage is blocked', () => {
		vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
			throw new DOMException('Quota exceeded', 'QuotaExceededError');
		});
		vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
			throw new DOMException('Denied', 'SecurityError');
		});
		expect(() => saveDraft({ zip: '98406' })).not.toThrow();
		expect(readDraft()).toEqual({});
		expect(readLastEstimate()).toBeNull();
	});
});

describe('last estimate storage', () => {
	it('returns only a saved estimate answer', () => {
		expect(readLastEstimate()).toBeNull();
		saveLastEstimate(NOT_A_JOB);
		expect(readLastEstimate()).toBeNull();
		saveLastEstimate(KITCHEN_ESTIMATE);
		expect(readLastEstimate()).toEqual(KITCHEN_ESTIMATE);
	});
});
