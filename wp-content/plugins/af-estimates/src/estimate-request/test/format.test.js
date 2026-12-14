import { describe, expect, it } from 'vitest';

import {
	createMoney,
	formatCount,
	formatPercent,
	formatQuantity,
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

	it('shortens amounts for small screens and tier labels', () => {
		expect(money.compact(18000)).toBe('$18K');
		expect(money.compact(110000)).toBe('$110K');
		expect(money.compactRange(1800, 2600)).toBe('$1.8–2.6K');
	});

	it('follows the locale and currency it is given', () => {
		const euros = createMoney({ locale: 'de-DE', currency: 'EUR' });
		expect(euros.format(30300)).toBe('30.300\u00a0€');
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
