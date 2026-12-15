/**
 * External dependencies
 */
import { fireEvent, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import {
	CLOSE_DELAY,
	HOVER_CLICK_GRACE,
	OPEN_DELAY,
	createPhoneMenu,
	createServicesMenu,
	inertOutside,
	initHeader,
	measureStrip,
	watchStrip,
} from './header-menu';

// The header as render.php prints it, cut down to the parts the script uses.
const HEADER = `
	<header data-af-header>
		<div data-af-strip>Licensed, bonded and insured</div>
		<nav aria-label="Main">
			<ul>
				<li data-af-services>
					<button type="button" aria-expanded="false" aria-controls="af-services-panel" data-af-services-toggle>Services</button>
					<div id="af-services-panel">
						<a href="/kitchen-remodels/">Kitchen remodels</a>
						<a href="/bathroom-remodels/">Bathroom remodels</a>
					</div>
				</li>
				<li><a href="/our-work/">Our work</a></li>
			</ul>
		</nav>
		<button type="button" aria-expanded="false" aria-controls="af-phone-menu" data-af-menu-toggle>Open menu</button>
		<div id="af-phone-menu" hidden data-af-menu-panel>
			<a href="/kitchen-remodels/">Kitchen remodels</a>
			<a href="/about/">About</a>
			<a href="tel:+12535550142">Call (253) 555-0142</a>
		</div>
	</header>
	<main><a href="/elsewhere/">Somewhere else</a></main>
`;

const mounted = [];

function mount() {
	document.body.innerHTML = HEADER;
	return document.querySelector('[data-af-header]');
}

function services(options) {
	const menu = createServicesMenu(
		document.querySelector('[data-af-services]'),
		options
	);
	mounted.push(menu);
	return menu;
}

function phone(options) {
	const menu = createPhoneMenu(
		document.querySelector('[data-af-header]'),
		document.querySelector('[data-af-menu-toggle]'),
		document.querySelector('[data-af-menu-panel]'),
		options
	);
	mounted.push(menu);
	return menu;
}

const servicesButton = () =>
	document.querySelector('[data-af-services-toggle]');
const menuToggle = () => document.querySelector('[data-af-menu-toggle]');
const item = () => document.querySelector('[data-af-services]');

beforeEach(() => {
	mount();
});

afterEach(() => {
	mounted.splice(0).forEach((menu) => menu.destroy());
	document.documentElement.className = '';
	vi.useRealTimers();
});

describe('Services menu', () => {
	it('opens and closes from the button, keeping aria-expanded in step', async () => {
		services();

		await userEvent.click(servicesButton());
		expect(servicesButton()).toHaveAttribute('aria-expanded', 'true');
		expect(item()).toHaveClass('is-open');

		await userEvent.click(servicesButton());
		expect(servicesButton()).toHaveAttribute('aria-expanded', 'false');
		expect(item()).not.toHaveClass('is-open');
	});

	it('opens with Enter and lets Tab reach the first service', async () => {
		services();
		servicesButton().focus();

		await userEvent.keyboard('{Enter}');
		await userEvent.tab();

		expect(servicesButton()).toHaveAttribute('aria-expanded', 'true');
		expect(
			screen.getAllByRole('link', { name: 'Kitchen remodels' })[0]
		).toHaveFocus();
	});

	it('closes on Esc and returns focus to the button', async () => {
		services();
		servicesButton().focus();
		await userEvent.keyboard('{Enter}');
		await userEvent.tab();

		await userEvent.keyboard('{Escape}');

		expect(servicesButton()).toHaveAttribute('aria-expanded', 'false');
		expect(servicesButton()).toHaveFocus();
	});

	it('leaves focus alone when Esc is pressed elsewhere on the page', async () => {
		const menu = services();
		menu.open();
		const elsewhere = screen.getByRole('link', {
			name: 'Somewhere else',
		});
		elsewhere.focus();

		await userEvent.keyboard('{Escape}');

		expect(menu.isOpen()).toBe(false);
		expect(elsewhere).toHaveFocus();
	});

	it('closes when the pointer goes down outside it', () => {
		const menu = services();
		menu.open();

		fireEvent.pointerDown(document.querySelector('main'));

		expect(menu.isOpen()).toBe(false);
	});

	it('stays open when the pointer goes down inside it', () => {
		const menu = services();
		menu.open();

		fireEvent.pointerDown(document.querySelector('#af-services-panel a'));

		expect(menu.isOpen()).toBe(true);
	});

	it('closes when keyboard focus leaves it', async () => {
		const menu = services();
		servicesButton().focus();
		await userEvent.keyboard('{Enter}');

		await userEvent.tab();
		await userEvent.tab();
		await userEvent.tab();

		expect(screen.getByRole('link', { name: 'Our work' })).toHaveFocus();
		expect(menu.isOpen()).toBe(false);
	});

	describe('hover', () => {
		beforeEach(() => {
			vi.useFakeTimers();
		});

		it('opens after a short delay, not at once', () => {
			const menu = services();

			fireEvent.pointerEnter(item(), { pointerType: 'mouse' });
			vi.advanceTimersByTime(OPEN_DELAY - 1);
			expect(menu.isOpen()).toBe(false);

			vi.advanceTimersByTime(1);
			expect(menu.isOpen()).toBe(true);
			expect(servicesButton()).toHaveAttribute('aria-expanded', 'true');
		});

		it('does nothing when the pointer only passes over', () => {
			const menu = services();

			fireEvent.pointerEnter(item(), { pointerType: 'mouse' });
			vi.advanceTimersByTime(OPEN_DELAY / 2);
			fireEvent.pointerLeave(item(), { pointerType: 'mouse' });
			vi.advanceTimersByTime(OPEN_DELAY * 4);

			expect(menu.isOpen()).toBe(false);
		});

		it('closes a while after the pointer leaves, unless it comes back', () => {
			const menu = services();
			menu.open();

			fireEvent.pointerLeave(item(), { pointerType: 'mouse' });
			vi.advanceTimersByTime(CLOSE_DELAY - 1);
			fireEvent.pointerEnter(item(), { pointerType: 'mouse' });
			vi.advanceTimersByTime(CLOSE_DELAY);
			expect(menu.isOpen()).toBe(true);

			fireEvent.pointerLeave(item(), { pointerType: 'mouse' });
			vi.advanceTimersByTime(CLOSE_DELAY);
			expect(menu.isOpen()).toBe(false);
		});

		it('ignores touch and pen, which open with a tap instead', () => {
			const menu = services();

			fireEvent.pointerEnter(item(), { pointerType: 'touch' });
			fireEvent.pointerEnter(item(), { pointerType: 'pen' });
			vi.advanceTimersByTime(OPEN_DELAY * 4);

			expect(menu.isOpen()).toBe(false);
		});

		it('treats a click right after a hover opened it as confirming, not closing', () => {
			let time = 1000;
			const menu = services({ now: () => time });

			fireEvent.pointerEnter(item(), { pointerType: 'mouse' });
			vi.advanceTimersByTime(OPEN_DELAY);
			time += HOVER_CLICK_GRACE - 1;
			fireEvent.click(servicesButton());
			expect(menu.isOpen()).toBe(true);

			fireEvent.click(servicesButton());
			expect(menu.isOpen()).toBe(false);
		});

		it('closes on a click well after a hover opened it', () => {
			let time = 1000;
			const menu = services({ now: () => time });

			fireEvent.pointerEnter(item(), { pointerType: 'mouse' });
			vi.advanceTimersByTime(OPEN_DELAY);
			time += HOVER_CLICK_GRACE;
			fireEvent.click(servicesButton());

			expect(menu.isOpen()).toBe(false);
		});
	});
});

describe('phone menu', () => {
	const panel = () => document.querySelector('[data-af-menu-panel]');

	it('opens the panel, marks the button expanded and locks the page', async () => {
		phone();

		await userEvent.click(menuToggle());

		expect(panel().hidden).toBe(false);
		expect(menuToggle()).toHaveAttribute('aria-expanded', 'true');
		expect(document.documentElement).toHaveClass('af-scroll-lock');
		expect(document.querySelector('[data-af-header]')).toHaveClass(
			'is-menu-open'
		);
	});

	it('makes the page behind the open menu inert, and gives it back on close', async () => {
		phone();
		const main = document.querySelector('main');

		await userEvent.click(menuToggle());
		expect(main.inert).toBe(true);
		expect(document.querySelector('[data-af-header]').inert).not.toBe(true);

		await userEvent.keyboard('{Escape}');
		expect(main.inert).toBe(false);
	});

	it('leaves alone what was inert before the menu opened', () => {
		const main = document.querySelector('main');
		main.inert = true;

		const restore = inertOutside(
			document.querySelector('[data-af-header]')
		);
		restore();

		expect(main.inert).toBe(true);
	});

	it('closes from the same button and unlocks the page', async () => {
		phone();

		await userEvent.click(menuToggle());
		await userEvent.click(menuToggle());

		expect(panel().hidden).toBe(true);
		expect(menuToggle()).toHaveAttribute('aria-expanded', 'false');
		expect(document.documentElement).not.toHaveClass('af-scroll-lock');
	});

	it('keeps Tab between the button and the panel links', async () => {
		phone();
		await userEvent.click(menuToggle());

		await userEvent.tab();
		expect(
			screen.getAllByRole('link', { name: 'Kitchen remodels' }).at(-1)
		).toHaveFocus();

		await userEvent.tab();
		await userEvent.tab();
		expect(
			screen.getByRole('link', { name: 'Call (253) 555-0142' })
		).toHaveFocus();

		await userEvent.tab();
		expect(menuToggle()).toHaveFocus();
	});

	it('wraps Shift+Tab from the button to the last link', async () => {
		phone();
		await userEvent.click(menuToggle());
		menuToggle().focus();

		await userEvent.tab({ shift: true });

		expect(
			screen.getByRole('link', { name: 'Call (253) 555-0142' })
		).toHaveFocus();
	});

	it('brings focus back in when it had escaped the menu', async () => {
		phone();
		await userEvent.click(menuToggle());
		screen.getByRole('link', { name: 'Somewhere else' }).focus();

		await userEvent.tab();

		expect(menuToggle()).toHaveFocus();
	});

	it('closes on Esc, unlocks the page and returns focus to the button', async () => {
		phone();
		await userEvent.click(menuToggle());
		await userEvent.tab();

		await userEvent.keyboard('{Escape}');

		expect(panel().hidden).toBe(true);
		expect(document.documentElement).not.toHaveClass('af-scroll-lock');
		expect(menuToggle()).toHaveFocus();
	});

	it('does not trap Tab while closed', async () => {
		phone();
		menuToggle().focus();

		await userEvent.tab();

		expect(
			screen.getByRole('link', { name: 'Somewhere else' })
		).toHaveFocus();
	});

	it('closes when a link in it is followed', async () => {
		phone();
		await userEvent.click(menuToggle());

		// jsdom cannot load another page, so the link's default action is
		// stopped once the click has reached the menu's own handler.
		const stayOnPage = (event) => event.preventDefault();
		window.addEventListener('click', stayOnPage);
		try {
			fireEvent.click(screen.getByRole('link', { name: 'About' }));
		} finally {
			window.removeEventListener('click', stayOnPage);
		}

		expect(panel().hidden).toBe(true);
		expect(document.documentElement).not.toHaveClass('af-scroll-lock');
	});

	it('closes when the window grows to the desktop layout', async () => {
		const listeners = [];
		const media = {
			addEventListener: (type, listener) => listeners.push(listener),
			removeEventListener: vi.fn(),
		};
		phone({ media });
		await userEvent.click(menuToggle());

		listeners.forEach((listener) => listener({ matches: true }));

		expect(panel().hidden).toBe(true);
		expect(document.documentElement).not.toHaveClass('af-scroll-lock');
	});
});

describe('compact bar after scrolling', () => {
	function stubObserver() {
		const instances = [];
		class Observer {
			constructor(callback, options) {
				this.callback = callback;
				this.options = options;
				this.disconnect = vi.fn();
				instances.push(this);
			}

			observe(target) {
				this.target = target;
			}
		}
		return { Observer, instances };
	}

	it('marks the header as scrolled once the strip has left the screen', () => {
		const header = document.querySelector('[data-af-header]');
		const { Observer, instances } = stubObserver();

		watchStrip(header, document.querySelector('[data-af-strip]'), Observer);

		expect(instances[0].target).toBe(
			document.querySelector('[data-af-strip]')
		);
		instances[0].callback([{ isIntersecting: false }]);
		expect(header).toHaveClass('is-scrolled');

		instances[0].callback([{ isIntersecting: true }]);
		expect(header).not.toHaveClass('is-scrolled');
	});

	it('counts a strip that ends exactly at the top edge as gone', () => {
		const { Observer, instances } = stubObserver();

		watchStrip(
			document.querySelector('[data-af-header]'),
			document.querySelector('[data-af-strip]'),
			Observer
		);

		expect(instances[0].options.rootMargin).toBe('-1px 0px 0px 0px');
	});

	it('stops watching when asked', () => {
		const { Observer, instances } = stubObserver();

		const stop = watchStrip(
			document.querySelector('[data-af-header]'),
			document.querySelector('[data-af-strip]'),
			Observer
		);
		stop();

		expect(instances[0].disconnect).toHaveBeenCalled();
	});

	it('does nothing without a strip or an observer', () => {
		const header = document.querySelector('[data-af-header]');

		expect(() => watchStrip(header, null)()).not.toThrow();
		expect(() =>
			watchStrip(header, header.firstElementChild, undefined)()
		).not.toThrow();
		expect(header).not.toHaveClass('is-scrolled');
	});
});

describe('strip height', () => {
	it('keeps the strip height on the sticky part, so larger text still scrolls the whole strip away', () => {
		const sticky = document.createElement('div');
		const strip = document.querySelector('[data-af-strip]');
		strip.getBoundingClientRect = () => ({ height: 52 });
		let callback;
		class Observer {
			constructor(onResize) {
				callback = onResize;
				this.disconnect = vi.fn();
			}

			observe() {}
		}

		const stop = measureStrip(sticky, strip, Observer);
		callback();
		expect(sticky.style.getPropertyValue('--af-strip-height')).toBe('52px');

		stop();
		expect(sticky.style.getPropertyValue('--af-strip-height')).toBe('');
	});

	it('does nothing without a sticky part or an observer', () => {
		const strip = document.querySelector('[data-af-strip]');

		expect(() => measureStrip(null, strip)()).not.toThrow();
		expect(() =>
			measureStrip(document.body, strip, undefined)()
		).not.toThrow();
	});
});

describe('initHeader', () => {
	it('wires both menus and marks the header ready, which turns off the hover fallback', async () => {
		const header = document.querySelector('[data-af-header]');

		initHeader(header);
		expect(header).toHaveClass('is-ready');

		await userEvent.click(servicesButton());
		expect(servicesButton()).toHaveAttribute('aria-expanded', 'true');

		await userEvent.click(menuToggle());
		expect(menuToggle()).toHaveAttribute('aria-expanded', 'true');
		expect(servicesButton()).toHaveAttribute('aria-expanded', 'false');

		await userEvent.keyboard('{Escape}');
	});
});
