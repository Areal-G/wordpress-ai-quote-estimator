import { describe, expect, it } from 'vitest';

import { tierBarLayout } from '../lib/tier-bar';
import { KITCHEN_ESTIMATE } from './fixtures/answers';

describe('tierBarLayout', () => {
	it('places the kitchen estimate between the Refresh and Remodel tiers', () => {
		expect(
			tierBarLayout(
				KITCHEN_ESTIMATE.low,
				KITCHEN_ESTIMATE.high,
				KITCHEN_ESTIMATE.tiers
			)
		).toEqual({ start: 13.4, end: 73.2, min: 18000, max: 110000 });
	});

	it('stretches the scale when the estimate is outside every tier', () => {
		const tiers = [{ label: 'Refresh', low: 10000, high: 20000 }];
		expect(tierBarLayout(15000, 30000, tiers)).toEqual({
			start: 25,
			end: 0,
			min: 10000,
			max: 30000,
		});
		expect(tierBarLayout(5000, 15000, tiers)).toEqual({
			start: 0,
			end: 33.3,
			min: 5000,
			max: 20000,
		});
	});

	it('has nothing to draw without tiers or with a zero-width scale', () => {
		expect(tierBarLayout(100, 200, [])).toBeNull();
		expect(tierBarLayout(100, 200, undefined)).toBeNull();
		expect(
			tierBarLayout(100, 100, [{ label: 'One', low: 100, high: 100 }])
		).toBeNull();
	});
});
