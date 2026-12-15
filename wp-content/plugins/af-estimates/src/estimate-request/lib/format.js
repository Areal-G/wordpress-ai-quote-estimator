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
 * @property {(low: number, high: number) => string} inlineRange  "$350–$600", for use inside a sentence.
 * @property {(amount: number) => string}            compact      "$18k", "$1.5k", "$900".
 * @property {(low: number, high: number) => string} compactRange "$1.8k–$2.6k".
 */

/**
 * Money formatters for one locale and currency. Amounts are whole dollars.
 * The short forms follow the plugin's Money::short(): amounts under $1,000 in
 * full, then thousands with a lowercase "k", with one decimal under $10k
 * ("$1.8k") and whole from there ("$43k").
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
	const thousands = (fractionDigits) =>
		new Intl.NumberFormat(locale, {
			style: 'currency',
			currency,
			minimumFractionDigits: 0,
			maximumFractionDigits: fractionDigits,
		});
	const smallThousands = thousands(1);
	const largeThousands = thousands(0);

	// Intl marks an equal range as approximate ("~$650"); a single price is exact.
	const range = (low, high) =>
		low === high ? whole.format(low) : whole.formatRange(low, high);

	// The "k" goes straight after the number, wherever the locale puts the sign.
	const compact = (amount) => {
		if (Math.abs(amount) < 1000) {
			return whole.format(amount);
		}
		const format =
			Math.abs(amount) < 10000 ? smallThousands : largeThousands;
		const parts = format.formatToParts(amount / 1000);
		const last = parts.findLastIndex((part) =>
			['integer', 'fraction'].includes(part.type)
		);
		return parts
			.map((part, index) =>
				index === last ? `${part.value}k` : part.value
			)
			.join('');
	};

	return {
		format: (amount) => whole.format(amount),
		range,
		inlineRange: (low, high) =>
			low === high
				? whole.format(low)
				: `${whole.format(low)}–${whole.format(high)}`,
		compact,
		compactRange: (low, high) =>
			low === high ? compact(low) : `${compact(low)}–${compact(high)}`,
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
 * When a person will reply to a request priced by hand, in the site's own
 * time, since that is the time the promise is made in: "noon tomorrow",
 * "noon on Wednesday", or "3:00 PM on Wednesday".
 *
 * @param {string} isoTime  ISO 8601 time with the site's UTC offset, as the API sends it.
 * @param {number} [now]    Current time in milliseconds.
 * @param {string} [locale] BCP 47 locale tag for the weekday and time.
 * @return {string} Phrase to follow "by".
 */
export function formatReplyBy(isoTime, now = Date.now(), locale = undefined) {
	const match =
		/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::\d{2})?(Z|[+-]\d{2}:\d{2})$/.exec(
			isoTime
		);
	if (!match) {
		return formatDayAndTime(new Date(isoTime));
	}

	const [, year, month, day, hour, minute, zone] = match;
	const offsetMinutes =
		'Z' === zone
			? 0
			: (zone.startsWith('-') ? -1 : 1) *
				(Number(zone.slice(1, 3)) * 60 + Number(zone.slice(4, 6)));
	// Wall-clock times in the site's zone, held as UTC so no local zone interferes.
	const reply = new Date(Date.UTC(+year, +month - 1, +day, +hour, +minute));
	const siteNow = new Date(now + offsetMinutes * 60000);
	const tomorrow = Date.UTC(
		siteNow.getUTCFullYear(),
		siteNow.getUTCMonth(),
		siteNow.getUTCDate() + 1
	);
	const replyDay = Date.UTC(+year, +month - 1, +day);
	const weekday = new Intl.DateTimeFormat(locale, {
		weekday: 'long',
		timeZone: 'UTC',
	}).format(reply);

	if (12 === +hour && 0 === +minute) {
		return replyDay === tomorrow
			? __('noon tomorrow', 'af-estimates')
			: /* translators: %s: a day of the week, such as Wednesday. */
				sprintf(__('noon on %s', 'af-estimates'), weekday);
	}

	return sprintf(
		/* translators: 1: a clock time, such as 3:00 PM. 2: a day of the week. */
		__('%1$s on %2$s', 'af-estimates'),
		new Intl.DateTimeFormat(locale, {
			hour: 'numeric',
			minute: '2-digit',
			timeZone: 'UTC',
		}).format(reply),
		weekday
	);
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
