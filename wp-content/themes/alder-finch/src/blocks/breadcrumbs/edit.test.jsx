/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import Edit from './edit';

describe('breadcrumbs editor', () => {
	it('shows a sample trail in a labelled navigation, ending at the current page', () => {
		render(<Edit />);

		const nav = screen.getByRole('navigation', { name: 'Breadcrumb' });
		expect(nav).toHaveTextContent('Home');
		expect(screen.getByText('This page')).toHaveAttribute(
			'aria-current',
			'page'
		);
	});
});
