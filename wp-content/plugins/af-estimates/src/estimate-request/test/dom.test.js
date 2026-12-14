import { describe, expect, it, vi } from 'vitest';

import { el, fill, focusElement } from '../lib/dom';

describe('el', () => {
	it('builds elements with attributes, text and listeners', () => {
		const onClick = vi.fn();
		const button = el(
			'button',
			{
				type: 'button',
				className: 'af-button',
				dataset: { action: 'retry' },
				disabled: false,
				hidden: null,
				onClick,
			},
			'Try ',
			['again']
		);

		button.click();

		expect(button.outerHTML).toBe(
			'<button type="button" class="af-button" data-action="retry">Try again</button>'
		);
		expect(onClick).toHaveBeenCalledTimes(1);
	});

	it('never parses text as HTML', () => {
		const node = el('p', { text: '<img src=x onerror=alert(1)>' });
		expect(node.querySelector('img')).toBeNull();
		expect(node.textContent).toBe('<img src=x onerror=alert(1)>');
	});
});

describe('fill', () => {
	it('puts nodes in numbered placeholders, in the translated order', () => {
		const time = el('strong', { text: '3:40 PM' });
		const pieces = fill('Ask again at %1$s, ref %2$s.', time, 'AF-1');
		expect(pieces).toEqual(['Ask again at ', time, ', ref ', 'AF-1', '.']);

		const reordered = fill('%2$s: %1$s', 'one', 'two');
		expect(reordered).toEqual(['two', ': ', 'one']);
	});
});

describe('focusElement', () => {
	it('makes a heading focusable and focuses it', () => {
		const heading = el('h2', { text: 'Your estimate' });
		document.body.append(heading);
		focusElement(heading);
		expect(heading).toHaveAttribute('tabindex', '-1');
		expect(heading).toHaveFocus();
	});
});
