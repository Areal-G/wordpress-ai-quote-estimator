/**
 * External dependencies
 */
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * WordPress dependencies
 */
import { speak } from '@wordpress/a11y';
import { useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import ItemActions from './item-actions';
import useItemList from './use-item-list';

vi.mock('@wordpress/a11y', () => ({ speak: vi.fn() }));

const START = [{ name: 'Alpha' }, { name: 'Bravo' }, { name: 'Charlie' }];

/**
 * A list editor the way the blocks build one: an order panel with the actions, and a field per item.
 *
 * @param {Object}   props
 * @param {Object[]} props.initial Items to start with.
 * @return {Element} The editor.
 */
function ListEditor({ initial }) {
	const [items, setItems] = useState(initial);
	const nameOf = (item, index) => item.name || `Item ${index + 1}`;
	const list = useItemList(items, setItems, {
		nameOf,
		newItem: { name: '' },
	});

	return (
		<>
			<div ref={list.containerRef}>
				{items.map((item, index) => (
					<div key={list.keys[index]} {...list.rowProps(index)}>
						<ItemActions
							index={index}
							count={items.length}
							label={nameOf(item, index)}
							onMove={(to, action) =>
								list.move(index, to, action)
							}
							onDelete={() => list.remove(index)}
						/>
					</div>
				))}
			</div>
			<div ref={list.canvasRef}>
				{items.map((item, index) => (
					<p key={list.keys[index]} {...list.rowProps(index)}>
						<input
							aria-label={`Name ${index + 1}`}
							defaultValue={item.name}
						/>
					</p>
				))}
				<button type="button" data-af-add onClick={() => list.add()}>
					Add
				</button>
			</div>
		</>
	);
}

describe('item list', () => {
	beforeEach(() => {
		speak.mockClear();
	});

	it('keeps focus on the moved item and says where it went', async () => {
		render(<ListEditor initial={START} />);

		await userEvent.click(
			screen.getByRole('button', { name: 'Move down: Alpha' })
		);

		await waitFor(() =>
			expect(
				screen.getByRole('button', { name: 'Move down: Alpha' })
			).toHaveFocus()
		);
		expect(speak).toHaveBeenCalledWith('Alpha moved to position 2 of 3.');
	});

	it('keeps each field with its item when the order changes', async () => {
		render(<ListEditor initial={START} />);
		await userEvent.type(screen.getByLabelText('Name 1'), ' edited');

		await userEvent.click(
			screen.getByRole('button', { name: 'Move down: Alpha' })
		);

		expect(screen.getByLabelText('Name 2')).toHaveValue('Alpha edited');
	});

	it('sends focus to the row before a deleted item, not to another Delete', async () => {
		render(<ListEditor initial={START} />);

		await userEvent.click(
			screen.getByRole('button', { name: 'Delete: Bravo' })
		);

		await waitFor(() =>
			expect(
				screen.getByRole('button', { name: 'Move up: Alpha' })
			).toHaveFocus()
		);
		expect(speak).toHaveBeenCalledWith('Bravo deleted. Undo with Ctrl+Z.');
	});

	it('sends focus to the new first row when the first item goes', async () => {
		render(<ListEditor initial={START} />);

		await userEvent.click(
			screen.getByRole('button', { name: 'Delete: Alpha' })
		);

		await waitFor(() =>
			expect(
				screen.getByRole('button', { name: 'Move up: Bravo' })
			).toHaveFocus()
		);
	});

	it('sends focus to the add button when the list is empty', async () => {
		render(<ListEditor initial={[{ name: 'Alpha' }]} />);

		await userEvent.click(
			screen.getByRole('button', { name: 'Delete: Alpha' })
		);

		await waitFor(() =>
			expect(screen.getByRole('button', { name: 'Add' })).toHaveFocus()
		);
	});

	it('puts focus in the new item and announces it', async () => {
		render(<ListEditor initial={START} />);

		await userEvent.click(screen.getByRole('button', { name: 'Add' }));

		await waitFor(() =>
			expect(screen.getByLabelText('Name 4')).toHaveFocus()
		);
		expect(speak).toHaveBeenCalledWith('Item 4 added.');
	});
});
