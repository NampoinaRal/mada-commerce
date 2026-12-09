/**
 * WordPress dependencies
 */
import { Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import Catalog from './screens/catalog';
import MembersScreen from './screens/members/members-screen';
import Overview from './screens/overview';
import Settings from './screens/settings';

/**
 * Screens by name, as declared by `Admin_App::pages()`.
 */
export const SCREENS = {
	overview: Overview,
	catalog: Catalog,
	settings: Settings,
	members: MembersScreen,
};

/**
 * Shows the screen of the current page.
 *
 * @param {Object} props
 * @param {string} props.screen Screen name.
 * @return {Element} Element.
 */
export default function App( { screen } ) {
	const Component = SCREENS[ screen ];

	if ( ! Component ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ __(
					'This screen is not available. Reload the page.',
					'mada-commerce'
				) }
			</Notice>
		);
	}

	return <Component />;
}
