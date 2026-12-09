/**
 * External dependencies
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import {
	MAX_QUANTITY,
	STORAGE_KEY,
	addItem,
	createSelectionStore,
	emptySelection,
	itemCount,
	parseSelection,
} from '../store';

const SHOP = 'https://tsena.example/';
const NOW = new Date( '2026-12-09T10:00:00Z' );
const shirt = ( changes = {} ) => ( {
	product_id: 123,
	variation_id: 456,
	variation_label: 'Size: XL, Colour: Blue',
	name: 'Shirt',
	quantity: 2,
	price_type: 'fixed',
	unit_price: '15000',
	url: 'https://tsena.example/product/shirt/',
	...changes,
} );
const stored = ( items, changes = {} ) =>
	JSON.stringify( {
		version: 1,
		shop: SHOP,
		updated_at: null,
		items,
		...changes,
	} );

beforeEach( () => window.localStorage.clear() );

describe( 'parseSelection', () => {
	it( 'starts empty without a stored selection', () => {
		expect( parseSelection( null, SHOP ) ).toEqual( {
			selection: emptySelection( SHOP ),
			problem: null,
		} );
	} );

	it( 'reads the documented format', () => {
		const { selection, problem } = parseSelection(
			stored( [ shirt() ] ),
			SHOP
		);

		expect( problem ).toBeNull();
		expect( selection.items ).toEqual( [ shirt() ] );
	} );

	it( 'leaves aside an unknown version or unreadable text, and says so', () => {
		for ( const raw of [
			'{not json',
			stored( [ shirt() ], { version: 2 } ),
			'"text"',
			'null',
		] ) {
			const { selection, problem } = parseSelection( raw, SHOP );
			expect( selection.items ).toEqual( [] );
			expect( problem ).toBe( 'unreadable' );
		}
	} );

	it( 'ignores the selection of another shop on the same address', () => {
		expect(
			parseSelection(
				stored( [ shirt() ], { shop: 'https://other.example/' } ),
				SHOP
			)
		).toEqual( {
			selection: emptySelection( SHOP ),
			problem: null,
		} );
	} );

	it( 'drops broken lines and never keeps a doubtful price', () => {
		const { selection } = parseSelection(
			stored( [
				shirt( { product_id: 'x' } ),
				shirt( { name: '' } ),
				shirt( { price_type: 'free' } ),
				shirt( { product_id: 9, variation_id: null, unit_price: '0' } ),
				shirt( { product_id: 10, variation_id: null, quantity: 5000 } ),
				shirt( {
					product_id: 11,
					variation_id: null,
					price_type: 'on_request',
					unit_price: '15000',
				} ),
			] ),
			SHOP
		);

		expect(
			selection.items.map( ( item ) => [
				item.product_id,
				item.price_type,
				item.unit_price,
				item.quantity,
			] )
		).toEqual( [
			[ 9, 'on_request', null, 2 ],
			[ 10, 'fixed', '15000', MAX_QUANTITY ],
			[ 11, 'on_request', null, 2 ],
		] );
	} );
} );

describe( 'addItem', () => {
	it( 'adds a line per product or variation, and adds up the quantities', () => {
		let selection = addItem( emptySelection( SHOP ), shirt(), NOW );
		selection = addItem(
			selection,
			shirt( { variation_id: 457, variation_label: 'Size: S' } ),
			NOW
		);
		selection = addItem(
			selection,
			shirt( { quantity: 3, unit_price: '16000' } ),
			NOW
		);

		expect( selection.updated_at ).toBe( '2026-12-09T10:00:00.000Z' );
		expect(
			selection.items.map( ( item ) => [
				item.variation_id,
				item.quantity,
				item.unit_price,
			] )
		).toEqual( [
			[ 456, 5, '16000' ],
			[ 457, 2, '15000' ],
		] );
		expect( itemCount( selection ) ).toBe( 7 );
	} );

	it( 'refuses a broken line', () => {
		expect( () =>
			addItem( emptySelection( SHOP ), shirt( { url: 5 } ), NOW )
		).toThrow( TypeError );
	} );
} );

describe( 'createSelectionStore', () => {
	it( 'keeps the selection in localStorage and tells the listeners', () => {
		const store = createSelectionStore( { shop: SHOP, now: () => NOW } );
		const listener = vi.fn();
		store.subscribe( listener );

		store.add( shirt() );

		expect(
			JSON.parse( window.localStorage.getItem( STORAGE_KEY ) ).items
		).toEqual( [ shirt() ] );
		expect( listener ).toHaveBeenCalledWith(
			expect.objectContaining( { items: [ shirt() ] } )
		);
		expect( store.isPersistent() ).toBe( true );
	} );

	it( 'follows the changes made in another tab', () => {
		const store = createSelectionStore( { shop: SHOP } );
		const listener = vi.fn();
		store.subscribe( listener );

		window.localStorage.setItem( STORAGE_KEY, stored( [ shirt() ] ) );
		window.dispatchEvent(
			new window.StorageEvent( 'storage', { key: STORAGE_KEY } )
		);
		window.dispatchEvent(
			new window.StorageEvent( 'storage', { key: 'other' } )
		);

		expect( listener ).toHaveBeenCalledTimes( 1 );
		expect( listener.mock.calls[ 0 ][ 0 ].items ).toHaveLength( 1 );
	} );

	it( 'adds to what another tab stored meanwhile', () => {
		const store = createSelectionStore( { shop: SHOP, now: () => NOW } );
		store.add( shirt() );
		window.localStorage.setItem(
			STORAGE_KEY,
			stored( [ shirt( { quantity: 4 } ) ] )
		);

		expect(
			store.add( shirt( { quantity: 1 } ) ).items[ 0 ].quantity
		).toBe( 5 );
	} );

	it( 'works within the page when the browser refuses to store', () => {
		const storage = {
			getItem: () => {
				throw new Error( 'SecurityError' );
			},
			setItem: () => {
				throw new Error( 'QuotaExceededError' );
			},
		};
		const store = createSelectionStore( {
			shop: SHOP,
			storage,
			now: () => NOW,
		} );

		store.add( shirt() );

		expect( store.isPersistent() ).toBe( false );
		expect( itemCount( store.read().selection ) ).toBe( 2 );
	} );

	it( 'replaces an unreadable selection only when asked', () => {
		window.localStorage.setItem(
			STORAGE_KEY,
			stored( [], { version: 7 } )
		);
		const store = createSelectionStore( { shop: SHOP } );

		expect( store.read().problem ).toBe( 'unreadable' );
		expect(
			JSON.parse( window.localStorage.getItem( STORAGE_KEY ) ).version
		).toBe( 7 );

		store.clearUnreadable();
		expect( store.read() ).toEqual( {
			selection: emptySelection( SHOP ),
			problem: null,
		} );
	} );
} );
