import { describe, expect, it } from 'vitest';

import {
	createMoney,
	formatCount,
	formatPercent,
	formatQuantity,
	formatReplyBy,
	pageLocale,
} from '../lib/format';
import { KITCHEN_ESTIMATE } from './fixtures/answers';

describe('createMoney', () => {
	const money = createMoney({ locale: 'en-US', currency: 'USD' });

	it('formats whole dollars with grouping and no cents', () => {
		expect(money.format(30300)).toBe('$30,300');
		expect(money.format(4572)).toBe('$4,572');
	});

	it('shows the kitchen range from the contract', () => {
		expect(money.range(KITCHEN_ESTIMATE.low, KITCHEN_ESTIMATE.high)).toBe(
			'$30,300 – $42,700'
		);
	});

	it('shows an equal range as one exact price, not an approximate one', () => {
		expect(money.range(650, 650)).toBe('$650');
		expect(money.compactRange(650, 650)).toBe('$650');
	});

	// The same rule as the plugin's Money::short(), so the cards and the
	// estimate never show one amount two ways.
	it.each([
		[18000, '$18k'],
		[110000, '$110k'],
		[1500, '$1.5k'],
		[1549, '$1.5k'],
		[1550, '$1.6k'],
		[9960, '$10k'],
		[30300, '$30k'],
		[42700, '$43k'],
		[999, '$999'],
		[650, '$650'],
	])('shortens %d to %s', (amount, expected) => {
		expect(money.compact(amount)).toBe(expected);
	});

	it('shortens ranges with the sign on both ends', () => {
		expect(money.compactRange(1800, 2600)).toBe('$1.8k–$2.6k');
		expect(money.compactRange(30300, 42700)).toBe('$30k–$43k');
		expect(money.compactRange(650, 1100)).toBe('$650–$1.1k');
	});

	it('follows the locale and currency it is given', () => {
		const euros = createMoney({ locale: 'de-DE', currency: 'EUR' });
		expect(euros.format(30300)).toBe('30.300\u00a0€');
		expect(euros.compact(1800)).toBe('1,8k\u00a0€');
	});
});

describe('formatQuantity', () => {
	it.each([
		[22, 'lin_ft', '22 lin ft'],
		[38, 'sq_ft', '38 sq ft'],
		[1200, 'sq_ft', '1,200 sq ft'],
		[6, 'each', '6'],
	])('shows %d %s as "%s"', (quantity, unit, expected) => {
		expect(formatQuantity(quantity, unit, 'en-US')).toBe(expected);
	});
});

describe('formatPercent and formatCount', () => {
	it('formats the management share and character limits', () => {
		expect(formatPercent(12, 'en-US')).toBe('12%');
		expect(formatCount(2000, 'en-US')).toBe('2,000');
	});
});

describe('pageLocale', () => {
	it('reads the page language', () => {
		document.documentElement.lang = 'en-GB';
		expect(pageLocale()).toBe('en-GB');
	});

	it('falls back to US English when the language is missing or malformed', () => {
		document.documentElement.lang = '';
		expect(pageLocale()).toBe('en-US');
		document.documentElement.lang = 'not a locale!';
		expect(pageLocale()).toBe('en-US');
	});
});

describe('inlineRange', () => {
	it('writes a range inside a sentence without spaces', () => {
		const money = createMoney({ locale: 'en-US', currency: 'USD' });
		expect(money.inlineRange(350, 600)).toBe('$350–$600');
		expect(money.inlineRange(600, 600)).toBe('$600');
	});
});

describe('formatReplyBy', () => {
	// 9 a.m. on Monday 14 December 2026 in Tacoma (UTC-8).
	const mondayMorning = Date.parse('2026-12-14T09:00:00-08:00');

	it('says "noon tomorrow" for noon on the next day in the site zone', () => {
		expect(
			formatReplyBy('2026-12-15T12:00:00-08:00', mondayMorning, 'en-US')
		).toBe('noon tomorrow');
	});

	it('names the day when it is further away', () => {
		expect(
			formatReplyBy('2026-12-16T12:00:00-08:00', mondayMorning, 'en-US')
		).toBe('noon on Wednesday');
	});

	it('uses the site day, not the UTC day, late in the evening', () => {
		const mondayNight = Date.parse('2026-12-14T22:30:00-08:00');
		expect(
			formatReplyBy('2026-12-15T12:00:00-08:00', mondayNight, 'en-US')
		).toBe('noon tomorrow');
	});

	it('gives the time when it is not noon', () => {
		expect(
			formatReplyBy('2026-12-16T15:00:00-08:00', mondayMorning, 'en-US')
		).toBe('3:00 PM on Wednesday');
	});
});
