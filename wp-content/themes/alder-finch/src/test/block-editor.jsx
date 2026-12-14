/**
 * Stand-ins for the parts of the block editor that only render inside a running editor, so block editors can be
 * tested on their own: the sidebar renders in place and the media library hands back one fixed image.
 */

/**
 * External dependencies
 */
import { vi } from 'vitest';

export const TEST_MEDIA = {
	id: 42,
	url: 'https://example.test/uploads/kitchen.webp',
	alt: 'A finished kitchen',
	title: 'Galley kitchen, Fircrest',
	sizes: { medium: { url: 'https://example.test/uploads/kitchen-300.webp' } },
};

/**
 * The block editor module with the sidebar and media library replaced.
 *
 * @return {Promise<Object>} Module for vi.mock.
 */
export async function blockEditorMock() {
	const actual = await vi.importActual('@wordpress/block-editor');

	return {
		...actual,
		InspectorControls: ({ children }) => (
			<div data-testid="sidebar">{children}</div>
		),
		MediaUploadCheck: ({ children }) => children,
		MediaUpload: ({ render, onSelect }) =>
			render({ open: () => onSelect(TEST_MEDIA) }),
	};
}
