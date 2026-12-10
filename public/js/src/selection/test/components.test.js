/**
 * External dependencies
 */
import { beforeEach, describe, expect, it } from 'vitest';
import { fireEvent, within } from '@testing-library/dom';
import userEvent from '@testing-library/user-event';

/**
 * Internal dependencies
 */
import { initContactCarts } from '../contact-cart';
import { updateCounters } from '../counter';
import { STORAGE_KEY, createSelectionStore, emptySelection } from '../store';

const SHOP = 'https://tsena.example/';
const line = ( changes = {} ) => ( {
	product_id: 5,
	variation_id: null,
	variation_label: '',
	name: 'Lamba <b>mena</b>',
	quantity: 2,
	price_type: 'on_request',
	unit_price: null,
	url: 'https://tsena.example/product/lamba/',
	...changes,
} );

beforeEach( () => {
	window.localStorage.clear();
	document.body.innerHTML = '';
} );

describe( 'Selection counter', () => {
	it( 'shows the number of articles, with an accessible name', () => {
		document.body.innerHTML = `
			<a href="/my-selection/" data-madacommerce-selection-count>
				<span>My selection</span><span data-madacommerce-count hidden></span>
			</a>`;
		const counter = document.querySelector( 'a' );

		updateCounters( document, {
			...emptySelection( SHOP ),
			items: [ line(), line( { product_id: 6, quantity: 1 } ) ],
		} );

		expect(
			counter.querySelector( '[data-madacommerce-count]' )
		).toHaveTextContent( '3' );
		expect(
			counter.querySelector( '[data-madacommerce-count]' )
		).toBeVisible();
		expect( counter ).toHaveAttribute(
			'aria-label',
			'My selection, 3 articles'
		);
		expect( counter ).not.toHaveClass( 'is-empty' );

		updateCounters( document, emptySelection( SHOP ) );
		expect( counter ).toHaveAttribute(
			'aria-label',
			'My selection, 0 articles'
		);
		expect( counter ).toHaveClass( 'is-empty' );
	} );
} );

