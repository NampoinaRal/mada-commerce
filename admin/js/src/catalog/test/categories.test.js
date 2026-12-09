/**
 * External dependencies
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import { categoryTree, descendantIds } from '../categories';

describe( 'categoryTree', () => {
	it( 'orders categories by parent, then by name, with their depth', () => {
		const tree = categoryTree( [
			{ id: 1, name: 'Vêtements', parent: 0 },
			{ id: 2, name: 'Lamba', parent: 1 },
			{ id: 3, name: 'Artisanat', parent: 0 },
			{ id: 4, name: 'Chapeaux', parent: 1 },
			{ id: 5, name: 'Orphan', parent: 99 },
		] );

		expect(
			tree.map(
				( { category, depth } ) => `${ depth }:${ category.name }`
			)
		).toEqual( [
			'0:Artisanat',
			'0:Orphan',
			'0:Vêtements',
			'1:Chapeaux',
			'1:Lamba',
		] );
	} );
} );

describe( 'descendantIds', () => {
	it( 'finds a category and every level below it', () => {
		const categories = [
			{ id: 1, parent: null },
			{ id: 2, parent: 1 },
			{ id: 3, parent: 2 },
			{ id: 4, parent: null },
		];

		expect( [ ...descendantIds( categories, 1 ) ].sort() ).toEqual( [
			1, 2, 3,
		] );
		expect( [ ...descendantIds( categories, 4 ) ] ).toEqual( [ 4 ] );
	} );
} );
