/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import Edit from './edit';
import metadata from './block.json';

const ITEMS = [
	{
		icon: 'calendar',
		title: 'One fixed price',
		text: 'Agreed before work starts',
	},
	{ icon: 'shield', title: '10-year warranty', text: 'In writing' },
];

function renderEdit(items = ITEMS) {
	const setAttributes = vi.fn();
	render(<Edit attributes={{ items }} setAttributes={setAttributes} />);
	return setAttributes;
}

describe('trust strip editor', () => {
	it('is a dynamic block that saves nothing to post content', () => {
		expect(metadata.render).toBe('file:./render.php');
		expect(metadata.apiVersion).toBe(3);
	});

	it('shows every promise with its icon', () => {
		const { container } = render(
			<Edit attributes={{ items: ITEMS }} setAttributes={vi.fn()} />
		);

		expect(screen.getByText('One fixed price')).toBeInTheDocument();
		expect(screen.getByText('In writing')).toBeInTheDocument();
		expect(
			container.querySelectorAll('.af-icon--calendar, .af-icon--shield')
		).toHaveLength(2);
	});

	it('adds an empty promise with a tick', async () => {
		const setAttributes = renderEdit();

		await userEvent.click(
			screen.getByRole('button', { name: 'Add a promise' })
		);

		expect(setAttributes).toHaveBeenCalledWith({
			items: [...ITEMS, { icon: 'check', title: '', text: '' }],
		});
	});
});
