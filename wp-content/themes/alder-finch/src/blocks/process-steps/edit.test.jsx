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

const STEPS = [
	{ label: 'Week 0', title: 'Site visit.', text: 'Measure and photos.' },
	{ label: 'Week 1', title: 'Fixed price.', text: 'Drawings.' },
];

function renderEdit(attributes = {}) {
	const setAttributes = vi.fn();
	const view = render(
		<Edit
			attributes={{ layout: 'numbered', steps: STEPS, ...attributes }}
			setAttributes={setAttributes}
		/>
	);
	return { setAttributes, ...view };
}

describe('process steps editor', () => {
	it('numbers the steps in the numbered layout', () => {
		const { container } = renderEdit();

		expect(
			[
				...container.querySelectorAll(
					'.wp-block-alder-finch-process-steps__number'
				),
			].map((number) => number.textContent)
		).toEqual(['1', '2']);
	});

	it('shows the labels in the timeline layout', () => {
		const { container } = renderEdit({ layout: 'timeline' });

		expect(
			container.querySelector(
				'.wp-block-alder-finch-process-steps--timeline'
			)
		).not.toBeNull();
		expect(screen.getByText('Week 1')).toBeInTheDocument();
	});

	it('switches layout from the sidebar', async () => {
		const { setAttributes } = renderEdit();

		await userEvent.selectOptions(
			screen.getByRole('combobox', { name: 'Show steps as' }),
			'timeline'
		);

		expect(setAttributes).toHaveBeenCalledWith({ layout: 'timeline' });
	});

	it('adds an empty step', async () => {
		const { setAttributes } = renderEdit();

		await userEvent.click(
			screen.getByRole('button', { name: 'Add a step' })
		);

		expect(setAttributes.mock.calls[0][0].steps).toHaveLength(3);
	});

	it('moves a step down', async () => {
		const { setAttributes } = renderEdit();

		await userEvent.click(screen.getByRole('button', { name: 'Order' }));
		await userEvent.click(
			screen.getByRole('button', { name: 'Move down: Site visit.' })
		);

		expect(setAttributes).toHaveBeenCalledWith({
			steps: [STEPS[1], STEPS[0]],
		});
	});
});
