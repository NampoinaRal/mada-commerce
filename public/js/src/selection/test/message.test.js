/**
 * External dependencies
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import {
	WHATSAPP_LIMIT,
	buildMessage,
	whatsappMessage,
	whatsappUrl,
} from '../message';
import { emptySelection } from '../store';

const SHOP = 'https://tsena.example/';
const NBSP = ' ';
// Amounts use non-breaking spaces, the rest of the message plain spaces.
const ar = ( text ) =>
	text
		.replace( /(\d) (?=\d{3}\b)/g, `$1${ NBSP }` )
		.replace( /(\d) Ar\b/g, `$1${ NBSP }Ar` );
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
const basket = ( changes = {} ) => ( {
	product_id: 7,
	variation_id: null,
	variation_label: '',
	name: 'Sobika',
	quantity: 1,
	price_type: 'on_request',
	unit_price: null,
	url: 'https://tsena.example/product/sobika/',
	...changes,
} );
const selectionOf = ( ...items ) => ( {
	...emptySelection( SHOP ),
	items,
} );
const TEMPLATE = {
	intro: 'Hello, I would like information about these products from Tsena:',
	closing: '',
};

describe( 'buildMessage', () => {
	it( 'follows the documented format', () => {
		expect(
			buildMessage(
				selectionOf(
					shirt(),
					shirt( {
						variation_id: 457,
						variation_label: 'Size: S',
						quantity: 1,
						unit_price: '12000',
					} )
				),
				TEMPLATE
			)
		).toBe(
			[
				'Hello, I would like information about these products from Tsena:',
				'',
				'1. Shirt — Size: XL, Colour: Blue',
				ar(
					'   Quantity: 2 — Unit price: 15 000 Ar — Subtotal: 30 000 Ar'
				),
				'   https://tsena.example/product/shirt/',
				'2. Shirt — Size: S',
				ar(
					'   Quantity: 1 — Unit price: 12 000 Ar — Subtotal: 12 000 Ar'
				),
				'   https://tsena.example/product/shirt/',
				'',
				ar( 'Total: 42 000 Ar' ),
				'',
				'Prices as shown when the products were selected.',
			].join( '\n' )
		);
	} );

	it( 'gives no price and no total when a product has no fixed price', () => {
		const message = buildMessage(
			selectionOf( shirt(), basket() ),
			TEMPLATE
		);

		expect( message ).toContain(
			'2. Sobika\n   Quantity: 1\n   https://tsena.example/product/sobika/'
		);
		expect( message ).not.toContain( 'Total' );
		expect( message ).toContain( ar( 'Subtotal: 30 000 Ar' ) );
	} );

	it( 'mentions no price at all when no product has one', () => {
		const message = buildMessage( selectionOf( basket() ), TEMPLATE );

		expect( message ).not.toMatch( /price|Ar\b|Total/i );
	} );

	it( 'adds the closing text, and leaves out empty parts', () => {
		expect(
			buildMessage( selectionOf( basket() ), {
				intro: '',
				closing: 'Thank you!',
			} )
		).toBe(
			'1. Sobika\n   Quantity: 1\n   https://tsena.example/product/sobika/\n\nThank you!'
		);
	} );
} );

describe( 'whatsappMessage', () => {
	it( 'keeps the whole summary when it fits', () => {
		const selection = selectionOf( shirt(), basket() );

		expect( whatsappMessage( selection, TEMPLATE ) ).toEqual( {
			text: buildMessage( selection, TEMPLATE ),
			complete: true,
		} );
	} );

	it( 'keeps the first lines that fit, and tells how many products are left out', () => {
		const items = Array.from( { length: 40 }, ( _, index ) =>
			shirt( {
				variation_id: 1000 + index,
				variation_label: `Reference ${ index + 1 }`,
			} )
		);
		const selection = selectionOf( ...items );

		const { text, complete } = whatsappMessage( selection, TEMPLATE );

		expect( complete ).toBe( false );
		expect( Array.from( text ).length ).toBeLessThanOrEqual(
			WHATSAPP_LIMIT
		);
		expect( text.startsWith( TEMPLATE.intro ) ).toBe( true );
		expect( text ).toContain( '1. Shirt — Reference 1\n' );
		const shown = text.match( /^\d+\. /gm ).length;
		expect( text ).toContain( `… and ${ 40 - shown } other products.` );
		// The total of the whole selection would not match the lines shown.
		expect( text ).not.toContain( 'Total' );
	} );

	it( 'counts one product left out in the singular', () => {
		const selection = selectionOf(
			basket( { name: 'a'.repeat( 100 ) } ),
			basket( { product_id: 8, name: 'b'.repeat( 100 ) } )
		);

		const { text } = whatsappMessage( selection, TEMPLATE, 250 );

		expect( text ).toContain( '1. aaa' );
		expect( text ).toContain( '… and 1 other product.' );
	} );

	it( 'counts characters, not code units', () => {
		const selection = selectionOf( basket( { name: '🧺'.repeat( 50 ) } ) );
		const full = buildMessage( selection, TEMPLATE );

		expect(
			whatsappMessage( selection, TEMPLATE, Array.from( full ).length )
				.complete
		).toBe( true );
	} );
} );

describe( 'whatsappUrl', () => {
	it( 'opens a conversation with the number and the encoded message', () => {
		expect( whatsappUrl( '261340000000', 'Hello & 15 000 Ar\n1.' ) ).toBe(
			'https://wa.me/261340000000?text=Hello%20%26%2015%20000%20Ar%0A1.'
		);
	} );
} );
