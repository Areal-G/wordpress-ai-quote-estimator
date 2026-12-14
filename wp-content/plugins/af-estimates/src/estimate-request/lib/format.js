/**
 * Number formatting for estimates. Every amount, quantity and time the block
 * shows goes through this module, so the page never mixes formats.
 */

import { __, sprintf } from '@wordpress/i18n';

const FALLBACK_LOCALE = 'en-US';

/**
 * The page's locale from `<html lang>`, or US English when it is missing or
 * not a tag `Intl` accepts.
 *
 * @param {Document} doc Document to read.
 * @return {string} BCP 47 locale tag.
 */
export function pageLocale(doc = document) {
	const lang = doc.documentElement.lang;
	if (!lang) {
		return FALLBACK_LOCALE;
	}
	try {
		return Intl.getCanonicalLocales(lang)[0];
	} catch {
		return FALLBACK_LOCALE;
	}
}

/**
 * @typedef {Object} MoneyFormatters
 * @property {(amount: number) => string}            format       "$30,300".
 * @property {(low: number, high: number) => string} range        "$30,300 – $42,700".
 * @property {(amount: number) => string}            compact      "$18K".
 * @property {(low: number, high: number) => string} compactRange "$1.8–2.6K".
 */

/**
 * Money formatters for one locale and currency. Amounts are whole dollars.
 *
 * @param {Object} [options]
 * @param {string} [options.locale]   BCP 47 locale tag.
 * @param {string} [options.currency] ISO 4217 currency code.
 * @return {MoneyFormatters} Formatters.
 */
export function createMoney({
	locale = FALLBACK_LOCALE,
	currency = 'USD',
} = {}) {
	const whole = new Intl.NumberFormat(locale, {
		style: 'currency',
		currency,
		maximumFractionDigits: 0,
	});
	const short = new Intl.NumberFormat(locale, {
		style: 'currency',
		currency,
		notation: 'compact',
		maximumFractionDigits: 1,
	});

	// Intl marks an equal range as approximate ("~$650"); a single price is exact.
	const range = (formatter, low, high) =>
		low === high ? formatter.format(low) : formatter.formatRange(low, high);

	return {
		format: (amount) => whole.format(amount),
		range: (low, high) => range(whole, low, high),
		compact: (amount) => short.format(amount),
		compactRange: (low, high) => range(short, low, high),
	};
}

/**
 * A line item's amount with its unit, as people say it: "22 lin ft", "38 sq ft",
 * or just "6" for items priced each.
 *
 * @param {number} quantity Quantity from the estimate.
 * @param {string} unit     Price-book unit: `lin_ft`, `sq_ft` or `each`.
 * @param {string} locale   BCP 47 locale tag.
 * @return {string} Formatted amount.
 */
export function formatQuantity(quantity, unit, locale = FALLBACK_LOCALE) {
	const amount = new Intl.NumberFormat(locale).format(quantity);
	switch (unit) {
		case 'lin_ft':
			/* translators: %s: a length in linear feet, for example 22. */
			return sprintf(__('%s lin ft', 'af-estimates'), amount);
		case 'sq_ft':
			/* translators: %s: an area in square feet, for example 120. */
			return sprintf(__('%s sq ft', 'af-estimates'), amount);
		default:
			return amount;
	}
}

/**
 * A whole-number percentage, such as the project management share.
 *
 * @param {number} percent Percentage from 0 to 100.
 * @param {string} locale  BCP 47 locale tag.
 * @return {string} Formatted percentage.
 */
export function formatPercent(percent, locale = FALLBACK_LOCALE) {
	return new Intl.NumberFormat(locale, {
		style: 'percent',
		maximumFractionDigits: 1,
	}).format(percent / 100);
}

/**
 * A count of characters or items, grouped the local way ("2,000").
 *
 * @param {number} count  Count.
 * @param {string} locale BCP 47 locale tag.
 * @return {string} Formatted count.
 */
export function formatCount(count, locale = FALLBACK_LOCALE) {
	return new Intl.NumberFormat(locale).format(count);
}

/**
 * A clock time in the visitor's own locale and time zone, such as "3:40 PM".
 *
 * @param {Date} date Moment to show.
 * @return {string} Formatted time.
 */
export function formatClockTime(date) {
	return new Intl.DateTimeFormat(undefined, {
		hour: 'numeric',
		minute: '2-digit',
	}).format(date);
}

/**
 * A day and time in the visitor's own locale and time zone, such as
 * "Tuesday, December 15 at 12:00 PM".
 *
 * @param {Date} date Moment to show.
 * @return {string} Formatted day and time.
 */
export function formatDayAndTime(date) {
	return new Intl.DateTimeFormat(undefined, {
		weekday: 'long',
		month: 'long',
		day: 'numeric',
		hour: 'numeric',
		minute: '2-digit',
	}).format(date);
}
