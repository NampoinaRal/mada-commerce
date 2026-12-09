/**
 * Navigation inside a MadaCommerce page, kept in the URL so that links, reloads and the browser history work.
 *
 * WordPress already uses the `page` argument to choose the page: it is always kept.
 */

/**
 * WordPress dependencies
 */
import { useEffect, useMemo, useState } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';

const listeners = new Set();
let guard = null;

/**
 * Arguments of the current URL.
 *
 * @return {Object<string, string>} Arguments.
 */
function currentArgs() {
	return Object.fromEntries(
		new URLSearchParams( window.location.search ).entries()
	);
}

/**
 * URL of a view of the current page.
 *
 * @param {Object<string, string|number|undefined>} args Arguments; empty ones are left out.
 * @return {string} URL.
 */
export function routeUrl( args = {} ) {
	const query = { page: currentArgs().page };
	Object.entries( args ).forEach( ( [ key, value ] ) => {
		if ( value !== undefined && value !== null && value !== '' ) {
			query[ key ] = value;
		}
	} );

	return addQueryArgs( window.location.pathname, query );
}

/**
 * Sets a question asked before leaving the current view, such as unsaved changes, or null to ask nothing.
 *
 * @param {string|null} message Question.
 */
export function setNavigationGuard( message ) {
	guard = message;
}

/**
 * Opens a view of the current page.
 *
 * @param {Object}  args              Arguments of the view.
 * @param {Object}  [options]
 * @param {boolean} [options.replace] Replace the current history entry, for example after a filter change.
 * @param {boolean} [options.force]   Leave without asking, for example after saving.
 * @return {boolean} Whether the view was opened.
 */
export function navigate( args, { replace = false, force = false } = {} ) {
	// eslint-disable-next-line no-alert -- Native confirmation, as for the WordPress editors.
	if ( guard && ! force && ! window.confirm( guard ) ) {
		return false;
	}

	guard = null;
	window.history[ replace ? 'replaceState' : 'pushState' ](
		{},
		'',
		routeUrl( args )
	);
	listeners.forEach( ( listener ) => listener() );

	return true;
}

/**
 * Arguments of the current view, updated on navigation and on the browser back and forward buttons.
 *
 * @return {Object<string, string>} Arguments.
 */
export function useRoute() {
	const [ search, setSearch ] = useState( window.location.search );

	useEffect( () => {
		const update = () => setSearch( window.location.search );
		listeners.add( update );
		window.addEventListener( 'popstate', update );

		return () => {
			listeners.delete( update );
			window.removeEventListener( 'popstate', update );
		};
	}, [] );

	return useMemo(
		() => Object.fromEntries( new URLSearchParams( search ).entries() ),
		[ search ]
	);
}
