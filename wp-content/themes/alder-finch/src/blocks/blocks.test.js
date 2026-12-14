/**
 * External dependencies
 */
import { describe, expect, it } from 'vitest';

/**
 * WordPress dependencies
 */
import { getBlockType } from '@wordpress/blocks';

/**
 * Internal dependencies
 */
import './breadcrumbs';
import './faq';
import './price-tiers';
import './process-steps';
import './project-gallery';
import './site-footer';
import './site-header';
import './trust-strip';

const metadata = import.meta.glob('./*/block.json', {
	eager: true,
	import: 'default',
});

describe.each(Object.values(metadata))('$name', (block) => {
	it('is registered with the editor', () => {
		expect(getBlockType(block.name)).toBeDefined();
	});

	it('saves nothing, so PHP renders it and old markup never goes stale', () => {
		expect(getBlockType(block.name).save()).toBeNull();
		expect(block.render).toBe('file:./render.php');
	});

	it('uses block API 3 and the theme text domain', () => {
		expect(block.apiVersion).toBe(3);
		expect(block.textdomain).toBe('alder-finch');
		expect(block.name.startsWith('alder-finch/')).toBe(true);
	});

	it('cannot be edited as HTML, which would bypass the render', () => {
		expect(block.supports.html).toBe(false);
	});
});

it('loads the header script only on the front end, deferred by WordPress', () => {
	expect(metadata['./site-header/block.json'].viewScript).toBe(
		'file:./view.js'
	);
});
