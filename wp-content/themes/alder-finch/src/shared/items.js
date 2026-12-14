/**
 * Immutable helpers for the lists that blocks keep in their attributes.
 */

/**
 * A copy of the list with one item's fields changed.
 *
 * @template T
 * @param {T[]}        items   The list.
 * @param {number}     index   Position of the item to change.
 * @param {Partial<T>} changes Fields to set.
 * @return {T[]} The new list.
 */
export function updateItem(items, index, changes) {
	return items.map((item, position) =>
		position === index ? { ...item, ...changes } : item
	);
}

/**
 * A copy of the list without one item.
 *
 * @template T
 * @param {T[]}    items The list.
 * @param {number} index Position of the item to drop.
 * @return {T[]} The new list.
 */
export function withoutItem(items, index) {
	return items.filter((item, position) => position !== index);
}

/**
 * A copy of the list with one item moved. Moves past either end leave the list as it is.
 *
 * @template T
 * @param {T[]}    items The list.
 * @param {number} from  Current position.
 * @param {number} to    New position.
 * @return {T[]} The new list.
 */
export function moveItem(items, from, to) {
	if (to < 0 || to >= items.length || from === to) {
		return items;
	}

	const next = [...items];
	const [moved] = next.splice(from, 1);
	next.splice(to, 0, moved);

	return next;
}
