/**
 * Money formatting for editor previews. Same rules as AlderFinch\Theme\Money in PHP.
 */

/**
 * Short amount, by the plugin's Money::short() rule: one decimal under $10k,
 * whole thousands from there. 18000 becomes "$18k", 12500 "$13k", 1500
 * "$1.5k"; 900 stays "$900".
 *
 * @param {number} dollars Whole dollars.
 * @return {string} Formatted amount.
 */
export function formatShort(dollars) {
	if (Math.abs(dollars) < 1000) {
		return `$${dollars}`;
	}

	const thousands =
		Math.abs(dollars) < 10000
			? Math.round(dollars / 100) / 10
			: Math.round(dollars / 1000);

	return `$${thousands.toFixed(1).replace(/\.0$/, '')}k`;
}

/**
 * Short range: "$18k–$30k".
 *
 * @param {number} low  Low end in whole dollars.
 * @param {number} high High end in whole dollars.
 * @return {string} Formatted range.
 */
export function formatShortRange(low, high) {
	return `${formatShort(low)}–${formatShort(high)}`;
}
