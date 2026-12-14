/**
 * The public pages the seed creates, with what each one must show.
 */

const SITE_NAME = 'Alder & Finch Renovation';

/**
 * @param {string} page Page title as WordPress prints it before the site name.
 * @return {RegExp} The document title: "<page> – Alder & Finch Renovation".
 */
function titled(page) {
	return new RegExp(`^${page} [–-] ${SITE_NAME}$`);
}

export const PUBLIC_PAGES = [
	{
		path: '/',
		title: new RegExp(`^${SITE_NAME}`),
		heading: 'Renovations priced up front, built to last.',
	},
	{
		path: '/kitchen-remodels/',
		title: titled('Kitchen remodels'),
		heading: 'A kitchen that works the way you cook',
	},
	{ path: '/bathroom-remodels/', title: titled('Bathroom remodels') },
	{
		path: '/whole-home-renovations/',
		title: titled('Whole-home renovations'),
	},
	{ path: '/our-work/', title: titled('Our work') },
	{ path: '/prices/', title: titled('Prices') },
	{ path: '/about/', title: titled('About') },
	{
		path: '/get-an-estimate/',
		title: titled('Get an estimate'),
		heading: 'Tell us about the job',
	},
	{ path: '/privacy-policy/', title: titled('Privacy [Pp]olicy') },
];

export const SERVICE_PAGES = [
	{ path: '/kitchen-remodels/', name: 'Kitchen remodels' },
	{ path: '/bathroom-remodels/', name: 'Bathroom remodels' },
	{ path: '/whole-home-renovations/', name: 'Whole-home renovations' },
];
