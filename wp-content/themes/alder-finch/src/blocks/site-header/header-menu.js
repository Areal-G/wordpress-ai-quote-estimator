/**
 * Behaviour of the site header: the Services panel, the phone menu and the compact bar after scrolling.
 *
 * Each part is a small function that takes its elements, so it can be tested on its own.
 */

/**
 * How long the pointer rests on Services before the panel opens, so passing over it does nothing.
 */
export const OPEN_DELAY = 150;

/**
 * How long the panel stays open after the pointer leaves, so a slightly wobbly path to a card still works.
 */
export const CLOSE_DELAY = 300;

/**
 * A click soon after a hover opened the panel confirms it, instead of closing it again.
 */
export const HOVER_CLICK_GRACE = 600;

/**
 * Width from which the desktop bar replaces the phone menu. Matches the stylesheet.
 */
export const DESKTOP_QUERY = '(min-width: 1024px)';

const FOCUSABLE = 'a[href], button:not([disabled]), input, select, textarea';

/**
 * What each menu hands back, for tests and teardown.
 *
 * @typedef {Object} MenuControls
 * @property {() => void}    open    Opens the menu.
 * @property {() => void}    close   Closes the menu.
 * @property {() => boolean} isOpen  Whether the menu is open.
 * @property {() => void}    destroy Removes every listener.
 */

/**
 * The Services button and its panel: click or Enter toggles, hover opens after a short delay (mouse only),
 * Esc closes and returns focus to the button, a click outside or focus leaving closes.
 *
 * @param {HTMLElement}  item        The list item holding the button and the panel.
 * @param {Object}       options
 * @param {() => number} options.now Current time in milliseconds.
 * @return {MenuControls} Controls, for tests and teardown.
 */
export function createServicesMenu(item, { now = () => Date.now() } = {}) {
	const button = item.querySelector('[data-af-services-toggle]');
	const doc = item.ownerDocument;
	let timer = null;
	let hoverOpenedAt = null;

	const isOpen = () => button.getAttribute('aria-expanded') === 'true';
	const clearTimer = () => {
		window.clearTimeout(timer);
		timer = null;
	};

	const open = () => {
		clearTimer();
		button.setAttribute('aria-expanded', 'true');
		item.classList.add('is-open');
	};

	const close = ({ returnFocus = false } = {}) => {
		clearTimer();
		hoverOpenedAt = null;
		button.setAttribute('aria-expanded', 'false');
		item.classList.remove('is-open');
		if (returnFocus) {
			button.focus();
		}
	};

	const onClick = () => {
		const openedByHoverJustNow =
			hoverOpenedAt !== null && now() - hoverOpenedAt < HOVER_CLICK_GRACE;
		if (isOpen() && !openedByHoverJustNow) {
			close();
			return;
		}
		hoverOpenedAt = null;
		open();
	};

	const onPointerEnter = (event) => {
		if (event.pointerType !== 'mouse') {
			return;
		}
		clearTimer();
		if (!isOpen()) {
			timer = window.setTimeout(() => {
				open();
				hoverOpenedAt = now();
			}, OPEN_DELAY);
		}
	};

	const onPointerLeave = (event) => {
		if (event.pointerType !== 'mouse') {
			return;
		}
		clearTimer();
		if (isOpen()) {
			timer = window.setTimeout(() => close(), CLOSE_DELAY);
		}
	};

	const onKeyDown = (event) => {
		if (event.key === 'Escape' && isOpen()) {
			event.preventDefault();
			close({ returnFocus: item.contains(doc.activeElement) });
		}
	};

	const onPointerDown = (event) => {
		if (isOpen() && !item.contains(event.target)) {
			close();
		}
	};

	const onFocusOut = (event) => {
		if (isOpen() && !item.contains(event.relatedTarget)) {
			close();
		}
	};

	button.addEventListener('click', onClick);
	item.addEventListener('pointerenter', onPointerEnter);
	item.addEventListener('pointerleave', onPointerLeave);
	item.addEventListener('focusout', onFocusOut);
	doc.addEventListener('keydown', onKeyDown);
	doc.addEventListener('pointerdown', onPointerDown);

	return {
		open,
		close,
		isOpen,
		destroy() {
			clearTimer();
			button.removeEventListener('click', onClick);
			item.removeEventListener('pointerenter', onPointerEnter);
			item.removeEventListener('pointerleave', onPointerLeave);
			item.removeEventListener('focusout', onFocusOut);
			doc.removeEventListener('keydown', onKeyDown);
			doc.removeEventListener('pointerdown', onPointerDown);
		},
	};
}

