/**
 * WordPress dependencies
 */
import { useEffect } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { setNavigationGuard } from '../router';

/**
 * Asks before leaving the page or the view while changes are not saved.
 *
 * @param {boolean} isDirty Whether there are unsaved changes.
 * @param {string}  message Question asked before leaving the view.
 */
export function useUnsavedChangesGuard( isDirty, message ) {
	useEffect( () => {
		if ( ! isDirty ) {
			setNavigationGuard( null );
			return;
		}

		setNavigationGuard( message );
		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );

		return () => {
			setNavigationGuard( null );
			window.removeEventListener( 'beforeunload', warn );
		};
	}, [ isDirty, message ] );
}
