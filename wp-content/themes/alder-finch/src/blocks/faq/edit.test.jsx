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

vi.mock('@wordpress/block-editor', async () =>
	(await import('../../test/block-editor')).blockEditorMock()
);

const ITEMS = [
	{ question: 'Do you handle permits?', answer: 'Yes, every one.' },
	{ question: 'Who writes the estimate?', answer: 'Your project lead.' },
];

function renderEdit(attributes = {}) {
	const setAttributes = vi.fn();
	render(
		<Edit
			attributes={{ openFirst: true, items: ITEMS, ...attributes }}
			setAttributes={setAttributes}
		/>
	);
	return setAttributes;
}

describe('questions editor', () => {
	it('shows every question with its answer, ready to type into', () => {
		renderEdit();

		expect(
			screen.getByRole('textbox', { name: 'Question 1' })
		).toBeInTheDocument();
		expect(
			screen.getByRole('textbox', { name: 'Answer 2' })
		).toBeInTheDocument();
		expect(screen.getByText('Yes, every one.')).toBeInTheDocument();
	});

	it('adds an empty question', async () => {
		const setAttributes = renderEdit();

		await userEvent.click(
			screen.getByRole('button', { name: 'Add a question' })
		);

		expect(setAttributes).toHaveBeenCalledWith({
			items: [...ITEMS, { question: '', answer: '' }],
		});
	});

	it('reorders questions by name', async () => {
		const setAttributes = renderEdit();

		await userEvent.click(screen.getByRole('button', { name: 'Order' }));
		await userEvent.click(
			screen.getByRole('button', {
				name: 'Move up: Who writes the estimate?',
			})
		);

		expect(setAttributes).toHaveBeenCalledWith({
			items: [ITEMS[1], ITEMS[0]],
		});
	});

	it('chooses whether the first answer starts open', async () => {
		const setAttributes = renderEdit();

		await userEvent.click(
			screen.getByRole('checkbox', { name: 'Show the first answer open' })
		);

		expect(setAttributes).toHaveBeenCalledWith({ openFirst: false });
	});
});
