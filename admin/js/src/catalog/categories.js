/**
 * WordPress dependencies
 */
import { useCallback, useEffect, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { request } from '../api/client';

/**
 * Every category, read page by page.
 *
 * @return {{categories: Object[], error: import('../api/client').ApiError|null, isLoading: boolean, reload: () => void}} State.
 */
export function useCategories() {
	const [ version, setVersion ] = useState( 0 );
	const [ state, setState ] = useState( {
		categories: [],
		error: null,
		isLoading: true,
	} );

	useEffect( () => {
		let current = true;

		( async () => {
			const categories = [];
			let page = 1;
			let pages = 1;
			do {
				const response = await request( '/categories', {
					query: { page, per_page: 100 },
				} );
				categories.push( ...response.data );
				pages = response.meta?.total_pages ?? 1;
				page++;
			} while ( page <= pages );
			return categories;
		} )().then(
			( categories ) =>
				current &&
				setState( { categories, error: null, isLoading: false } ),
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
	}, [ version ] );

	const reload = useCallback( () => setVersion( ( v ) => v + 1 ), [] );

	return { ...state, reload };
}

/**
 * Categories in tree order, each with its depth, for lists and pickers. Categories whose parent is missing are shown
 * at the top level.
 *
 * @param {Object[]} categories Categories with `id`, `name` and `parent`.
 * @return {Array<{category: Object, depth: number}>} Ordered categories.
 */
export function categoryTree( categories ) {
	const ids = new Set( categories.map( ( category ) => category.id ) );
	const children = new Map();
	categories.forEach( ( category ) => {
		const parent = ids.has( category.parent ) ? category.parent : 0;
		if ( ! children.has( parent ) ) {
			children.set( parent, [] );
		}
		children.get( parent ).push( category );
	} );

	const ordered = [];
	const visit = ( parent, depth ) => {
		( children.get( parent ) ?? [] )
			.sort( ( a, b ) => a.name.localeCompare( b.name ) )
			.forEach( ( category ) => {
				ordered.push( { category, depth } );
				visit( category.id, depth + 1 );
			} );
	};
	visit( 0, 0 );

	return ordered;
}
