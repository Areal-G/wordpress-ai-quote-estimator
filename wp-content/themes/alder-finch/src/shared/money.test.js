/**
 * External dependencies
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import { formatShort, formatShortRange } from './money';

describe('money formatting', () => {
	it.each([
		[18000, '$18k'],
		[110000, '$110k'],
		[1500, '$1.5k'],
		[1000, '$1k'],
		[999, '$999'],
		[0, '$0'],
	])('shortens %d to %s', (dollars, expected) => {
		expect(formatShort(dollars)).toBe(expected);
	});

	it('joins a range with an en dash', () => {
		expect(formatShortRange(18000, 30000)).toBe('$18k–$30k');
	});
});
