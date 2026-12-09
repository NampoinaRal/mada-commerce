/**
 * WordPress dependencies
 */
import { useCallback, useEffect, useState } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';

/**
 * Internal dependencies
 */
import { request } from './client';

/**
 * Reads a route of the API, and reads it again when the route or the query changes.
 *
 * Answers that arrive after the route changed are ignored, so a slow page never replaces a newer one.
 *
 * @param {string|null} path    Route, or null to read nothing yet.
 * @param {Object}      [query] Query arguments.
 * @return {{data: unknown, meta: Object|null, etag: string|null, error: import('./client').ApiError|null, isLoading: boolean, reload: () => void}} State.
 */
export function useApi( path, query ) {
	const key = path === null ? null : addQueryArgs( path, query );
	const [ version, setVersion ] = useState( 0 );
	const [ state, setState ] = useState( {
		data: null,
		meta: null,
		etag: null,
		error: null,
		isLoading: key !== null,
	} );

	useEffect( () => {
		if ( key === null ) {
			return;
		}

		let current = true;
		setState( ( previous ) => ( {
			...previous,
			error: null,
			isLoading: true,
		} ) );

		request( key ).then(
			( response ) => {
				if ( current ) {
					setState( {
						data: response.data,
						meta: response.meta,
						etag: response.etag,
						error: null,
						isLoading: false,
					} );
				}
			},
			( error ) => {
				if ( current ) {
					setState( ( previous ) => ( {
						...previous,
						error,
						isLoading: false,
					} ) );
				}
			}
		);

		return () => {
			current = false;
		};
	}, [ key, version ] );

	const reload = useCallback( () => setVersion( ( v ) => v + 1 ), [] );

	return { ...state, reload };
}
