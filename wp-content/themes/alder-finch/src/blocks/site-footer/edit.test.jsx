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

describe('site footer editor', () => {
	it('describes what each version shows', () => {
		const { rerender } = render(
			<Edit attributes={{ variant: 'full' }} setAttributes={vi.fn()} />
		);
		expect(screen.getByText(/three columns of links/)).toBeInTheDocument();

		rerender(
			<Edit attributes={{ variant: 'slim' }} setAttributes={vi.fn()} />
		);
		expect(screen.getByText(/One line/)).toBeInTheDocument();
	});

	it('switches version from the sidebar', async () => {
		const setAttributes = vi.fn();
		render(
			<Edit
				attributes={{ variant: 'full' }}
				setAttributes={setAttributes}
			/>
		);

		await userEvent.selectOptions(
			screen.getByRole('combobox', { name: 'Version' }),
			'slim'
		);

		expect(setAttributes).toHaveBeenCalledWith({ variant: 'slim' });
	});
});
