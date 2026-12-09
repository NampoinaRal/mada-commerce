/**
 * Internal dependencies
 */
import { useAllPages } from '../api/use-all-pages';

/**
 * Every category.
 *
 * @return {{categories: Object[], error: import('../api/client').ApiError|null, isLoading: boolean, reload: () => void}} State.
 */
export function useCategories() {
	const { items, ...state } = useAllPages( '/categories' );

	return { categories: items, ...state };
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

/**
 * IDs of a category and of all its sub-categories: a category cannot move under any of them.
 *
 * @param {Object[]} categories Every category.
 * @param {number}   id         Category ID.
 * @return {Set<number>} IDs.
 */
export function descendantIds( categories, id ) {
	const found = new Set( [ id ] );
	let added = true;
	while ( added ) {
		added = false;
		categories.forEach( ( category ) => {
			if ( found.has( category.parent ) && ! found.has( category.id ) ) {
				found.add( category.id );
				added = true;
			}
		} );
	}

	return found;
}
