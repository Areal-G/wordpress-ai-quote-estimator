/**
 * Internal dependencies
 */
import icons from '../../assets/icons.json';

const ALLOWED = {
	path: ['d'],
	circle: ['cx', 'cy', 'r'],
	rect: ['width', 'height', 'rx'],
};

/**
 * Names of the icons the theme ships, for icon pickers.
 */
export const ICON_NAMES = Object.keys(icons);

/**
 * A decorative inline SVG from assets/icons.json, the same file the PHP templates read.
 *
 * @param {Object} props
 * @param {string} props.name Icon name.
 * @param {number} props.size Width and height in pixels.
 * @return {Element|null} The icon, or null for an unknown name.
 */
export default function Icon({ name, size = 24 }) {
	const definition = icons[name];
	if (!definition) {
		return null;
	}

	return (
		<svg
			className={`af-icon af-icon--${name}`}
			width={size}
			height={size}
			viewBox={definition.viewBox}
			aria-hidden="true"
			focusable="false"
		>
			{definition.elements.map((element, index) => {
				const Tag = element.tag;
				if (!ALLOWED[Tag]) {
					return null;
				}
				const attributes = Object.fromEntries(
					ALLOWED[Tag].filter((key) => key in element).map((key) => [
						key,
						element[key],
					])
				);
				return (
					<Tag
						key={index}
						className={element.class}
						{...attributes}
					/>
				);
			})}
		</svg>
	);
}
