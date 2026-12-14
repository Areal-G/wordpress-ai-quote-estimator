/**
 * A small element builder for the view script. Text always goes in as text
 * nodes, never as HTML, so nothing from an answer can inject markup.
 */

/**
 * @param {string}                 tag      Element name.
 * @param {Object}                 [props]  Attributes; `className`, `text`, `dataset`,
 *                                          and `on<Event>` listeners are handled specially.
 *                                          `false`, `null` and `undefined` values are left out.
 * @param {...(Node|string|Array)} children Child nodes or strings, nested arrays allowed.
 * @return {HTMLElement} The element.
 */
export function el(tag, props = {}, ...children) {
	const node = document.createElement(tag);

	for (const [name, value] of Object.entries(props)) {
		if (value === false || value === null || value === undefined) {
			continue;
		}
		if ('className' === name) {
			node.className = value;
		} else if ('text' === name) {
			node.textContent = value;
		} else if ('dataset' === name) {
			Object.assign(node.dataset, value);
		} else if (/^on[A-Z]/.test(name)) {
			node.addEventListener(name.slice(2).toLowerCase(), value);
		} else {
			node.setAttribute(name, true === value ? '' : String(value));
		}
	}

	node.append(
		...children
			.flat(Infinity)
			.filter(
				(child) =>
					child !== false && child !== null && child !== undefined
			)
	);

	return node;
}

/**
 * Splits a translated sentence on its numbered placeholders (`%1$s`, `%2$s`)
 * and puts nodes in their place, so parts of it can be bold or links while
 * translators keep control of the word order.
 *
 * @param {string}           template Translated text with `%1$s`-style placeholders.
 * @param {...(Node|string)} parts    What goes in each placeholder, in number order.
 * @return {Array<Node|string>} Pieces to append.
 */
export function fill(template, ...parts) {
	return template
		.split(/(%\d+\$s)/)
		.filter((piece) => '' !== piece)
		.map((piece) => {
			const match = /^%(\d+)\$s$/.exec(piece);
			return match ? parts[Number(match[1]) - 1] : piece;
		});
}

/**
 * Moves keyboard focus to an element that is not normally focusable, such as
 * a heading, so screen readers start reading from the new content.
 *
 * @param {HTMLElement|null} node Element to focus.
 */
export function focusElement(node) {
	if (!node) {
		return;
	}
	if (!node.hasAttribute('tabindex') && node.tabIndex < 0) {
		node.setAttribute('tabindex', '-1');
	}
	node.focus();
}
