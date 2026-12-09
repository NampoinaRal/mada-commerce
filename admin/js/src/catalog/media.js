/**
 * Media of the catalogue, kept in memory so that each image is read once per page view.
 */

/**
 * WordPress dependencies
 */
import { useEffect, useMemo, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { request } from '../api/client';

const cache = new Map();

/**
 * Keeps media already read, for example after an upload or in the media picker.
 *
 * @param {Object[]} items Media.
 */
export function rememberMedia( items ) {
	items.forEach( ( item ) => cache.set( item.id, item ) );
}

/**
 * Forgets every media. For tests.
 */
export function forgetMedia() {
	cache.clear();
}

/**
 * Media by ID, read in one request for those not known yet. Unknown or hidden media are left out.
 *
 * @param {number[]} ids Media IDs.
 * @return {Object<number, Object>} Media by ID.
 */
export function useMedia( ids ) {
	const key = [ ...new Set( ids.filter( Boolean ) ) ].sort().join( ',' );
	const [ version, setVersion ] = useState( 0 );

	useEffect( () => {
		const missing = key
			.split( ',' )
			.filter( Boolean )
			.map( Number )
			.filter( ( id ) => ! cache.has( id ) );

		if ( missing.length === 0 ) {
			return;
		}

		let current = true;
		request( '/media', {
			query: { include: missing.join( ',' ), per_page: 100 },
		} ).then(
			( response ) => {
				rememberMedia( response.data );
				// Hidden or deleted media: remembered as missing, so they are not asked again.
				missing
					.filter( ( id ) => ! cache.has( id ) )
					.forEach( ( id ) => cache.set( id, null ) );
				if ( current ) {
					setVersion( ( v ) => v + 1 );
				}
			},
			() => {}
		);

		return () => {
			current = false;
		};
	}, [ key ] );

	return useMemo( () => {
		const found = {};
		key.split( ',' )
			.filter( Boolean )
			.map( Number )
			.forEach( ( id ) => {
				if ( cache.get( id ) ) {
					found[ id ] = cache.get( id );
				}
			} );
		return found;
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `version` changes when the cache is completed.
	}, [ key, version ] );
}
