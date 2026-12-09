/**
 * Values (terms) of global attributes, kept in memory per attribute while the page is open.
 */

/**
 * WordPress dependencies
 */
import { useEffect, useMemo, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { fetchAllPages } from '../api/use-all-pages';

const cache = new Map();
const listeners = new Set();

/**
 * Forgets the values of an attribute, after they changed, or of every attribute.
 *
 * @param {number} [attributeId] Attribute ID.
 */
export function forgetTerms( attributeId ) {
	if ( attributeId === undefined ) {
		cache.clear();
	} else {
		cache.delete( attributeId );
	}
	listeners.forEach( ( listener ) => listener() );
}

/**
 * Values of global attributes.
 *
 * @param {number[]} attributeIds Attribute IDs.
 * @return {{terms: Object<number, Object[]>, isLoading: boolean, error: import('../api/client').ApiError|null}} Values by attribute.
 */
export function useTerms( attributeIds ) {
	const key = [ ...new Set( attributeIds ) ]
		.sort( ( a, b ) => a - b )
		.join( ',' );
	const [ version, setVersion ] = useState( 0 );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		const update = () => setVersion( ( v ) => v + 1 );
		listeners.add( update );
		return () => listeners.delete( update );
	}, [] );

	const ids = useMemo(
		() => key.split( ',' ).filter( Boolean ).map( Number ),
		[ key ]
	);
	const missing = ids.filter( ( id ) => ! cache.has( id ) );

	useEffect( () => {
		if ( missing.length === 0 ) {
			return;
		}

		let current = true;
		Promise.all(
			missing.map( ( id ) =>
				fetchAllPages( `/attributes/${ id }/terms` ).then( ( items ) =>
					cache.set( id, items )
				)
			)
		).then(
			() => current && setVersion( ( v ) => v + 1 ),
			( failure ) => current && setError( failure )
		);

		return () => {
			current = false;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `missing` is derived from `ids` and the cache.
	}, [ ids, version ] );

	const terms = useMemo(
		() =>
			Object.fromEntries(
				ids.map( ( id ) => [ id, cache.get( id ) ?? [] ] )
			),
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `version` changes when the cache does.
		[ ids, version ]
	);

	return { terms, isLoading: missing.length > 0 && ! error, error };
}
