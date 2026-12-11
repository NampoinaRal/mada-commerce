/**
 * External dependencies
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import Catalog from '../../catalog';
import { ApiError, request } from '../../../api/client';
import { forgetMedia } from '../../../catalog/media';
import { forgetTerms } from '../../../catalog/terms';
import { setNavigationGuard } from '../../../router';
import {
	CATEGORIES,
	fakeApi,
	openCatalog,
	product,
} from '../../../test/catalog-helpers';
import { attributesPayload, toAttributeRows } from '../attributes-editor';
import { variationLabel, variationPayload } from '../variations-panel';

vi.mock( '../../../api/client', async () => ( {
	...( await vi.importActual( '../../../api/client' ) ),
	request: vi.fn(),
} ) );

const one = ( items ) => ( {
	data: items,
	meta: { total: items.length, total_pages: 1, page: 1, per_page: 100 },
} );
const COLOUR = {
	id: 5,
	name: 'Couleur',
	slug: 'couleur',
	type: 'select',
	order_by: 'menu_order',
	has_archives: false,
};
const TERMS = [
	{ id: 18, name: 'Mena', slug: 'mena', description: '' },
	{ id: 19, name: 'Manga', slug: 'manga', description: '' },
];
const ATTRIBUTES = [
	{
		attribute_id: 5,
		name: 'Couleur',
		term_ids: [ 18, 19 ],
		visible: true,
		variation: true,
	},
	{ name: 'Habe', options: [ 'S', 'M' ], visible: true, variation: true },
];
const variation = ( id, attributes, changes = {} ) => ( {
	id,
	parent_id: 50,
	enabled: true,
	attributes,
	sku: '',
	price_type: 'fixed',
	regular_price: '20000',
	image_id: null,
	is_valid: true,
	reasons: [],
	...changes,
} );
const shared = {
	'/categories': one( CATEGORIES ),
	'/attributes': one( [ COLOUR ] ),
	'/attributes/5/terms': one( TERMS ),
};

beforeEach( () => {
	forgetMedia();
	forgetTerms();
} );

afterEach( () => setNavigationGuard( null ) );

describe( 'Attribute and variation payloads', () => {
	it( 'leaves out the name of global attributes and the client keys', () => {
		expect( attributesPayload( toAttributeRows( ATTRIBUTES ) ) ).toEqual( [
			{
				attribute_id: 5,
				term_ids: [ 18, 19 ],
				visible: true,
				variation: true,
			},
			{
				name: 'Habe',
				options: [ 'S', 'M' ],
				visible: true,
				variation: true,
			},
		] );
	} );

	it( 'names a variation and builds its body', () => {
		const terms = { 5: TERMS };
		expect(
			variationLabel(
				{
					attributes: [
						{ attribute_id: 5, term_id: 19 },
						{ name: 'Habe', option: null },
					],
				},
				ATTRIBUTES,
				terms
			)
		).toBe( 'Couleur: Manga · Habe: any' );

		const values = {
			values: { 0: '18', 1: '' },
			price_type: 'fixed',
			regular_price: '20 000',
			sku: '',
			image_id: null,
		};
		expect( variationPayload( values, null, ATTRIBUTES ) ).toEqual( {
			attributes: [
				{ attribute_id: 5, term_id: 18 },
				{ name: 'Habe', option: null },
			],
			price_type: 'fixed',
			regular_price: '20000',
			sku: '',
			image_id: null,
		} );
		expect(
			variationPayload(
				{ ...values, price_type: 'on_request' },
				{ price_type: 'on_request' },
				ATTRIBUTES
			)
		).toEqual( {
			price_type: 'on_request',
		} );
	} );
} );

describe( 'Variable products', () => {
	it( 'creates a variable product with a global and a custom attribute', async () => {
		openCatalog( '&view=new' );
		request.mockImplementation(
			fakeApi( {
				...shared,
				'POST /products': ( { data } ) => ( {
					data: product( { ...data, id: 50, type: 'variable' } ),
					status: 201,
				} ),
				'/products/50': {
					data: product( {
						id: 50,
						type: 'variable',
						attributes: ATTRIBUTES,
					} ),
					etag: '"v1"',
				},
				'/products/50/variations': one( [] ),
			} )
		);

		render( <Catalog /> );
		await userEvent.type(
			screen.getAllByLabelText( 'Name' )[ 0 ],
			'Akanjo'
		);
		await userEvent.click( screen.getByLabelText( /^Variable product/ ) );
		expect(
			screen.queryByLabelText( 'Price in ariary' )
		).not.toBeInTheDocument();
		expect(
			screen.getByText(
				'Visitors will see this product once it has a valid variation.'
			)
		).toBeInTheDocument();

		const add = screen.getByLabelText( 'Add an attribute' );
		await waitFor( () =>
			expect(
				within( add ).getByRole( 'option', { name: 'Couleur' } )
			).toBeInTheDocument()
		);
		await userEvent.selectOptions( add, '5' );
		await userEvent.click( screen.getByRole( 'button', { name: 'Add' } ) );
		await userEvent.click( await screen.findByLabelText( 'Mena' ) );
		await userEvent.click( screen.getByLabelText( 'Manga' ) );
		// Once used, the attribute is no longer offered.
		expect(
			within( add ).queryByRole( 'option', { name: 'Couleur' } )
		).not.toBeInTheDocument();

		await userEvent.selectOptions( add, 'custom' );
		await userEvent.click( screen.getByRole( 'button', { name: 'Add' } ) );
		const custom = screen.getByRole( 'group', {
			name: 'Custom attribute',
		} );
		await userEvent.type(
			within( custom ).getByLabelText( 'Name' ),
			'Habe'
		);
		await userEvent.type(
			within( custom ).getByLabelText( 'Values' ),
			'S{Enter}M{Enter}'
		);

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Create the product' } )
		);

		const body = request.mock.calls.find(
			( [ path, options ] ) =>
				path === '/products' && options?.method === 'POST'
		)[ 1 ].data;
		expect( body.type ).toBe( 'variable' );
		expect( body ).not.toHaveProperty( 'regular_price' );
		// Published by the server with its first valid variation.
		expect( body ).not.toHaveProperty( 'status' );
		expect( body.attributes ).toEqual( [
			{
				attribute_id: 5,
				term_ids: [ 18, 19 ],
				visible: true,
				variation: true,
			},
			{
				name: 'Habe',
				options: [ 'S', 'M' ],
				visible: true,
				variation: true,
			},
		] );
		expect(
			await screen.findByRole( 'button', { name: 'Add a variation' } )
		).toBeInTheDocument();
	}, 15000 ); // About twenty user interactions: slow on a busy machine.

	it( 'adds a variation, and saving a variation never saves the product', async () => {
		openCatalog( '&view=edit&id=50' );
		let variations = [
			variation( 61, [
				{ attribute_id: 5, term_id: 18 },
				{ name: 'Habe', option: null },
			] ),
		];
		request.mockImplementation(
			fakeApi( {
				...shared,
				'/products/50': () => ( {
					data: product( {
						id: 50,
						type: 'variable',
						attributes: ATTRIBUTES,
						variation_ids: variations.map( ( v ) => v.id ),
					} ),
					etag: '"v1"',
				} ),
				'/products/50/variations': () => one( variations ),
				'POST /products/50/variations': ( { data } ) => {
					variations = [
						...variations,
						variation( 62, data.attributes, {
							price_type: data.price_type,
							regular_price: '',
						} ),
					];
					return { data: variations[ 1 ], status: 201 };
				},
				'/products/50/variations/61': () => ( {
					data: variations[ 0 ],
					etag: '"w1"',
				} ),
				'PATCH /products/50/variations/61': ( { data } ) => {
					variations = [
						{ ...variations[ 0 ], ...data },
						variations[ 1 ],
					];
					return { data: variations[ 0 ] };
				},
			} )
		);

		render( <Catalog /> );
		expect(
			await screen.findByText( 'Couleur: Mena · Habe: any' )
		).toBeInTheDocument();

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Add a variation' } )
		);
		let dialog = screen.getByRole( 'dialog' );
		await userEvent.selectOptions(
			within( dialog ).getByLabelText( 'Couleur' ),
			'19'
		);
		await userEvent.selectOptions(
			within( dialog ).getByLabelText( 'Habe' ),
			'M'
		);
		await userEvent.click(
			within( dialog ).getByLabelText( 'Price on request' )
		);
		await userEvent.click(
			within( dialog ).getByRole( 'button', {
				name: 'Add the variation',
			} )
		);

		expect( request ).toHaveBeenCalledWith( '/products/50/variations', {
			method: 'POST',
			data: {
				attributes: [
					{ attribute_id: 5, term_id: 19 },
					{ name: 'Habe', option: 'M' },
				],
				price_type: 'on_request',
				sku: '',
				image_id: null,
			},
		} );
		expect(
			await screen.findByText( 'Couleur: Manga · Habe: M' )
		).toBeInTheDocument();

		const row = screen
			.getAllByRole( 'row' )
			.find( ( r ) => r.textContent.includes( 'Mena' ) );
		await userEvent.click(
			within( row ).getByRole( 'button', { name: 'Edit' } )
		);
		dialog = screen.getByRole( 'dialog' );
		const price =
			await within( dialog ).findByLabelText( 'Price in ariary' );
		await userEvent.clear( price );
		await userEvent.type( price, '22500{Enter}' );

		expect(
			await screen.findByText( 'Variation saved.' )
		).toBeInTheDocument();
		expect( request ).toHaveBeenCalledWith( '/products/50/variations/61', {
			method: 'PATCH',
			data: { price_type: 'fixed', regular_price: '22500' },
			etag: '"w1"',
		} );
		expect(
			request.mock.calls.filter(
				( [ path, options ] ) =>
					path === '/products/50' && options?.method
			)
		).toEqual( [] );
		expect(
			screen.queryByText( 'Product saved.' )
		).not.toBeInTheDocument();
	} );

	it( 'explains why the last variation cannot be deleted', async () => {
		openCatalog( '&view=edit&id=50' );
		const only = variation( 61, [
			{ attribute_id: 5, term_id: 18 },
			{ name: 'Habe', option: 'S' },
		] );
		request.mockImplementation(
			fakeApi( {
				...shared,
				'/products/50': {
					data: product( {
						id: 50,
						type: 'variable',
						attributes: ATTRIBUTES,
						variation_ids: [ 61 ],
					} ),
					etag: '"v1"',
				},
				'/products/50/variations': one( [ only ] ),
				'/products/50/variations/61': { data: only, etag: '"w1"' },
				'DELETE /products/50/variations/61': new ApiError( {
					code: 'last_variation_protected',
					status: 409,
					message:
						'A published variable product keeps at least one variation.',
				} ),
			} )
		);

		render( <Catalog /> );
		const row = (
			await screen.findByText( 'Couleur: Mena · Habe: S' )
		).closest( 'tr' );
		await userEvent.click(
			within( row ).getByRole( 'button', { name: 'Delete' } )
		);
		await userEvent.click(
			within( screen.getByRole( 'dialog' ) ).getByRole( 'button', {
				name: 'Delete',
			} )
		);

		expect(
			await within( screen.getByRole( 'dialog' ) ).findByText(
				'A published variable product keeps at least one variation.'
			)
		).toBeInTheDocument();
		expect( request ).toHaveBeenCalledWith( '/products/50/variations/61', {
			method: 'DELETE',
			etag: '"w1"',
		} );
	} );
} );
