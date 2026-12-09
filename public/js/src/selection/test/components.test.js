/**
 * External dependencies
 */
import { beforeEach, describe, expect, it } from 'vitest';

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
		expect( item ).toHaveTextContent( 'Quantity: 2' );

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
} );