/**
 * The phone menu: the toggle opens a full-screen panel, locks the page behind it and keeps keyboard focus
 * between the toggle and the panel's links. Esc closes and returns focus to the toggle.
 *
 * @param {HTMLElement} header        The header, which gets the is-menu-open class.
 * @param {HTMLElement} toggle        The menu button.
 * @param {HTMLElement} panel         The panel it controls.
 * @param {Object}      options
 * @param {Object}      options.media A MediaQueryList for the desktop width; the menu closes when it starts matching.
 * @return {MenuControls} Controls, for tests and teardown.
 */
export function createPhoneMenu(header, toggle, panel, { media } = {}) {
	const doc = header.ownerDocument;
	const root = doc.documentElement;

	const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';
	const stops = () => [toggle, ...panel.querySelectorAll(FOCUSABLE)];

	const open = () => {
		panel.hidden = false;
		toggle.setAttribute('aria-expanded', 'true');
		header.classList.add('is-menu-open');
		root.classList.add('af-scroll-lock');
	};

	const close = ({ returnFocus = false } = {}) => {
		panel.hidden = true;
		toggle.setAttribute('aria-expanded', 'false');
		header.classList.remove('is-menu-open');
		root.classList.remove('af-scroll-lock');
		if (returnFocus) {
			toggle.focus();
		}
	};

	const onToggle = () => (isOpen() ? close() : open());

	const onKeyDown = (event) => {
		if (!isOpen()) {
			return;
		}
		if (event.key === 'Escape') {
			event.preventDefault();
			close({ returnFocus: true });
			return;
		}
		if (event.key !== 'Tab') {
			return;
		}

		const all = stops();
		const first = all[0];
		const last = all[all.length - 1];
		const active = doc.activeElement;
		const inside = all.includes(active);

		if (event.shiftKey && (active === first || !inside)) {
			event.preventDefault();
			last.focus();
		} else if (!event.shiftKey && (active === last || !inside)) {
			event.preventDefault();
			first.focus();
		}
	};

	const onPanelClick = (event) => {
		if (event.target.closest('a')) {
			close();
		}
	};

	const onMediaChange = (event) => {
		if (event.matches && isOpen()) {
			close();
		}
	};

	toggle.addEventListener('click', onToggle);
	panel.addEventListener('click', onPanelClick);
	doc.addEventListener('keydown', onKeyDown);
	media?.addEventListener('change', onMediaChange);

	return {
		open,
		close,
		isOpen,
		destroy() {
			toggle.removeEventListener('click', onToggle);
			panel.removeEventListener('click', onPanelClick);
			doc.removeEventListener('keydown', onKeyDown);
			media?.removeEventListener('change', onMediaChange);
		},
	};
}

/**
 * Marks the header as scrolled once the contact strip has left the screen, which turns the bar compact.
 * An observer is used instead of a scroll listener so nothing runs while the page scrolls.
 *
 * @param {HTMLElement}                 header   The header, which gets the is-scrolled class.
 * @param {HTMLElement}                 strip    The contact strip at the top of the header.
 * @param {typeof IntersectionObserver} Observer IntersectionObserver, or a stand-in in tests.
 * @return {() => void} Stops watching.
 */
export function watchStrip(
	header,
	strip,
	Observer = window.IntersectionObserver
) {
	if (!strip || typeof Observer !== 'function') {
		return () => {};
	}

	// The strip ends exactly at the top edge once scrolled away, and an edge counts as intersecting; the
	// one-pixel margin makes "just gone" count as gone.
	const observer = new Observer(
		([entry]) => {
			header.classList.toggle('is-scrolled', !entry.isIntersecting);
		},
		{ rootMargin: '-1px 0px 0px 0px' }
	);
	observer.observe(strip);

	return () => observer.disconnect();
}

/**
 * Wires every part of one header.
 *
 * @param {HTMLElement} header The element with data-af-header.
 */
export function initHeader(header) {
	const services = header.querySelector('[data-af-services]');
	const toggle = header.querySelector('[data-af-menu-toggle]');
	const panel = header.querySelector('[data-af-menu-panel]');
	const win = header.ownerDocument.defaultView;

	if (services) {
		createServicesMenu(services);
	}
	if (toggle && panel) {
		createPhoneMenu(header, toggle, panel, {
			media: win.matchMedia?.(DESKTOP_QUERY),
		});
	}
	watchStrip(
		header,
		header.querySelector('[data-af-strip]'),
		win.IntersectionObserver
	);
	header.classList.add('is-ready');
}
