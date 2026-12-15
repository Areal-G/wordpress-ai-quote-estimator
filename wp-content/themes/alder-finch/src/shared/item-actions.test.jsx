/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import ItemActions from './item-actions';

function renderActions(index, count) {
	const onMove = vi.fn();
	const onDelete = vi.fn();
	render(
		<ItemActions
			index={index}
			count={count}
			label="Refresh"
			onMove={onMove}
			onDelete={onDelete}
		/>
	);
	return { onMove, onDelete };
}

describe('item actions', () => {
	it('names each button after the item it acts on', () => {
		renderActions(1, 3);

		expect(
			screen.getByRole('button', { name: 'Move up: Refresh' })
		).toBeInTheDocument();
		expect(
			screen.getByRole('button', { name: 'Delete: Refresh' })
		).toBeInTheDocument();
	});

	it('moves the item one place', async () => {
		const { onMove } = renderActions(1, 3);

		await userEvent.click(
			screen.getByRole('button', { name: 'Move down: Refresh' })
		);

		expect(onMove).toHaveBeenCalledWith(2, 'down');
	});

	it('cannot move the first item up or the last item down', async () => {
		const { onMove } = renderActions(0, 1);

		const up = screen.getByRole('button', { name: 'Move up: Refresh' });
		const down = screen.getByRole('button', {
			name: 'Move down: Refresh',
		});
		expect(up).toHaveAttribute('aria-disabled', 'true');
		expect(down).toHaveAttribute('aria-disabled', 'true');

		await userEvent.click(up);
		expect(onMove).not.toHaveBeenCalled();
	});

	it('deletes the item', async () => {
		const { onDelete } = renderActions(0, 2);

		await userEvent.click(
			screen.getByRole('button', { name: 'Delete: Refresh' })
		);

		expect(onDelete).toHaveBeenCalled();
	});
});
