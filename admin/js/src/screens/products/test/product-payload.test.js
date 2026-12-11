/**
 * External dependencies
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import { productPayload } from '../product-editor';

const initial = {
	name: 'Lamba',
	status: 'draft',
	price_type: 'fixed',
	regular_price: '35000',
	sku: '',
	short_description: '',
	description: '',
	category_ids: [ 3 ],
	image_id: null,
	gallery_ids: [],
};

describe( 'productPayload', () => {
	it( 'sends every field and the type for a new product', () => {
		const body = productPayload(
			{ ...initial, regular_price: '35 000' },
			null,
			'simple'
		);

		expect( body ).toEqual( {
			...initial,
			attributes: [],
			type: 'simple',
		} );
	} );

	it( 'lets the server publish a new variable product with its first variation', () => {
		const form = { ...initial, status: 'publish' };

		expect( productPayload( form, null, 'variable' ) ).not.toHaveProperty(
			'status'
		);
		expect( productPayload( form, null, 'simple' ).status ).toBe(
			'publish'
		);
		expect(
			productPayload( { ...form, status: 'draft' }, null, 'variable' )
				.status
		).toBe( 'draft' );
	} );

	it( 'sends only the changed fields of an existing product', () => {
		expect( productPayload( initial, initial, 'simple' ) ).toEqual( {} );
		expect(
			productPayload(
				{ ...initial, name: 'Lamba mena', category_ids: [ 3, 4 ] },
				initial,
				'simple'
			)
		).toEqual( { name: 'Lamba mena', category_ids: [ 3, 4 ] } );
	} );

	it( 'sends the price with its mode, and no price for a product on request', () => {
		expect(
			productPayload(
				{ ...initial, regular_price: '40 000' },
				initial,
				'simple'
			)
		).toEqual( {
			regular_price: '40000',
			price_type: 'fixed',
		} );
		expect(
			productPayload(
				{ ...initial, price_type: 'on_request' },
				initial,
				'simple'
			)
		).toEqual( {
			price_type: 'on_request',
		} );
	} );

	it( 'never sends prices for a variable product', () => {
		expect(
			productPayload(
				{
					...initial,
					regular_price: '1',
					price_type: 'on_request',
					name: 'X',
				},
				initial,
				'variable'
			)
		).toEqual( { name: 'X' } );
	} );
} );
