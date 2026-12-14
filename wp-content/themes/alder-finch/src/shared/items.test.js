/**
 * External dependencies
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import { moveItem, updateItem, withoutItem } from './items';

const LIST = ['a', 'b', 'c'].map((name) => ({ name }));

describe('list helpers', () => {
	it('changes one item and leaves the original list alone', () => {
		const next = updateItem(LIST, 1, { name: 'B' });

		expect(next.map((item) => item.name)).toEqual(['a', 'B', 'c']);
		expect(LIST[1].name).toBe('b');
	});

	it('drops one item', () => {
		expect(withoutItem(LIST, 0).map((item) => item.name)).toEqual([
			'b',
			'c',
		]);
	});

	it('moves an item up and down', () => {
		expect(moveItem(LIST, 2, 0).map((item) => item.name)).toEqual([
			'c',
			'a',
			'b',
		]);
		expect(moveItem(LIST, 0, 1).map((item) => item.name)).toEqual([
			'b',
			'a',
			'c',
		]);
	});

	it('ignores moves past either end', () => {
		expect(moveItem(LIST, 0, -1)).toBe(LIST);
		expect(moveItem(LIST, 2, 3)).toBe(LIST);
	});
});
