import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import Edit from '../edit';
import metadata from '../block.json';

// The block editor's slots need a whole editor around them; here the toolbar
// and sidebar simply render in place so their controls can be used.
vi.mock('@wordpress/block-editor', () => ({
	BlockControls: ({ children }) => (
		<div data-testid="toolbar">{children}</div>
	),
	InspectorControls: ({ children }) => (
		<div data-testid="sidebar">{children}</div>
	),
	HeadingLevelDropdown: ({ options, value, onChange }) => (
		<select
			aria-label="Change level"
			value={value}
			onChange={(event) => onChange(Number(event.target.value))}
		>
			{options.map((level) => (
				<option key={level} value={level}>
					{`H${level}`}
				</option>
			))}
		</select>
	),
	useBlockProps: (props) => props,
	useInnerBlocksProps: (props) => props,
}));

const DEFAULTS = Object.fromEntries(
	Object.entries(metadata.attributes).map(([key, { default: value }]) => [
		key,
		value,
	])
);

function setup(attributes = {}) {
	const setAttributes = vi.fn();
	const user = userEvent.setup();
	const view = render(
		<Edit
			attributes={{ ...DEFAULTS, ...attributes }}
			setAttributes={setAttributes}
		/>
	);
	return { setAttributes, user, ...view };
}

const sidebar = () => within(screen.getByTestId('sidebar'));

describe('the block in the editor', () => {
	it('previews the full form with its default heading and the aside', () => {
		setup();
		const title = screen.getByRole('heading', {
			level: 1,
			name: 'Tell us about the job',
		});
		expect(title.closest('.af-estimate')).toHaveClass(
			'af-estimate--full',
			'has-aside'
		);
		expect(screen.getByText("What you'll get")).toBeInTheDocument();
		expect(
			screen.getByText('Something else', {
				selector: '.af-estimate__chip',
			})
		).toBeInTheDocument();
	});

	it('shows the heading text and level chosen', () => {
		setup({ heading: 'Price your project', headingLevel: 2 });
		expect(
			screen.getByRole('heading', {
				level: 2,
				name: 'Price your project',
			})
		).toBeInTheDocument();
	});

	it('changes the heading level from the toolbar', async () => {
		const { setAttributes, user } = setup();
		await user.selectOptions(screen.getByLabelText('Change level'), 'H2');
		expect(setAttributes).toHaveBeenCalledWith({ headingLevel: 2 });
	});

	it('switches to the hero card', async () => {
		const { setAttributes, user } = setup();
		await user.selectOptions(
			sidebar().getByLabelText('Show'),
			'A short card that opens the estimate page'
		);
		expect(setAttributes).toHaveBeenCalledWith({ variant: 'compact' });
	});

	it('edits the heading and hides the aside', async () => {
		const { setAttributes, user } = setup();
		await user.type(sidebar().getByLabelText('Heading'), 'P');
		expect(setAttributes).toHaveBeenCalledWith({ heading: 'P' });
		await user.click(
			sidebar().getByLabelText('Show “What you’ll get” beside the form')
		);
		expect(setAttributes).toHaveBeenCalledWith({ showAside: false });
	});

	it('asks for the estimate page link on the hero card until it is set', async () => {
		const { setAttributes, user, rerender } = setup({ variant: 'compact' });
		expect(
			screen.getByText(/Add the estimate page link in the block settings/)
		).toBeInTheDocument();
		expect(screen.queryByTestId('toolbar')).toBeNull();
		expect(sidebar().queryByLabelText('Heading')).toBeNull();

		await user.type(sidebar().getByLabelText('Estimate page link'), '/');
		expect(setAttributes).toHaveBeenCalledWith({ estimatePageUrl: '/' });

		rerender(
			<Edit
				attributes={{
					...DEFAULTS,
					variant: 'compact',
					estimatePageUrl: '/get-an-estimate/',
				}}
				setAttributes={setAttributes}
			/>
		);
		expect(screen.queryByText(/Add the estimate page link/)).toBeNull();
		expect(screen.getByText('What are we renovating?')).toBeInTheDocument();
	});

	it('limits the project types and keeps at least one', async () => {
		const { setAttributes, user } = setup({
			projectTypes: ['kitchen', 'bathroom'],
			selectedType: 'bathroom',
		});
		expect(screen.queryByText('Basement', { selector: 'span' })).toBeNull();

		await user.click(sidebar().getByLabelText('Bathroom'));
		expect(setAttributes).toHaveBeenCalledWith({
			projectTypes: ['kitchen'],
			selectedType: '',
		});
	});

	it('stores an empty list once every type is shown again', async () => {
		const { setAttributes, user } = setup({
			projectTypes: ['kitchen', 'bathroom', 'basement', 'several'],
		});
		await user.click(sidebar().getByLabelText('Something else'));
		expect(setAttributes).toHaveBeenCalledWith({
			projectTypes: [],
			selectedType: '',
		});
	});

	it('will not hide the last type left', () => {
		setup({ projectTypes: ['kitchen'] });
		expect(sidebar().getByLabelText('Kitchen')).toBeDisabled();
		expect(sidebar().getByLabelText('Bathroom')).toBeEnabled();
	});

	it('picks the type selected at start from the shown ones', async () => {
		const { setAttributes, user } = setup();
		const select = sidebar().getByLabelText('Selected at start');
		expect(
			within(select)
				.getAllByRole('option')
				.map((option) => option.textContent)
		).toEqual([
			'None',
			'Kitchen',
			'Bathroom',
			'Basement',
			'Several rooms',
			'Something else',
		]);
		await user.selectOptions(select, 'Basement');
		expect(setAttributes).toHaveBeenCalledWith({
			selectedType: 'basement',
		});
	});

	it('describes the preview for screen readers instead of hiding it', () => {
		setup({
			projectTypes: ['kitchen', 'bathroom'],
			selectedType: 'kitchen',
		});
		expect(
			screen.getByRole('img', {
				name: 'Estimate form, full version, 2 project types, Kitchen selected. Change it in the block settings.',
			})
		).toBeInTheDocument();
	});

	it('says why the last project type cannot be unchecked', () => {
		setup({ projectTypes: ['bathroom'] });
		const last = sidebar().getByRole('checkbox', { name: 'Bathroom' });
		expect(last).toBeDisabled();
		expect(last).toHaveAccessibleDescription(
			'At least one project type stays shown.'
		);
		expect(
			sidebar().getByRole('checkbox', { name: 'Kitchen' })
		).not.toHaveAccessibleDescription();
	});
});
