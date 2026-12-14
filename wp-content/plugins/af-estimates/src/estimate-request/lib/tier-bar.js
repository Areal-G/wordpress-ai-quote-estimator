/**
 * Where the estimate sits among the project type's typical price ranges.
 * The bar's scale runs from the cheapest tier to the dearest one, stretched
 * if the estimate itself falls outside them, so the band is never cut off.
 *
 * @param {number}                                            low   Estimate low end.
 * @param {number}                                            high  Estimate high end.
 * @param {Array<{label: string, low: number, high: number}>} tiers Typical ranges, cheapest first.
 * @return {{start: number, end: number, min: number, max: number}|null} Insets from each end in
 *         percent of the bar, and the scale's ends; null when there is nothing to compare with.
 */
export function tierBarLayout(low, high, tiers) {
	if (!Array.isArray(tiers) || 0 === tiers.length) {
		return null;
	}

	const min = Math.min(low, ...tiers.map((tier) => tier.low));
	const max = Math.max(high, ...tiers.map((tier) => tier.high));
	if (max <= min) {
		return null;
	}

	const percentOf = (amount) =>
		Math.round(((amount - min) / (max - min)) * 1000) / 10;

	return {
		start: percentOf(low),
		end: Math.round((100 - percentOf(high)) * 10) / 10,
		min,
		max,
	};
}
