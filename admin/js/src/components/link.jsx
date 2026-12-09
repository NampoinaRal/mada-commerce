/**
 * Internal dependencies
 */
import { navigate, routeUrl } from '../router';

/**
 * Link to a view of the current page. A plain click stays in the application; a click with a modifier key opens
 * the URL as usual, for example in a new tab.
 *
 * @param {Object} props
 * @param {Object} props.to       Arguments of the view.
 * @param {Object} props.children Content.
 * @return {Element} Element.
 */
export default function Link( { to, children, ...props } ) {
	const onClick = ( event ) => {
		if (
			event.button !== 0 ||
			event.metaKey ||
			event.ctrlKey ||
			event.shiftKey ||
			event.altKey
		) {
			return;
		}
		event.preventDefault();
		navigate( to );
	};

	return (
		<a { ...props } href={ routeUrl( to ) } onClick={ onClick }>
			{ children }
		</a>
	);
}
