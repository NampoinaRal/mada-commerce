/**
 * WordPress dependencies
 */
import { useCallback, useEffect, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { request } from './client';

/**
 * Reads every page of a collection.
 *
 * @param {string} path    Route of the collection.
 * @param {Object} [query] Query arguments, without `page` and `per_page`.
 * @return {Promise<Object[]>} Every item.
 */
export async function fetchAllPages( path, query = {} ) {
	const items = [];
	let page = 1;
	let pages = 1;
	do {
		const response = await request( path, {
			query: { ...query, page, per_page: 100 },
		} );
		items.push( ...response.data );
		pages = response.meta?.total_pages ?? 1;
		page++;
	} while ( page <= pages );

	return items;
}

/**
 * Every item of a collection, for lists that are short by nature: categories, attributes, values, variations.
 *
 * @param {string|null} path Route, or null to read nothing.
 * @return {{items: Object[], error: import('./client').ApiError|null, isLoading: boolean, reload: () => void}} State.
 */
export function useAllPages( path ) {
	const [ version, setVersion ] = useState( 0 );
	const [ state, setState ] = useState( {
		items: [],
		error: null,
		isLoading: path !== null,
	} );

	useEffect( () => {
		if ( path === null ) {
			setState( { items: [], error: null, isLoading: false } );
			return;
		}

		let current = true;
		setState( ( previous ) => ( {
			...previous,
			error: null,
			isLoading: true,
		} ) );

		fetchAllPages( path ).then(
			( items ) =>
				current && setState( { items, error: null, isLoading: false } ),
			( error ) =>
				current &&
				setState( ( previous ) => ( {
					...previous,
					error,
					isLoading: false,
				} ) )
		);

		return () => {
			current = false;
		};
	}, [ path, version ] );

	const reload = useCallback( () => setVersion( ( v ) => v + 1 ), [] );

	return { ...state, reload };
}

/**
 * Deletes a resource after reading its ETag, for lists whose items carry none.
 *
 * @param {string} path Route of the resource.
 * @return {Promise<Object>} Response.
 */
export async function deleteResource( path ) {
	const current = await request( path );

	return request( path, { method: 'DELETE', etag: current.etag } );
}
