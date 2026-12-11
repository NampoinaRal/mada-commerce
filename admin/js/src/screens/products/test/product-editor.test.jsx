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
import { setNavigationGuard } from '../../../router';
import {
	CATEGORIES,
	fakeApi,
	openCatalog,
	product,
} from '../../../test/catalog-helpers';

vi.mock( '../../../api/client', async () => ( {
	...( await vi.importActual( '../../../api/client' ) ),
	request: vi.fn(),
} ) );

const categories = {
	data: CATEGORIES,
	meta: { total: 2, total_pages: 1, page: 1, per_page: 100 },
};

beforeEach( () => {
	forgetMedia();
} );

afterEach( () => setNavigationGuard( null ) );

describe( 'Product editor', () => {
	it( 'creates a simple product and opens it', async () => {
		openCatalog( '&view=new' );
		request.mockImplementation(
			fakeApi( {
				'/categories': categories,
				'POST /products': ( { data } ) => ( {
					data: product( { ...data, id: 42 } ),
					status: 201,
				} ),
				'/products/42': {
					data: product( { id: 42, name: 'Sobika' } ),
					etag: '"v1"',
				},
			} )
		);

		render( <Catalog /> );
		expect(
			screen.getByRole( 'button', { name: 'Create the product' } )
		).toBeDisabled();

		await userEvent.type( screen.getByLabelText( 'Name' ), 'Sobika' );
		await userEvent.type(
			screen.getByLabelText( 'Price in ariary' ),
			'12 500'
		);
		expect( screen.getByText( 'Shown as 12 500 Ar.' ) ).toBeInTheDocument();
		await userEvent.click( await screen.findByLabelText( 'Lamba' ) );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Create the product' } )
		);

		expect( request ).toHaveBeenCalledWith( '/products', {
			method: 'POST',
			data: {
				type: 'simple',
				name: 'Sobika',
				status: 'publish',
				price_type: 'fixed',
				regular_price: '12500',
				sku: '',
				short_description: '',
				description: '',
				category_ids: [ 4 ],
				image_id: null,
				gallery_ids: [],
				attributes: [],
			},
		} );
		await waitFor( () =>
			expect( window.location.search ).toBe(
				'?page=madacommerce-catalog&view=edit&id=42'
			)
		);
		expect(
			await screen.findByText( 'Product created.' )
		).toBeInTheDocument();
		expect( screen.getByLabelText( 'Name' ) ).toHaveValue( 'Sobika' );
	} );

	it( 'saves only the changed fields, with the ETag', async () => {
		openCatalog( '&view=edit&id=10' );
		request.mockImplementation(
			fakeApi( {
				'/categories': categories,
				'/products/10': { data: product(), etag: '"v1"' },
				'PATCH /products/10': ( { data } ) => ( {
					data: product( data ),
					etag: '"v2"',
				} ),
			} )
		);

		render( <Catalog /> );
		const name = await screen.findByLabelText( 'Name' );
		expect( screen.getByRole( 'button', { name: 'Save' } ) ).toBeDisabled();

		await userEvent.clear( name );
		await userEvent.type( name, 'Lamba landy' );
		await userEvent.click( screen.getByLabelText( 'Visible in the shop' ) );
		await userEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );

		expect( request ).toHaveBeenCalledWith( '/products/10', {
			method: 'PATCH',
			data: { name: 'Lamba landy', status: 'draft' },
			etag: '"v1"',
		} );
		expect(
			await screen.findByText( 'Product saved.' )
		).toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Save' } ) ).toBeDisabled();

		await userEvent.type( name, '!' );
		await userEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect( request ).toHaveBeenLastCalledWith( '/products/10', {
			method: 'PATCH',
			data: { name: 'Lamba landy!' },
			etag: '"v2"',
		} );
	} );

	it( 'switches to price on request without sending the old price', async () => {
		openCatalog( '&view=edit&id=10' );
		request.mockImplementation(
			fakeApi( {
				'/categories': categories,
				'/products/10': { data: product(), etag: '"v1"' },
				'PATCH /products/10': () => ( {
					data: product( {
						price_type: 'on_request',
						regular_price: null,
					} ),
					etag: '"v2"',
				} ),
			} )
		);

		render( <Catalog /> );
		await userEvent.click(
			await screen.findByLabelText( /Price on request/ )
		);
		expect(
			screen.queryByLabelText( 'Price in ariary' )
		).not.toBeInTheDocument();
		await userEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );

		expect( request ).toHaveBeenCalledWith( '/products/10', {
			method: 'PATCH',
			data: { price_type: 'on_request' },
			etag: '"v1"',
		} );
	} );

	it( 'shows the errors of the server next to their fields', async () => {
		openCatalog( '&view=new' );
		request.mockImplementation(
			fakeApi( {
				'/categories': categories,
				'POST /products': new ApiError( {
					code: 'validation_error',
					status: 422,
					message: 'Some fields are invalid.',
					data: {
						errors: {
							regular_price: [
								'The price must be a whole number of ariary.',
							],
						},
					},
				} ),
			} )
		);

		render( <Catalog /> );
		await userEvent.type( screen.getByLabelText( 'Name' ), 'Sobika' );
		await userEvent.type(
			screen.getByLabelText( 'Price in ariary' ),
			'12,5'
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Create the product' } )
		);

		expect(
			await screen.findByText( 'Some fields are invalid.' )
		).toBeInTheDocument();
		const message = screen.getByText(
			'The price must be a whole number of ariary.'
		);
		expect( screen.getByLabelText( 'Price in ariary' ) ).toHaveAttribute(
			'aria-describedby',
			expect.stringContaining( message.parentElement.id )
		);
		expect( window.location.search ).toBe(
			'?page=madacommerce-catalog&view=new'
		);
	} );

	it( 'reloads the product after a conflict', async () => {
		openCatalog( '&view=edit&id=10' );
		let version = 1;
		request.mockImplementation(
			fakeApi( {
				'/categories': categories,
				'/products/10': () => ( {
					data: product( {
						name:
							version === 1
								? 'Lamba mena'
								: 'Lamba from the phone',
					} ),
					etag: `"v${ version }"`,
				} ),
				'PATCH /products/10': () => {
					version = 2;
					return new ApiError( {
						code: 'precondition_failed',
						status: 412,
						message: 'Changed elsewhere.',
					} );
				},
			} )
		);

		render( <Catalog /> );
		await userEvent.type(
			await screen.findByLabelText( 'Name' ),
			' landy'
		);
		await userEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );
		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Reload' } )
		);

		await waitFor( () =>
			expect( screen.getByLabelText( 'Name' ) ).toHaveValue(
				'Lamba from the phone'
			)
		);
		expect(
			screen.queryByText( 'Changed elsewhere.' )
		).not.toBeInTheDocument();
	} );

	it( 'shows a product changed outside MadaCommerce read-only, but deletable', async () => {
		openCatalog( '&view=edit&id=10' );
		request.mockImplementation(
			fakeApi( {
				'/categories': categories,
				'/products/10': {
					data: product( {
						compatibility: {
							is_compatible: false,
							reasons: [ 'sale_price_not_supported' ],
							invalid_variation_ids: [],
						},
					} ),
					etag: '"v1"',
				},
			} )
		);

		render( <Catalog /> );

		expect(
			await screen.findByText( /cannot be edited here/ )
		).toBeInTheDocument();
		expect(
			screen.getByText(
				'The product has a sale price, which MadaCommerce does not use.'
			)
		).toBeInTheDocument();
		expect( screen.getByLabelText( 'Name' ) ).toBeDisabled();
		expect(
			screen.queryByRole( 'button', { name: 'Save' } )
		).not.toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Delete' } )
		).toBeEnabled();
	} );

	it( 'deletes the product and returns to the list', async () => {
		openCatalog( '&view=edit&id=10' );
		request.mockImplementation(
			fakeApi( {
				'/categories': categories,
				'/products/10': { data: product(), etag: '"v1"' },
				'DELETE /products/10': { status: 204 },
				'/products': {
					data: [],
					meta: { total: 0, total_pages: 1, page: 1, per_page: 20 },
				},
			} )
		);

		render( <Catalog /> );
		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Delete' } )
		);
		await userEvent.click(
			within( screen.getByRole( 'dialog' ) ).getByRole( 'button', {
				name: 'Delete',
			} )
		);

		expect( request ).toHaveBeenCalledWith( '/products/10', {
			method: 'DELETE',
			etag: '"v1"',
		} );
		expect(
			await screen.findByText( '“Lamba mena” was moved to the trash.' )
		).toBeInTheDocument();
		expect( window.location.search ).toBe( '?page=madacommerce-catalog' );
	} );

	it( 'asks before leaving unsaved changes', async () => {
		openCatalog( '&view=edit&id=10' );
		request.mockImplementation(
			fakeApi( {
				'/categories': categories,
				'/products/10': { data: product(), etag: '"v1"' },
			} )
		);
		const confirm = vi.spyOn( window, 'confirm' ).mockReturnValue( false );

		render( <Catalog /> );
		await userEvent.type( await screen.findByLabelText( 'Name' ), '!' );
		await userEvent.click(
			screen.getByRole( 'link', { name: '← All products' } )
		);

		expect( confirm ).toHaveBeenCalledWith(
			'The changes to this product are not saved. Leave anyway?'
		);
		expect( window.location.search ).toBe(
			'?page=madacommerce-catalog&view=edit&id=10'
		);
	} );

	it( 'explains why a product cannot be opened', async () => {
		openCatalog( '&view=edit&id=99' );
		request.mockImplementation(
			fakeApi( {
				'/categories': categories,
				'/products/99': new ApiError( {
					code: 'product_not_found',
					status: 404,
					message: 'Product not found.',
				} ),
			} )
		);

		render( <Catalog /> );

		expect(
			await screen.findByText( 'Product not found.' )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'link', { name: 'Back to the products' } )
		).toBeInTheDocument();
	} );
} );
