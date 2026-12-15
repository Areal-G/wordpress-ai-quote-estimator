/**
 * WordPress dependencies
 */
import { speak } from '@wordpress/a11y';
import { useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { moveItem, withoutItem } from './items';

const FIELDS =
	'[contenteditable="true"], input:not([type="hidden"]), textarea, select, button';

/**
 * Runs after React has applied the change, so the rows are in their new places.
 *
 * @param {() => void} callback What to do.
 */
function afterRender(callback) {
	window.setTimeout(callback, 0);
}

/**
 * A list kept in a block attribute, with what keyboard and screen-reader users need when it changes: a key per
 * item that follows the item through moves, deletes and adds (so React keeps each row's DOM and state), focus
 * that lands where the change happened, and a spoken message for each change.
 *
 * Rows mark themselves with rowProps( index ), in the sidebar and in the canvas. The buttons from ItemActions
 * carry data-af-action, and the button that adds an item carries data-af-add, so focus can find them after the
 * list re-renders. containerRef goes on an element in the sidebar and canvasRef on the block's wrapper.
 *
 * @template T
 * @param {T[]}                                items           The list.
 * @param {(next: T[]) => void}                setItems        Saves a new list.
 * @param {Object}                             options
 * @param {(item: T, index: number) => string} options.nameOf  What an item is called, for the messages.
 * @param {T}                                  options.newItem An empty item for add().
 * @return {Object} keys, rowProps, move, remove, add, containerRef and canvasRef.
 */
export default function useItemList(items, setItems, { nameOf, newItem }) {
	const keys = useRef([]);
	const nextKey = useRef(0);
	const containerRef = useRef(null);
	const canvasRef = useRef(null);

	const makeKey = () => `item-${(nextKey.current += 1)}`;

	// An undo or a change made elsewhere can change the length without going through this hook; keep the keys
	// that still fit and make new ones for the rest.
	if (keys.current.length !== items.length) {
		keys.current = items.map(
			(item, index) => keys.current[index] ?? makeKey()
		);
	}

	// The rows can sit in the canvas, which the editor draws in an iframe, and in the sidebar. Look in the
	// canvas first (that is where a new item's fields are), then the sidebar list, then their whole documents.
	const find = (selector) => {
		const elements = [canvasRef.current, containerRef.current].filter(
			Boolean
		);
		const roots = [
			...elements,
			...new Set(elements.map((element) => element.ownerDocument)),
		];
		for (const root of roots) {
			const found = root.querySelector(selector);
			if (found) {
				return found;
			}
		}
		return null;
	};

	const inRow = (key, selector) =>
		selector
			.split(',')
			.map((part) => `[data-af-key="${key}"] ${part.trim()}`)
			.join(', ');

	const focusLater = (selector) => {
		afterRender(() => find(selector)?.focus());
	};

	/**
	 * Moves an item and keeps focus on the same button, now on the item's new row.
	 *
	 * @param {number} from   Current position.
	 * @param {number} to     New position.
	 * @param {string} action The button used: "up" or "down".
	 */
	const move = (from, to, action) => {
		if (to < 0 || to >= items.length) {
			return;
		}
		const key = keys.current[from];
		keys.current = moveItem(keys.current, from, to);
		setItems(moveItem(items, from, to));
		focusLater(inRow(key, `[data-af-action="${action}"]`));
		speak(
			sprintf(
				/* translators: 1: item name. 2: new position. 3: number of items. */
				__('%1$s moved to position %2$d of %3$d.', 'alder-finch'),
				nameOf(items[from], from),
				to + 1,
				items.length
			)
		);
	};

	/**
	 * Deletes an item. Focus goes to the row before it (or the new first row), never to another Delete button,
	 * and to the add button when the list is empty.
	 *
	 * @param {number} index Position of the item.
	 */
	const remove = (index) => {
		const name = nameOf(items[index], index);
		const remaining = withoutItem(keys.current, index);
		const neighbor = remaining[Math.max(0, index - 1)];
		keys.current = remaining;
		setItems(withoutItem(items, index));

		focusLater(
			neighbor
				? inRow(neighbor, '[data-af-action="up"]')
				: '[data-af-add]'
		);
		speak(
			sprintf(
				/* translators: %s: item name. */
				__('%s deleted. Undo with Ctrl+Z.', 'alder-finch'),
				name
			)
		);
	};

	/**
	 * Adds an item at the end, empty unless one is given, and puts focus in its first field.
	 *
	 * @param {T} item The item to add.
	 */
	const add = (item = newItem) => {
		const key = makeKey();
		keys.current = [...keys.current, key];
		setItems([...items, { ...item }]);
		focusLater(inRow(key, FIELDS));
		speak(
			sprintf(
				/* translators: %s: item name, for example "Question 3". */
				__('%s added.', 'alder-finch'),
				nameOf(item, items.length)
			)
		);
	};

	return {
		keys: keys.current,
		containerRef,
		canvasRef,
		rowProps: (index) => ({ 'data-af-key': keys.current[index] }),
		move,
		remove,
		add,
	};
}
