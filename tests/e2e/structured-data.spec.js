/**
 * JSON-LD: the business on the home page, each service with its breadcrumb,
 * and the FAQ blocks.
 */
import { expect, test } from './support/fixtures';
import { SERVICE_PAGES } from './support/site-pages';

/**
 * Parses every JSON-LD block on the page (a parse error fails the test) and
 * flattens `@graph` lists into one list of nodes.
 *
 * @param {import('@playwright/test').Page} page
 * @return {Promise<Object[]>} All nodes.
 */
async function structuredData(page) {
	const blocks = await page
		.locator('script[type="application/ld+json"]')
		.allTextContents();
	return blocks
		.map((text) => JSON.parse(text))
		.flat()
		.flatMap((node) => node['@graph'] ?? [node]);
}

/**
 * @param {Object[]} nodes From `structuredData()`.
 * @param {string}   type  Schema.org type.
 * @return {Object[]} Nodes of that type.
 */
function ofType(nodes, type) {
	return nodes.filter((node) => [node['@type']].flat().includes(type));
}

test('the home page describes the business', async ({ page, baseURL }) => {
	await page.goto('/');

	const [business] = ofType(
		await structuredData(page),
		'HomeAndConstructionBusiness'
	);
	expect(business).toMatchObject({
		name: 'Alder & Finch Renovation',
		telephone: expect.stringMatching(/253\D*555\D*0142/),
		email: 'hello@alderfinch.example',
		url: expect.stringContaining(new URL(baseURL).host),
		address: {
			'@type': 'PostalAddress',
			streetAddress: '2104 N 30th St',
			addressLocality: 'Tacoma',
			addressRegion: 'WA',
			postalCode: '98403',
			addressCountry: 'US',
		},
	});
});

for (const { path, name } of SERVICE_PAGES) {
	test(`${name} describes the service and its breadcrumb`, async ({
		page,
	}) => {
		await page.goto(path);
		const nodes = await structuredData(page);

		const [service] = ofType(nodes, 'Service');
		expect(service).toMatchObject({
			name: expect.stringContaining(name.split(' ')[0]),
			serviceType: expect.any(String),
			provider: expect.anything(),
			areaServed: expect.anything(),
		});

		const [breadcrumb] = ofType(nodes, 'BreadcrumbList');
		const crumbs = breadcrumb.itemListElement;
		expect(crumbs.map((crumb) => crumb.position)).toEqual(
			crumbs.map((_, index) => index + 1)
		);
		expect(crumbs[0].name).toBe('Home');
		expect(crumbs.at(-1).name).toBe(name);
	});
}

for (const path of ['/', '/kitchen-remodels/']) {
	test(`the FAQ on ${path} matches the questions on the page`, async ({
		page,
	}) => {
		await page.goto(path);

		const [faq] = ofType(await structuredData(page), 'FAQPage');
		expect(faq.mainEntity.length).toBeGreaterThan(0);
		for (const question of faq.mainEntity) {
			expect(question).toMatchObject({
				'@type': 'Question',
				name: expect.any(String),
				acceptedAnswer: {
					'@type': 'Answer',
					text: expect.stringMatching(/\S/),
				},
			});
			await expect(
				page.getByText(question.name, { exact: true })
			).toBeVisible();
		}
	});
}
