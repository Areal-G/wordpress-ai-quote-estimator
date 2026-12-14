/**
 * Money formatting for editor previews. Same rules as AlderFinch\Theme\Money in PHP.
 */

/**
 * Short amount: 18000 becomes "$18k", 1500 becomes "$1.5k", 900 stays "$900".
 *
 * @param {number} dollars Whole dollars.
 * @return {string} Formatted amount.
 */
export function formatShort(dollars) {
	if (Math.abs(dollars) < 1000) {
		return `$${dollars}`;
	}

	const thousands = Math.round(dollars / 100) / 10;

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
