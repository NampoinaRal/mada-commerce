/**
 * External dependencies
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import Catalog from '../../catalog';
import { ApiError, request } from '../../../api/client';
import { forgetMedia } from '../../../catalog/media';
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

const meta = ( total ) => ( {
	total,
	total_pages: Math.max( 1, Math.ceil( total / 20 ) ),
	page: 1,
	per_page: 20,
} );

beforeEach( () => {
	forgetMedia();
	openCatalog();
} );

describe( 'Product list', () => {
	it( 'shows the products with their price, categories and status', async () => {
		request.mockImplementation(
			fakeApi( {
				'/products': {
					data: [
						product( { image_id: 7 } ),
						product( {
							id: 11,
							name: 'Sobika',
							status: 'draft',
							price_type: 'on_request',
							regular_price: null,
							category_ids: [ 4 ],
						} ),
						product( {
							id: 12,
							name: 'Akanjo',
							type: 'variable',
							price_type: null,
							regular_price: null,
							compatibility: {
								is_compatible: false,
								reasons: [ 'no_valid_variation' ],
								invalid_variation_ids: [],
							},
						} ),
					],
					meta: meta( 3 ),
				},
				'/categories': { data: CATEGORIES, meta: meta( 2 ) },
				'/media': {
					data: [
						{
							id: 7,
							url: '/full.jpg',
							thumbnail_url: '/thumb.jpg',
							alt_text: 'Lamba',
						},
					],
				},
			} )
		);

		render( <Catalog /> );

		const rows = await screen.findAllByRole( 'row' );
		expect( rows ).toHaveLength( 4 );
		expect(
			within( rows[ 1 ] ).getByText( '35 000 Ar' )
		).toBeInTheDocument();
		expect(
			within( rows[ 1 ] ).getByText( 'Published' )
		).toBeInTheDocument();
		expect(
			await within( rows[ 1 ] ).findByText( 'Vêtements' )
		).toBeInTheDocument();
		expect(
			await within( rows[ 1 ] ).findByAltText( 'Lamba' )
		).toHaveAttribute( 'src', '/thumb.jpg' );
		expect(
			within( rows[ 2 ] ).getByText( 'Price on request' )
		).toBeInTheDocument();
		expect( within( rows[ 2 ] ).getByText( 'Draft' ) ).toBeInTheDocument();
		expect(
			within( rows[ 2 ] ).queryByRole( 'link', { name: 'View' } )
		).not.toBeInTheDocument();
		expect(
			within( rows[ 3 ] ).getByText( 'Price per variation' )
		).toBeInTheDocument();
		expect(
			within( rows[ 3 ] ).getByText( 'To fix in WooCommerce' )
		).toBeInTheDocument();
		expect( screen.getByText( '3 items' ) ).toBeInTheDocument();

		expect( request ).toHaveBeenCalledWith(
			'/products?page=1&per_page=20'
		);
		expect( request ).toHaveBeenCalledWith( '/media', {
			query: { include: '7', per_page: 100 },
		} );
	} );

	it( 'keeps filters and pages in the URL', async () => {
		openCatalog( '&status=draft&paged=2' );
		request.mockImplementation(
			fakeApi( {
				'/products': {
					data: [ product() ],
					meta: { total: 21, total_pages: 2, page: 2, per_page: 20 },
				},
				'/categories': { data: CATEGORIES, meta: meta( 2 ) },
			} )
		);

		render( <Catalog /> );

		expect( await screen.findByText( 'Page 2 of 2' ) ).toBeInTheDocument();
		expect( request ).toHaveBeenCalledWith(
			'/products?status=draft&page=2&per_page=20'
		);

		await userEvent.selectOptions(
			screen.getByLabelText( 'Type' ),
			'variable'
		);
		expect( window.location.search ).toBe(
			'?page=madacommerce-catalog&status=draft&type=variable'
		);
		await waitFor( () =>
			expect( request ).toHaveBeenCalledWith(
				'/products?status=draft&type=variable&page=1&per_page=20'
			)
		);

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Previous page' } )
		);
		expect( window.location.search ).toContain( 'paged=1' );
	} );

	it( 'searches once typing pauses', async () => {
		request.mockImplementation(
			fakeApi( {
				'/products': { data: [ product() ], meta: meta( 1 ) },
				'/categories': { data: [], meta: meta( 0 ) },
			} )
		);

		render( <Catalog /> );
		await userEvent.type(
			screen.getByLabelText( 'Search products' ),
			'lamba'
		);

		await waitFor( () =>
			expect( window.location.search ).toBe(
				'?page=madacommerce-catalog&search=lamba'
			)
		);
		await waitFor( () =>
			expect( request ).toHaveBeenCalledWith(
				'/products?search=lamba&page=1&per_page=20'
			)
		);
		expect( request ).not.toHaveBeenCalledWith(
			'/products?search=l&page=1&per_page=20'
		);
	} );

	it( 'tells an empty shop from filters without results', async () => {
		request.mockImplementation(
			fakeApi( {
				'/products': { data: [], meta: meta( 0 ) },
				'/categories': { data: [], meta: meta( 0 ) },
			} )
		);

		const { unmount } = render( <Catalog /> );
		expect(
			await screen.findByRole( 'link', {
				name: 'Add your first product',
			} )
		).toHaveAttribute(
			'href',
			'/wp-admin/admin.php?page=madacommerce-catalog&view=new'
		);
		unmount();

		openCatalog( '&search=nothing' );
		render( <Catalog /> );
		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Clear the filters' } )
		);
		expect( window.location.search ).toBe( '?page=madacommerce-catalog' );
	} );

	it( 'deletes a product with the ETag of the version shown', async () => {
		let products = [ product() ];
		request.mockImplementation(
			fakeApi( {
				'/products': () => ( {
					data: products,
					meta: meta( products.length ),
				} ),
				'/categories': { data: [], meta: meta( 0 ) },
				'/products/10': { data: product(), etag: '"v1"' },
				'DELETE /products/10': () => {
					products = [];
					return { status: 204 };
				},
			} )
		);

		render( <Catalog /> );
		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Delete' } )
		);
		const dialog = screen.getByRole( 'dialog' );
		expect(
			within( dialog ).getByText( 'Delete “Lamba mena”?' )
		).toBeInTheDocument();
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Delete' } )
		);

		expect(
			await screen.findByText( '“Lamba mena” was moved to the trash.' )
		).toBeInTheDocument();
		expect( request ).toHaveBeenCalledWith( '/products/10', {
			method: 'DELETE',
			etag: '"v1"',
		} );
		expect(
			await screen.findByText( 'No products yet.' )
		).toBeInTheDocument();
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
	} );

	it( 'keeps the dialog open with the reason when deleting fails', async () => {
		request.mockImplementation(
			fakeApi( {
				'/products': { data: [ product() ], meta: meta( 1 ) },
				'/categories': { data: [], meta: meta( 0 ) },
				'/products/10': { data: product(), etag: '"v1"' },
				'DELETE /products/10': new ApiError( {
					code: 'forbidden',
					status: 403,
					message: 'Not allowed.',
				} ),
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

		expect(
			await within( screen.getByRole( 'dialog' ) ).findByText(
				'Not allowed.'
			)
		).toBeInTheDocument();
	} );
} );
