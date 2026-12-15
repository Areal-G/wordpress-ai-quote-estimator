/**
 * Requests and expected answers shared by the estimate, webhook and admin
 * tests. The stand-in server picks its recorded answer from the description:
 * a kitchen description gets the galley kitchen answer below.
 */
import { randomUUID } from 'node:crypto';

export const KITCHEN_DESCRIPTION =
	'Galley kitchen, about 12 x 10 ft, house built in 1978. New cabinets and quartz counters, keep the layout, but move the fridge to the other wall. Tile backsplash and a new LVP floor. Gas range stays where it is.';

/** Long enough for the form, short enough that the stand-in asks for more. */
export const SHORT_DESCRIPTION = 'New kitchen cabinets and counters, please.';

export const OFFER_DESCRIPTION =
	'We offer SEO and backlinks for renovation companies. Rank first on Google in 30 days, special offer this week only.';

export const KITCHEN_LOW = 30300;
export const KITCHEN_HIGH = 42700;

/**
 * @param {number} amount Whole dollars.
 * @return {string} As the site prints it, for example "$30,300".
 */
export function dollars(amount) {
	return `$${amount.toLocaleString('en-US')}`;
}

/**
 * @param {number} low  Whole dollars.
 * @param {number} high Whole dollars.
 * @return {string} As the site prints a range, for example "$30,300 – $42,700".
 */
export function priceRange(low, high) {
	return `${dollars(low)} – ${dollars(high)}`;
}

export const KITCHEN_RANGE = priceRange(KITCHEN_LOW, KITCHEN_HIGH);

/** Price-book labels of the eleven lines in the galley kitchen estimate. */
export const KITCHEN_LINES = [
	'Demolition and hauling, kitchen',
	'Semi\u2011custom cabinets, installed',
	'Quartz counters with sink cutout',
	'Wall tile, set and grouted',
	'Luxury vinyl plank floor',
	'New circuit and outlet',
	'Sink, dishwasher and gas reconnection',
	'Recessed light, wired and installed',
	'Drywall repair and paint prep',
	'Appliance installation',
	'Permits and inspections',
];

export const KITCHEN_KEYS = ['demolition.kitchen', 'cab.semi', 'ctr.quartz'];

export const KITCHEN_QUESTIONS = [
	'Is the fridge moving to an outside wall or an inside wall?',
	'Should the upper cabinets go up to the ceiling?',
	"Do you know what's under the current floor?",
];

export const DISCLOSURE =
	'Drafted by our estimating assistant (Claude, by Anthropic) from your description.';

export const REFERENCE_PATTERN = /AF-\d{4}-\d{4}/;

/**
 * A visitor nobody has used before, so searches and privacy requests find
 * only this test's lead.
 *
 * @param {string} first First name.
 * @param {string} last  Last name.
 * @return {{name: string, firstName: string, email: string}} Contact details.
 */
export function newVisitor(first = 'Robin', last = 'Hale') {
	const id = randomUUID().slice(0, 8);
	return {
		name: `${first} ${last}`,
		firstName: first,
		email: `${first}.${last}.${id}@example.com`.toLowerCase(),
	};
}

/**
 * The fields the estimate form asks for, as the visitor would pick them.
 *
 * @param {Partial<Record<string, unknown>>} overrides Fields to change.
 * @return {Record<string, unknown>} Form values.
 */
export function kitchenRequest(overrides = {}) {
	return {
		projectType: 'Kitchen',
		description: KITCHEN_DESCRIPTION,
		homeBuilt: '1960 to 1990',
		start: 'In the next 3 months',
		zip: '98406',
		finish: 'Mid-range',
		phone: '',
		...newVisitor(),
		...overrides,
	};
}

/**
 * The same request in the REST/PHP API's own field names.
 *
 * @param {Partial<Record<string, unknown>>} overrides Fields to change.
 * @return {Record<string, unknown>} API parameters.
 */
export function kitchenApiParams(overrides = {}) {
	const { name, email } = newVisitor();
	return {
		project_type: 'kitchen',
		description: KITCHEN_DESCRIPTION,
		home_built: '1960-1990',
		start: '3-months',
		zip: '98406',
		finish: 'mid',
		name,
		email,
		phone: '',
		consent: true,
		website: '',
		...overrides,
	};
}
