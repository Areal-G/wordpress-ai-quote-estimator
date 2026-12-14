/**
 * Recognises the estimate API's requests whether WordPress uses pretty
 * permalinks (/wp-json/…) or plain ones (?rest_route=…).
 */

const ESTIMATES_ROUTE = '/af-estimates/v1/estimates';

/**
 * @param {string|URL} url Request URL.
 * @return {string} The REST route, or '' when the URL is not a REST request.
 */
function restRoute(url) {
	const parsed = new URL(url);
	const plain = parsed.searchParams.get('rest_route');
	if (plain) {
		return plain;
	}
	const [, pretty = ''] = parsed.pathname.split('/wp-json');
	return pretty.replace(/\/$/, '');
}

/**
 * @param {string|URL} url Request URL.
 * @return {boolean} Whether it asks for a new estimate.
 */
export function isNewEstimateUrl(url) {
	return restRoute(url) === ESTIMATES_ROUTE;
}

/**
 * @param {string|URL}        url    Request URL.
 * @param {'answers'|'email'} action Follow-up on an estimate.
 * @return {boolean} Whether it is that follow-up for any reference.
 */
export function isEstimateActionUrl(url, action) {
	return new RegExp(`^${ESTIMATES_ROUTE}/AF-\\d{4}-\\d{4}/${action}$`).test(
		restRoute(url)
	);
}

/**
 * Predicate for `page.waitForResponse()`: a POST asking for a new estimate.
 *
 * @param {import('@playwright/test').Response} response
 * @return {boolean} Whether it matches.
 */
export function isNewEstimateResponse(response) {
	return (
		response.request().method() === 'POST' &&
		isNewEstimateUrl(response.url())
	);
}
