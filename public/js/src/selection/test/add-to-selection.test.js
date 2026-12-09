/**
 * External dependencies
 */
import { beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import {
	chosenVariation,
	initAddToSelection,
	readQuantity,
	variationLabel,
} from '../add-to-selection';
import { STORAGE_KEY, createSelectionStore } from '../store';

const SHOP = 'https://tsena.example/';
const config = { shop: SHOP, cartUrl: 'https://tsena.example/my-selection/' };

const attr = ( value ) =>
	JSON.stringify( value ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' );

const simple = ( data = {} ) => `
	<form class="madacommerce-add-to-selection is-single" data-madacommerce-add-to-selection="${ attr(
		{
			product_id: 5,
			name: 'Lamba <b>mena</b>',
			url: 'https://tsena.example/product/lamba/',
			price_type: 'fixed',
			unit_price: '15000',
			...data,
		}
	) }">
		<label for="q">Quantity</label><input type="number" id="q" value="1">
		<button type="submit">Add to my selection</button>
		<span role="status" data-madacommerce-feedback></span>
	</form>`;

const VARIATIONS = [
	{
		variation_id: 8,
		attributes: { attribute_pa_size: 'xl' },
		price_type: 'fixed',
		unit_price: '30000',
	},
	{
		variation_id: 9,
		attributes: { attribute_pa_size: 's' },
		price_type: 'on_request',
		unit_price: null,
	},
];

const variable = () => `
	<form class="variations_form cart" data-product_variations="${ attr(
		VARIATIONS
	) }">
		<label for="pa_size">Size</label>
		<select id="pa_size" name="attribute_pa_size">
			<option value="">Choose an option</option>
			<option value="xl">Extra large</option>
			<option value="s">Small</option>
		</select>
		<div class="madacommerce-add-to-selection is-variable" data-madacommerce-variable data-madacommerce-add-to-selection="${ attr(
			{
				product_id: 7,
				name: 'Akanjo',
				url: 'https://tsena.example/product/akanjo/',
			}
		) }">
			<input type="number" value="2">
			<input type="hidden" name="variation_id" class="variation_id" value="0">
			<button type="submit">Add to my selection</button>
			<span role="status" data-madacommerce-feedback></span>
		</div>
	</form>`;

const stored = () =>
	JSON.parse( window.localStorage.getItem( STORAGE_KEY ) ).items;

const submit = ( form ) =>
	form.dispatchEvent(
		new window.Event( 'submit', { bubbles: true, cancelable: true } )
	);

beforeEach( () => {
	vi.useFakeTimers();
	window.localStorage.clear();
	document.body.innerHTML = '';
	delete window.jQuery;
} );

describe( 'Quantity', () => {
	it( 'stays between 1 and 999', () => {
		const input = document.createElement( 'input' );
		expect( readQuantity( null ) ).toBe( 1 );
		for ( const [ value, expected ] of [
			[ '3', 3 ],
			[ '0', 1 ],
			[ '-4', 1 ],
			[ '', 1 ],
			[ 'abc', 1 ],
			[ '2000', 999 ],
		] ) {
			input.value = value;
			expect( readQuantity( input ) ).toBe( expected );
		}
	} );
} );

describe( 'Add to my selection', () => {
	it( 'adds a simple product with its quantity and announces it', () => {
		document.body.innerHTML = simple();
		const store = createSelectionStore( { shop: SHOP } );
		initAddToSelection( document, store, config );
		const form = document.querySelector( 'form' );

		form.querySelector( 'input' ).value = '3';
		const event = new window.Event( 'submit', { cancelable: true } );
		form.dispatchEvent( event );
		submit( form );
		vi.runAllTimers();

		expect( event.defaultPrevented ).toBe( true );
		expect( stored() ).toEqual( [
			{
				product_id: 5,
				variation_id: null,
				variation_label: '',
				name: 'Lamba <b>mena</b>',
				quantity: 6,
				price_type: 'fixed',
				unit_price: '15000',
				url: 'https://tsena.example/product/lamba/',
			},
		] );
		const feedback = form.querySelector( '[data-madacommerce-feedback]' );
		expect( feedback ).toHaveTextContent(
			'3 × Lamba <b>mena</b> added to your selection. See my selection'
		);
		expect( feedback.querySelector( 'b' ) ).toBeNull();
		expect( feedback.querySelector( 'a' ) ).toHaveAttribute(
			'href',
			config.cartUrl
		);
	} );

	it( 'binds a form only once', () => {
		document.body.innerHTML = simple();
		const store = createSelectionStore( { shop: SHOP } );
		initAddToSelection( document, store, config );
		initAddToSelection( document, store, config );

		submit( document.querySelector( 'form' ) );

		expect( stored()[ 0 ].quantity ).toBe( 1 );
	} );

	it( 'asks for the options before adding a variable product', () => {
		document.body.innerHTML = variable();
		const store = createSelectionStore( { shop: SHOP } );
		initAddToSelection( document, store, config );

		submit( document.querySelector( 'form' ) );
		vi.runAllTimers();

		expect( window.localStorage.getItem( STORAGE_KEY ) ).toBeNull();
		const feedback = document.querySelector(
			'[data-madacommerce-feedback]'
		);
		expect( feedback ).toHaveTextContent(
			'Choose the options of the product first.'
		);
		expect( feedback ).toHaveClass( 'is-error' );
	} );

	it( 'adds the chosen variation with its label and price', () => {
		document.body.innerHTML = variable();
		const store = createSelectionStore( { shop: SHOP } );
		initAddToSelection( document, store, config );
		const form = document.querySelector( 'form' );

		form.querySelector( 'select' ).value = 'xl';
		form.querySelector( '[name="variation_id"]' ).value = '8';
		submit( form );
		form.querySelector( 'select' ).value = 's';
		form.querySelector( '[name="variation_id"]' ).value = '9';
		submit( form );
		vi.runAllTimers();

		expect(
			stored().map( ( item ) => [
				item.product_id,
				item.variation_id,
				item.variation_label,
				item.quantity,
				item.price_type,
				item.unit_price,
			] )
		).toEqual( [
			[ 7, 8, 'Size: Extra large', 2, 'fixed', '30000' ],
			[ 7, 9, 'Size: Small', 2, 'on_request', null ],
		] );
		expect(
			document.querySelector( '[data-madacommerce-feedback]' )
		).toHaveTextContent(
			'2 × Akanjo (Size: Small) added to your selection.'
		);
	} );

	it( 'uses the variation WooCommerce loaded when the form does not list them', () => {
		document.body.innerHTML = variable();
		const form = document.querySelector( 'form' );
		form.dataset.product_variations = 'false';
		form.querySelector( '[name="variation_id"]' ).value = '12';

		expect( chosenVariation( form, null ) ).toBeNull();
		expect(
			chosenVariation( form, { variation_id: 12, price_type: 'fixed' } )
		).toEqual( { variation_id: 12, price_type: 'fixed' } );
		expect( chosenVariation( form, { variation_id: 8 } ) ).toBeNull();
	} );

	it( 'names an attribute without a label from its field', () => {
		document.body.innerHTML = `<form><select name="attribute_pa_shoe-size"><option value="40" selected>40</option></select></form>`;

		expect( variationLabel( document.querySelector( 'form' ) ) ).toBe(
			'shoe size: 40'
		);
	} );

	it( 'warns when the browser does not keep the selection', () => {
		document.body.innerHTML = simple( {
			price_type: 'on_request',
			unit_price: null,
		} );
		const store = createSelectionStore( { shop: SHOP, storage: null } );
		initAddToSelection( document, store, config );

		submit( document.querySelector( 'form' ) );
		vi.runAllTimers();

		expect( store.read().selection.items[ 0 ].price_type ).toBe(
			'on_request'
		);
		const feedback = document.querySelector(
			'[data-madacommerce-feedback]'
		);
		expect( feedback ).toHaveTextContent(
			'it will be lost when you leave this page'
		);
		expect( feedback.querySelector( 'a' ) ).toBeNull();
	} );
} );
