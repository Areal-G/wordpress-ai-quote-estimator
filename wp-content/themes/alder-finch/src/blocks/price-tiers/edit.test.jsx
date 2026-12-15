/**
 * External dependencies
 */
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import Edit, {
	MAX_TIERS,
	isShown,
	setFeatured,
	toDollars,
	withLinkedPrices,
} from './edit';

vi.mock('@wordpress/block-editor', async () =>
	(await import('../../test/block-editor')).blockEditorMock()
);

const TIERS = [
	{
		name: 'Refresh',
		low: 18000,
		high: 30000,
		summary: 'Same layout and boxes.',
		features: ['New doors', '', 'New sink'],
		duration: '3–4 weeks on site',
		featured: false,
	},
	{
		name: 'Remodel',
		low: 38000,
		high: 65000,
		summary: 'New cabinets and counters.',
		features: ['Semi-custom cabinets'],
		duration: '6–8 weeks on site',
		featured: true,
	},
];

const openPanel = (name) =>
	userEvent.click(screen.getByRole('button', { name }));

function renderEdit(attributes = {}) {
	const setAttributes = vi.fn();
	const view = render(
		<Edit
			attributes={{
				service: 'Kitchen remodels',
				badge: '',
				tiers: TIERS,
				...attributes,
			}}
			setAttributes={setAttributes}
		/>
	);
	return { setAttributes, ...view };
}

describe('price tiers editor', () => {
	it('previews each tier with its short price range and features', () => {
		renderEdit();

		const tiers = screen.getAllByRole('article');
		expect(tiers).toHaveLength(2);
		expect(within(tiers[0]).getByText('$18k–$30k')).toBeVisible();
		expect(within(tiers[0]).getAllByRole('listitem')).toHaveLength(2);
		expect(tiers[1]).toHaveClass('is-featured');
	});

	it('shows the default badge on the featured tier, or the one set', () => {
		const { rerender } = renderEdit();
		expect(screen.getByText('Most asked for')).toBeInTheDocument();

		rerender(
			<Edit
				attributes={{ service: '', badge: 'Popular', tiers: TIERS }}
				setAttributes={vi.fn()}
			/>
		);
		expect(screen.getByText('Popular')).toBeInTheDocument();
	});

	it('leaves out tiers the site would not show, and says so when none are left', () => {
		renderEdit({ tiers: [{ ...TIERS[0], high: 100 }] });

		expect(screen.queryByRole('article')).not.toBeInTheDocument();
		expect(
			screen.getByText(
				'Add a tier with a name and a price range in the sidebar.'
			)
		).toBeInTheDocument();
	});

	it('stores prices as whole dollars typed in any format', async () => {
		const { setAttributes } = renderEdit({
			tiers: [{ ...TIERS[0], low: 0 }],
		});

		await openPanel('Refresh');
		await userEvent.type(
			screen.getByRole('textbox', { name: 'From (whole dollars)' }),
			'5'
		);

		expect(setAttributes).toHaveBeenLastCalledWith({
			tiers: [{ ...TIERS[0], low: 5 }],
		});
	});

	it('keeps one featured tier at most', async () => {
		const { setAttributes } = renderEdit();

		await openPanel('Refresh');
		await userEvent.click(
			within(screen.getByTestId('sidebar')).getByRole('checkbox', {
				name: 'Featured',
			})
		);

		const { tiers } = setAttributes.mock.calls[0][0];
		expect(tiers.map((tier) => tier.featured)).toEqual([true, false]);
	});

	it('edits included items one per line', async () => {
		const { setAttributes } = renderEdit({
			tiers: [{ ...TIERS[0], features: [] }],
		});

		await openPanel('Refresh');
		await userEvent.type(
			screen.getByRole('textbox', { name: 'Included' }),
			'A'
		);

		expect(setAttributes).toHaveBeenLastCalledWith({
			tiers: [{ ...TIERS[0], features: ['A'] }],
		});
	});

	it('adds an empty tier, up to the limit', async () => {
		const { setAttributes } = renderEdit();

		await userEvent.click(
			screen.getByRole('button', { name: 'Add a tier' })
		);

		expect(setAttributes.mock.calls[0][0].tiers).toHaveLength(3);

		renderEdit({ tiers: Array(MAX_TIERS).fill(TIERS[0]) });
		expect(
			screen.getAllByRole('button', { name: 'Add a tier' })
		).toHaveLength(1);
	});

	it('deletes a tier by name', async () => {
		const { setAttributes } = renderEdit();

		await openPanel('Refresh');
		await userEvent.click(
			screen.getByRole('button', { name: 'Delete: Refresh' })
		);

		expect(setAttributes).toHaveBeenCalledWith({ tiers: [TIERS[1]] });
	});

	it('names the service for structured data', async () => {
		const { setAttributes } = renderEdit({ service: '' });

		await userEvent.type(
			screen.getByRole('textbox', { name: 'Service name' }),
			'K'
		);

		expect(setAttributes).toHaveBeenLastCalledWith({ service: 'K' });
	});
});

describe('price tier helpers', () => {
	it.each([
		['18000', 18000],
		['$18,000', 18000],
		['', 0],
		['about ten', 0],
	])('reads "%s" as %d dollars', (value, dollars) => {
		expect(toDollars(value)).toBe(dollars);
	});

	it('shows a tier only with a name and a range that runs upwards from above zero', () => {
		expect(isShown(TIERS[0])).toBe(true);
		expect(isShown({ ...TIERS[0], name: ' ' })).toBe(false);
		expect(isShown({ ...TIERS[0], low: 0 })).toBe(false);
		expect(isShown({ ...TIERS[0], high: 17999 })).toBe(false);
		expect(isShown({ ...TIERS[0], high: 18000 })).toBe(true);
	});

	it('clears every featured flag when the featured tier is switched off', () => {
		expect(
			setFeatured(TIERS, 1, false).map((tier) => tier.featured)
		).toEqual([false, false]);
	});

	describe('linked to the price book', () => {
		beforeEach(() => {
			window.alderFinchTierPrices = {
				kitchen: {
					title: 'Kitchen remodels',
					prices: [{ low: 20000, high: 31000 }],
				},
			};
		});

		afterEach(() => {
			delete window.alderFinchTierPrices;
		});

		it('shows the price book prices by position and drops tiers it has no price for', () => {
			renderEdit({ projectType: 'kitchen' });

			expect(screen.getByText('$20k–$31k')).toBeInTheDocument();
			expect(
				screen.queryByText('Remodel', { selector: 'h3' })
			).toBeNull();
		});

		it('replaces the price fields with where the price comes from', async () => {
			renderEdit({ projectType: 'kitchen' });

			await openPanel('Refresh');
			expect(
				screen.queryByRole('textbox', { name: 'From (whole dollars)' })
			).toBeNull();
			expect(
				screen.getByText('Price from the price book: $20k–$31k')
			).toBeInTheDocument();
		});

		it('links a block from the Prices list', async () => {
			const { setAttributes } = renderEdit();

			await userEvent.selectOptions(
				screen.getByRole('combobox', { name: 'Prices' }),
				'kitchen'
			);

			expect(setAttributes).toHaveBeenCalledWith({
				projectType: 'kitchen',
			});
		});

		it('puts each price on the tier in the same position', () => {
			expect(
				withLinkedPrices(TIERS, { prices: [{ low: 1, high: 2 }] }).map(
					(tier) => [tier.low, tier.high]
				)
			).toEqual([
				[1, 2],
				[0, 0],
			]);
			expect(withLinkedPrices(TIERS, null)).toBe(TIERS);
		});
	});
});
