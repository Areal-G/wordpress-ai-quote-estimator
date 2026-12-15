import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import { readDraft, saveDraft } from '../lib/storage';
import { mountCompactForm, mountFullForm } from './helpers';

describe('the hero card', () => {
	it('carries the type and text to the estimate page, where the form is filled', async () => {
		const navigate = vi.fn();
		const user = userEvent.setup();
		mountCompactForm({ navigate });

		await user.click(screen.getByRole('radio', { name: 'Bathroom' }));
		await user.type(
			screen.getByLabelText('Describe the job in your own words'),
			'  Walk-in shower instead of the tub  '
		);
		await user.click(
			screen.getByRole('button', { name: 'Get my price range' })
		);

		expect(navigate).toHaveBeenCalledWith('https://site/get-an-estimate/');
		expect(readDraft()).toEqual({
			project_type: 'bathroom',
			description: 'Walk-in shower instead of the tub',
		});

		mountFullForm();
		expect(screen.getByRole('radio', { name: 'Bathroom' })).toBeChecked();
		expect(screen.getByLabelText('Describe the job')).toHaveValue(
			'Walk-in shower instead of the tub'
		);
	});

	it('keeps what the full form already holds and adds the new choice', async () => {
		saveDraft({ zip: '98403', description: 'Older text' });
		const navigate = vi.fn();
		const user = userEvent.setup();
		mountCompactForm({ navigate });

		const description = screen.getByLabelText(
			'Describe the job in your own words'
		);
		expect(description).toHaveValue('Older text');
		await user.clear(description);
		await user.click(
			screen.getByRole('button', { name: 'Get my price range' })
		);

		expect(readDraft()).toEqual({
			zip: '98403',
			description: 'Older text',
			project_type: 'kitchen',
		});
	});

	it('starts with the type chosen in the editor', () => {
		mountCompactForm({ navigate: vi.fn() });
		expect(screen.getByRole('radio', { name: 'Kitchen' })).toBeChecked();
	});

	it("sends the page's own type from a card that asks no type question", async () => {
		const navigate = vi.fn();
		const user = userEvent.setup();
		mountCompactForm({ navigate }, { oneType: true });

		expect(screen.queryByRole('radio')).toBeNull();
		await user.type(
			screen.getByLabelText('Describe the job in your own words'),
			'New cabinets and counters'
		);
		await user.click(
			screen.getByRole('button', { name: 'Get my price range' })
		);

		expect(readDraft()).toEqual({
			project_type: 'kitchen',
			description: 'New cabinets and counters',
		});
		expect(navigate).toHaveBeenCalledTimes(1);
	});
});