describe( 'Contact cart', () => {
	const mount = () => {
		document.body.innerHTML =
			'<div data-madacommerce-contact-cart><div data-madacommerce-cart-content></div></div>';
		return document.querySelector( '[data-madacommerce-cart-content]' );
	};

	it( 'shows the lines as text, and follows the changes', () => {
		const content = mount();
		const store = createSelectionStore( { shop: SHOP } );
		store.add(
			line( { variation_id: 8, variation_label: 'Colour: Red' } )
		);

		initContactCarts( document, store, {
			shopUrl: 'https://tsena.example/shop/',
		} );

		const item = content.querySelector( 'li' );
		expect( item.querySelector( 'a' ) ).toHaveTextContent(
			'Lamba <b>mena</b>'
		);
		expect( item.querySelector( 'b' ) ).toBeNull();
		expect( item.querySelector( 'a' ) ).toHaveAttribute(
			'href',
			'https://tsena.example/product/lamba/'
		);
		expect( item ).toHaveTextContent( 'Colour: Red' );
		expect(
			within( item ).getByRole( 'spinbutton', {
				name: 'Quantity: Lamba <b>mena</b> (Colour: Red)',
			} )
		).toHaveValue( 2 );

		store.add( line( { product_id: 9, name: 'Sobika' } ) );
		expect( content.querySelectorAll( 'li' ) ).toHaveLength( 2 );
	} );

	it( 'offers the shop when the selection is empty', () => {
		const content = mount();

		initContactCarts( document, createSelectionStore( { shop: SHOP } ), {
			shopUrl: 'https://tsena.example/shop/',
		} );

		expect( content ).toHaveTextContent( 'Your selection is empty.' );
		expect( content.querySelector( 'a' ) ).toHaveAttribute(
			'href',
			'https://tsena.example/shop/'
		);
	} );

	it( 'tells the buyer once when the stored selection could not be read', () => {
		window.localStorage.setItem( STORAGE_KEY, '{"version":2}' );
		const content = mount();
		const store = createSelectionStore( { shop: SHOP } );

		initContactCarts( document, store, {} );

		expect( content.querySelector( '[role="status"]' ) ).toHaveTextContent(
			'could not be read'
		);
		expect(
			JSON.parse( window.localStorage.getItem( STORAGE_KEY ) ).version
		).toBe( 1 );

		initContactCarts( document, store, {} );
		expect( content.querySelector( '[role="status"]' ) ).toBeNull();
	} );

	const fixed = ( changes = {} ) =>
		line( { price_type: 'fixed', unit_price: '15000', ...changes } );
	const start = ( ...items ) => {
		const content = mount();
		const store = createSelectionStore( { shop: SHOP } );
		items.forEach( ( item ) => store.add( item ) );
		initContactCarts( document, store, {
			shopUrl: 'https://tsena.example/shop/',
		} );
		return { content, store, view: within( document.body ) };
	};

	it( 'shows prices, subtotals and the total when every line has a fixed price', () => {
		const { content } = start(
			fixed(),
			fixed( {
				product_id: 6,
				name: 'Sobika',
				unit_price: '5000',
				quantity: 3,
			} )
		);

		const [ first, second ] = content.querySelectorAll( 'li' );
		expect( first ).toHaveTextContent( 'Unit price: 15 000 Ar' );
		expect( first ).toHaveTextContent( 'Subtotal: 30 000 Ar' );
		expect( second ).toHaveTextContent( 'Subtotal: 15 000 Ar' );
		expect(
			content.querySelector( '.madacommerce-contact-cart__total' )
		).toHaveTextContent( 'Total: 45 000 Ar' );
		expect( content ).toHaveTextContent( 'Prices are indicative' );
	} );

	it( 'shows no price for a line without a fixed price, and no total', () => {
		const { content } = start(
			fixed(),
			line( { product_id: 6, name: 'Sobika' } )
		);

		const [ priced, unpriced ] = content.querySelectorAll( 'li' );
		expect( priced ).toHaveTextContent( 'Subtotal: 30 000 Ar' );
		expect( unpriced ).not.toHaveTextContent(
			/Ar|price|Subtotal|request/i
		);
		expect(
			content.querySelector( '.madacommerce-contact-cart__total' )
		).toBeNull();
		expect( content ).not.toHaveTextContent( 'Total' );
	} );

	it( 'shows no price note when no line has a price', () => {
		const { content } = start( line() );

		expect( content ).not.toHaveTextContent( /Ar|price|Total/ );
	} );

	it( 'changes a quantity, the subtotal and the total, and keeps the focus', async () => {
		const user = userEvent.setup();
		const { content, store, view } = start( fixed() );
		const field = view.getByRole( 'spinbutton', {
			name: 'Quantity: Lamba <b>mena</b>',
		} );

		await user.clear( field );
		await user.type( field, '4' );
		await user.keyboard( '{Enter}' );
		fireEvent.change( field );

		expect( store.read().selection.items[ 0 ].quantity ).toBe( 4 );
		expect( field ).toBeInTheDocument();
		expect( field ).toHaveFocus();
		expect( content ).toHaveTextContent( 'Subtotal: 60 000 Ar' );
		expect( content ).toHaveTextContent( 'Total: 60 000 Ar' );
		expect(
			JSON.parse( window.localStorage.getItem( STORAGE_KEY ) ).items[ 0 ]
				.quantity
		).toBe( 4 );
	} );

	it( 'keeps quantities within their limits and says why', () => {
		const { store, view } = start( fixed() );
		const field = view.getByRole( 'spinbutton', {
			name: 'Quantity: Lamba <b>mena</b>',
		} );
		const status = view.getByRole( 'status' );

		fireEvent.change( field, { target: { value: '1500' } } );
		expect( store.read().selection.items[ 0 ].quantity ).toBe( 999 );
		expect( field ).toHaveValue( 999 );
		expect( status ).toHaveTextContent( 'The quantity is at most 999.' );

		fireEvent.change( field, { target: { value: '0' } } );
		expect( store.read().selection.items[ 0 ].quantity ).toBe( 1 );
		expect( field ).toHaveValue( 1 );
		expect( status ).toHaveTextContent( 'Use "Remove"' );

		// Still 1: the field shows it again.
		fireEvent.change( field, { target: { value: '0' } } );
		expect( field ).toHaveValue( 1 );

		fireEvent.change( field, { target: { value: '' } } );
		expect( store.read().selection.items[ 0 ].quantity ).toBe( 1 );
		expect( field ).toHaveValue( 1 );
		expect( status ).toHaveTextContent(
			'Enter a whole number from 1 to 999.'
		);
	} );

	it( 'removes a line, says so and moves the focus to the next line', async () => {
		const user = userEvent.setup();
		const { content, store, view } = start(
			fixed(),
			line( { product_id: 6, name: 'Sobika' } ),
			line( { product_id: 7, name: 'Satroka' } )
		);

		await user.click(
			view.getByRole( 'button', { name: 'Remove: Sobika' } )
		);

		expect(
			store.read().selection.items.map( ( item ) => item.product_id )
		).toEqual( [ 5, 7 ] );
		expect( content.querySelectorAll( 'li' ) ).toHaveLength( 2 );
		expect( view.getByRole( 'status' ) ).toHaveTextContent(
			'Sobika removed from your selection.'
		);
		expect(
			view.getByRole( 'button', { name: 'Remove: Satroka' } )
		).toHaveFocus();
		// A fixed price and a line without price: still no total.
		expect( content ).not.toHaveTextContent( 'Total' );

		await user.click(
			view.getByRole( 'button', { name: 'Remove: Satroka' } )
		);
		// Every line has a fixed price now: the total appears.
		expect( content ).toHaveTextContent( 'Total: 30 000 Ar' );
		expect(
			view.getByRole( 'button', { name: 'Remove: Lamba <b>mena</b>' } )
		).toHaveFocus();
	} );

	it( 'shows the empty selection after the last line is removed', async () => {
		const user = userEvent.setup();
		const { content, view } = start(
			line( { variation_id: 8, variation_label: 'Colour: Red' } )
		);

		await user.click(
			view.getByRole( 'button', {
				name: 'Remove: Lamba <b>mena</b> (Colour: Red)',
			} )
		);

		const empty = view.getByText( 'Your selection is empty.' );
		expect( empty ).toHaveFocus();
		expect( content.querySelector( 'a' ) ).toHaveAttribute(
			'href',
			'https://tsena.example/shop/'
		);
		expect( view.getByRole( 'status' ) ).toHaveTextContent(
			'Lamba <b>mena</b> (Colour: Red) removed from your selection.'
		);
	} );

	it( 'follows the quantities changed in another tab', () => {
		const { content } = start( fixed() );
		window.localStorage.setItem(
			STORAGE_KEY,
			JSON.stringify( {
				...emptySelection( SHOP ),
				items: [ fixed( { quantity: 6 } ) ],
			} )
		);

		window.dispatchEvent(
			new window.StorageEvent( 'storage', { key: STORAGE_KEY } )
		);

		expect( content.querySelector( 'input' ) ).toHaveValue( 6 );
		expect( content ).toHaveTextContent( 'Total: 90 000 Ar' );
	} );

	it( 'keeps every contact cart of the page in step', () => {
		document.body.innerHTML = `
			<div data-madacommerce-contact-cart><div data-madacommerce-cart-content></div></div>
			<div data-madacommerce-contact-cart></div>`;
		const store = createSelectionStore( { shop: SHOP } );
		store.add( fixed() );
		initContactCarts( document, store, {} );

		const [ first, second ] = document.querySelectorAll(
			'[data-madacommerce-contact-cart]'
		);
		fireEvent.change( first.querySelector( 'input' ), {
			target: { value: '3' },
		} );

		expect( second.querySelector( 'input' ) ).toHaveValue( 3 );
		expect( second ).toHaveTextContent( 'Total: 45 000 Ar' );
	} );
} );
