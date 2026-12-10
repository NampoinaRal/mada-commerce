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
	lineKey,
	lineSubtotal,
	parseSelection,
	removeItem,
	selectionTotal,
	setItemQuantity,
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

describe( 'setItemQuantity', () => {
	const later = new Date( '2026-12-10T08:00:00Z' );
	const selection = () =>
		addItem(
			addItem( emptySelection( SHOP ), shirt(), NOW ),
			shirt( { variation_id: 457, variation_label: 'Size: S' } ),
			NOW
		);

	it( 'changes the quantity of one line only', () => {
		const next = setItemQuantity( selection(), '123:457', 5, later );

		expect( next.items.map( ( item ) => item.quantity ) ).toEqual( [
			2, 5,
		] );
		expect( next.updated_at ).toBe( later.toISOString() );
	} );

	it( 'keeps the quantity within 1 and the maximum, and never removes the line', () => {
		expect(
			setItemQuantity( selection(), '123:456', 0, later ).items[ 0 ]
				.quantity
		).toBe( 1 );
		expect(
			setItemQuantity( selection(), '123:456', 5000, later ).items[ 0 ]
				.quantity
		).toBe( MAX_QUANTITY );
	} );

	it( 'returns the same selection when nothing changes', () => {
		const current = selection();

		expect( setItemQuantity( current, '123:456', 2, later ) ).toBe(
			current
		);
		expect( setItemQuantity( current, '999', 3, later ) ).toBe( current );
		expect( () =>
			setItemQuantity( current, '123:456', 1.5, later )
		).toThrow( TypeError );
	} );
} );

describe( 'removeItem', () => {
	it( 'removes the line of a product or of a variation', () => {
		const later = new Date( '2026-12-10T08:00:00Z' );
		const current = addItem(
			addItem(
				emptySelection( SHOP ),
				shirt( { product_id: 7, variation_id: null } ),
				NOW
			),
			shirt(),
			NOW
		);

		expect( lineKey( current.items[ 0 ] ) ).toBe( '7' );
		expect( lineKey( current.items[ 1 ] ) ).toBe( '123:456' );

		const next = removeItem( current, '7', later );
		expect( next.items ).toEqual( [ current.items[ 1 ] ] );
		expect( next.updated_at ).toBe( later.toISOString() );
		expect( removeItem( next, '7', later ) ).toBe( next );
	} );
} );

describe( 'totals', () => {
	it( 'gives the subtotal of a line with a fixed price only', () => {
		expect( lineSubtotal( shirt() ) ).toBe( 30000n );
		expect(
			lineSubtotal(
				shirt( { price_type: 'on_request', unit_price: null } )
			)
		).toBeNull();
	} );

	it( 'gives the total only when every line has a fixed price', () => {
		const fixed = addItem(
			addItem( emptySelection( SHOP ), shirt(), NOW ),
			shirt( { variation_id: 457, unit_price: '5000', quantity: 3 } ),
			NOW
		);
		expect( selectionTotal( fixed ) ).toBe( 45000n );

		const mixed = addItem(
			fixed,
			shirt( {
				product_id: 9,
				variation_id: null,
				price_type: 'on_request',
				unit_price: null,
			} ),
			NOW
		);
		expect( selectionTotal( mixed ) ).toBeNull();
		expect( selectionTotal( emptySelection( SHOP ) ) ).toBeNull();
	} );

	it( 'never rounds large amounts', () => {
		const line = shirt( {
			unit_price: '999999999999999',
			quantity: MAX_QUANTITY,
		} );

		expect( lineSubtotal( line ) ).toBe( 998999999999999001n );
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

	it( 'changes quantities and removes lines, and tells the listeners', () => {
		const store = createSelectionStore( { shop: SHOP, now: () => NOW } );
		const listener = vi.fn();
		store.add( shirt() );
		store.subscribe( listener );

		store.setQuantity( '123:456', 4 );
		expect( listener ).toHaveBeenLastCalledWith(
			expect.objectContaining( {
				items: [ expect.objectContaining( { quantity: 4 } ) ],
			} )
		);

		// Unchanged: nothing is written, nobody is told.
		store.setQuantity( '123:456', 4 );
		expect( listener ).toHaveBeenCalledTimes( 1 );

		store.remove( '123:456' );
		expect( listener ).toHaveBeenCalledTimes( 2 );
		expect(
			JSON.parse( window.localStorage.getItem( STORAGE_KEY ) ).items
		).toEqual( [] );
	} );

	it( 'changes the selection as another tab left it', () => {
		const store = createSelectionStore( { shop: SHOP, now: () => NOW } );
		store.add( shirt() );
		// Another tab adds a line meanwhile.
		window.localStorage.setItem(
			STORAGE_KEY,
			stored( [
				shirt(),
				shirt( { product_id: 9, variation_id: null } ),
			] )
		);

		store.setQuantity( '123:456', 7 );

		expect( store.read().selection.items ).toHaveLength( 2 );
		expect( store.read().selection.items[ 0 ].quantity ).toBe( 7 );
	} );
} );
