/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import Edit, { MENU_LABELS } from './edit';

vi.mock('@wordpress/block-editor', async () =>
	(await import('../../test/block-editor')).blockEditorMock()
);

describe('site header editor', () => {
	it('previews the full header with the menu and the estimate button', () => {
		render(
			<Edit attributes={{ variant: 'full' }} setAttributes={vi.fn()} />
		);

		MENU_LABELS.forEach((label) =>
			expect(screen.getByText(label)).toBeInTheDocument()
		);
		expect(screen.getByText('Get an estimate')).toBeInTheDocument();
	});

	it('previews the focused header without the menu', () => {
		render(
			<Edit attributes={{ variant: 'focused' }} setAttributes={vi.fn()} />
		);

		expect(screen.queryByText('Our work')).not.toBeInTheDocument();
		expect(screen.getByText('Rather talk?')).toBeInTheDocument();
	});

	describe('with the business details from the theme', () => {
		afterEach(() => {
			delete window.alderFinchBusiness;
		});

		it('shows the real name and phone number', () => {
			window.alderFinchBusiness = {
				shortName: 'Cedar Row',
				phone: '(206) 555-0199',
			};
			render(
				<Edit
					attributes={{ variant: 'focused' }}
					setAttributes={vi.fn()}
				/>
			);

			expect(screen.getByText('Cedar Row')).toBeInTheDocument();
			expect(screen.getByText('(206) 555-0199')).toBeInTheDocument();
			expect(
				screen.queryByText(/theme settings/)
			).not.toBeInTheDocument();
		});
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
			'focused'
		);

		expect(setAttributes).toHaveBeenCalledWith({ variant: 'focused' });
	});
});
