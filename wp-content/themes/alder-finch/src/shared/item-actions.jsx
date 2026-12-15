/**
 * WordPress dependencies
 */
import { Button, Flex } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Move up, move down and delete buttons for one item in a block's list.
 *
 * @param {Object}                               props
 * @param {number}                               props.index    Position of the item.
 * @param {number}                               props.count    Number of items in the list.
 * @param {string}                               props.label    What the item is called, so each button's name says which item it acts on.
 * @param {(to: number, action: string) => void} props.onMove   Called with the new position and the button used
 *                                                              ("up" or "down"), so focus can return to it.
 * @param {() => void}                           props.onDelete Called to drop the item.
 * @return {Element} The buttons.
 */
export default function ItemActions({ index, count, label, onMove, onDelete }) {
	const actions = [
		{
			action: 'up',
			text: __('Move up', 'alder-finch'),
			disabled: index === 0,
			onClick: () => onMove(index - 1, 'up'),
		},
		{
			action: 'down',
			text: __('Move down', 'alder-finch'),
			disabled: index === count - 1,
			onClick: () => onMove(index + 1, 'down'),
		},
		{
			action: 'delete',
			text: __('Delete', 'alder-finch'),
			disabled: false,
			destructive: true,
			onClick: onDelete,
		},
	];

	return (
		<Flex justify="flex-start" gap={1} wrap>
			{actions.map((action) => (
				<Button
					key={action.action}
					data-af-action={action.action}
					variant="secondary"
					size="small"
					isDestructive={action.destructive}
					disabled={action.disabled}
					accessibleWhenDisabled
					aria-label={sprintf(
						/* translators: 1: action, for example "Move up". 2: item name. */
						__('%1$s: %2$s', 'alder-finch'),
						action.text,
						label
					)}
					onClick={action.onClick}
				>
					{action.text}
				</Button>
			))}
		</Flex>
	);
}
