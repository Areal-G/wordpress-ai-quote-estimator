/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeAll, describe, expect, it, vi } from 'vitest';

/**
 * WordPress dependencies
 */
import { store as blockEditorStore } from '@wordpress/block-editor';
import { dispatch } from '@wordpress/data';

/**
 * Internal dependencies
 */
import Edit, { fromMedia, previewUrl } from './edit';
import { TEST_MEDIA } from '../../test/block-editor';

vi.mock('@wordpress/block-editor', async () =>
	(await import('../../test/block-editor')).blockEditorMock()
);

beforeAll(() => {
	dispatch(blockEditorStore).updateSettings({
		alderFinchImages: {
			rustic: 'https://example.test/theme/rustic-480.webp',
		},
	});
});

const openPanel = (name) =>
	userEvent.click(screen.getByRole('button', { name }));

const ITEMS = [
	{
		image: 'rustic',
		alt: 'Farmhouse kitchen',
		title: 'Farmhouse, Proctor District',
		meta: 'Remodel · 7 weeks',
		wide: true,
	},
	{
		image: '',
		id: 7,
		url: 'https://example.test/uploads/bath.webp',
		alt: 'Bath',
		title: '',
		meta: '',
	},
	{ image: 'missing', alt: '', title: 'No photo', meta: '' },
];

function renderEdit(attributes = {}) {
	const setAttributes = vi.fn();
	const view = render(
		<Edit
			attributes={{
				layout: 'grid',
				priority: false,
				items: ITEMS,
				...attributes,
			}}
			setAttributes={setAttributes}
		/>
	);
	return { setAttributes, ...view };
}

describe('project gallery editor', () => {
	it('previews theme photos and library photos with their descriptions', () => {
		renderEdit();

		expect(
			screen.getByRole('img', { name: 'Farmhouse kitchen' })
		).toHaveAttribute('src', 'https://example.test/theme/rustic-480.webp');
		expect(screen.getByRole('img', { name: 'Bath' })).toHaveAttribute(
			'src',
			'https://example.test/uploads/bath.webp'
		);
		expect(screen.getByText('No photo yet')).toBeInTheDocument();
	});

	it('names untitled projects by position', () => {
		renderEdit();

		expect(screen.getAllByText('Project 2')).toHaveLength(2);
	});

	it('lets wide photos span two columns only in the mosaic', async () => {
		const { container, rerender } = renderEdit();
		await openPanel('No photo');
		expect(container.querySelector('.is-wide')).toBeNull();
		expect(
			screen.queryByRole('checkbox', { name: 'Span two columns' })
		).not.toBeInTheDocument();

		rerender(
			<Edit
				attributes={{ layout: 'mosaic', priority: false, items: ITEMS }}
				setAttributes={vi.fn()}
			/>
		);
		expect(container.querySelector('.is-wide')).not.toBeNull();
		expect(
			screen.getByRole('checkbox', { name: 'Span two columns' })
		).toBeInTheDocument();
	});

	it('adds a project from the media library, titled after the photo', async () => {
		const { setAttributes } = renderEdit({ items: [] });

		await userEvent.click(
			screen.getByRole('button', { name: 'Add a project' })
		);

		expect(setAttributes).toHaveBeenCalledWith({
			items: [
				{
					title: 'Galley kitchen, Fircrest',
					meta: '',
					wide: false,
					image: '',
					id: 42,
					url: 'https://example.test/uploads/kitchen-300.webp',
					alt: 'A finished kitchen',
				},
			],
		});
	});

	it('replaces a theme photo with a library photo', async () => {
		const { setAttributes } = renderEdit({ items: [ITEMS[0]] });

		await openPanel('Farmhouse, Proctor District');
		await userEvent.click(
			screen.getByRole('button', { name: 'Replace photo' })
		);

		expect(setAttributes.mock.calls[0][0].items[0]).toMatchObject({
			image: '',
			id: 42,
			title: 'Farmhouse, Proctor District',
		});
	});

	it('edits the photo description', async () => {
		const { setAttributes } = renderEdit({
			items: [{ ...ITEMS[0], alt: '' }],
		});

		await openPanel('Farmhouse, Proctor District');
		await userEvent.type(
			screen.getByRole('textbox', { name: 'Photo description' }),
			'K'
		);

		expect(setAttributes.mock.calls.at(-1)[0].items[0].alt).toBe('K');
	});

	it('can load the first photo straight away', async () => {
		const { setAttributes } = renderEdit();

		await userEvent.click(
			screen.getByRole('checkbox', {
				name: 'First photo is the top of the page',
			})
		);

		expect(setAttributes).toHaveBeenCalledWith({ priority: true });
	});
});

describe('gallery helpers', () => {
	it('prefers the medium size of a library photo', () => {
		expect(fromMedia(TEST_MEDIA).url).toBe(
			'https://example.test/uploads/kitchen-300.webp'
		);
		expect(fromMedia({ id: 1, url: 'full.webp' })).toEqual({
			image: '',
			id: 1,
			url: 'full.webp',
			alt: '',
		});
	});

	it('finds no preview for an unknown theme photo', () => {
		expect(previewUrl({ image: 'nope' }, {})).toBe('');
		expect(previewUrl({ image: '' }, {})).toBe('');
	});
});
