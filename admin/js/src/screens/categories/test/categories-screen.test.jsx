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
import { fakeApi, openCatalog } from '../../../test/catalog-helpers';

vi.mock( '../../../api/client', async () => ( {
	...( await vi.importActual( '../../../api/client' ) ),
	request: vi.fn(),
} ) );

const one = ( items ) => ( {
	data: items,
	meta: { total: items.length, total_pages: 1, page: 1, per_page: 100 },
} );
const category = ( id, name, parent = null, extra = {} ) => ( {
	id,
	name,
	slug: name.toLowerCase(),
	description: '',
	parent,
	image_id: null,
	product_count: 0,
	...extra,
} );

beforeEach( () => {
	forgetMedia();
	openCatalog( '&tab=categories' );
} );

describe( 'Categories', () => {
	it( 'shows the tree with the products count', async () => {
		request.mockImplementation(
			fakeApi( {
				'/categories': one( [
					category( 2, 'Lamba', 1, { product_count: 4 } ),
					category( 1, 'Vêtements', null, { description: 'Akanjo' } ),
				] ),
			} )
		);

		render( <Catalog /> );

		const rows = await screen.findAllByRole( 'row' );
		expect( rows[ 1 ] ).toHaveTextContent( 'Vêtements' );
		expect( rows[ 1 ] ).toHaveTextContent( 'Akanjo' );
		expect( rows[ 2 ] ).toHaveTextContent( '— Lamba' );
		expect( rows[ 2 ] ).toHaveTextContent( '4' );
		expect(
			screen.getByRole( 'link', { name: 'Categories' } )
		).toHaveAttribute( 'aria-current', 'page' );

		await userEvent.type(
			screen.getByLabelText( 'Search categories' ),
			'lam'
		);
		expect( screen.getAllByRole( 'row' ) ).toHaveLength( 2 );
	} );

	it( 'adds a sub-category', async () => {
		let categories = [ category( 1, 'Vêtements' ) ];
		request.mockImplementation(
			fakeApi( {
				'/categories': () => one( categories ),
				'POST /categories': ( { data } ) => {
					categories = [
						...categories,
						category( 5, data.name, data.parent ),
					];
					return { data: categories[ 1 ], status: 201 };
				},
			} )
		);

		render( <Catalog /> );
		await screen.findByText( 'Vêtements' );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Add a category' } )
		);
		const dialog = screen.getByRole( 'dialog' );
		await userEvent.type(
			within( dialog ).getByLabelText( 'Name' ),
			'Lamba'
		);
		await userEvent.selectOptions(
			within( dialog ).getByLabelText( 'Parent category' ),
			'1'
		);
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Add the category' } )
		);

		expect( request ).toHaveBeenCalledWith( '/categories', {
			method: 'POST',
			data: { name: 'Lamba', parent: 1, description: '', image_id: null },
		} );
		expect(
			await screen.findByText( 'Category “Lamba” added.' )
		).toBeInTheDocument();
		await waitFor( () =>
			expect( screen.getAllByRole( 'row' )[ 2 ] ).toHaveTextContent(
				'— Lamba'
			)
		);
	} );

	it( 'edits a category with its ETag, without offering its own branch as parent', async () => {
		request.mockImplementation(
			fakeApi( {
				'/categories': one( [
					category( 1, 'Vêtements' ),
					category( 2, 'Lamba', 1 ),
					category( 3, 'Artisanat' ),
				] ),
				'/categories/1': {
					data: category( 1, 'Vêtements' ),
					etag: '"c1"',
				},
				'PATCH /categories/1': ( { data } ) => ( {
					data: category( 1, data.name ),
				} ),
			} )
		);

		render( <Catalog /> );
		const row = ( await screen.findAllByRole( 'row' ) ).find( ( r ) =>
			r.textContent.includes( 'Vêtements' )
		);
		await userEvent.click(
			within( row ).getByRole( 'button', { name: 'Edit' } )
		);
		const dialog = screen.getByRole( 'dialog' );
		const name = await within( dialog ).findByLabelText( 'Name' );

		const parents = within(
			within( dialog ).getByLabelText( 'Parent category' )
		)
			.getAllByRole( 'option' )
			.map( ( option ) => option.textContent );
		expect( parents ).toEqual( [ 'None (top level)', 'Artisanat' ] );

		await userEvent.clear( name );
		await userEvent.type( name, 'Fitafiana' );
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Save' } )
		);

		expect( request ).toHaveBeenCalledWith( '/categories/1', {
			method: 'PATCH',
			data: { name: 'Fitafiana' },
			etag: '"c1"',
		} );
		expect(
			await screen.findByText( 'Category “Fitafiana” saved.' )
		).toBeInTheDocument();
	} );

	it( 'explains why a category cannot be deleted', async () => {
		request.mockImplementation(
			fakeApi( {
				'/categories': one( [
					category( 1, 'Vêtements', null, { product_count: 3 } ),
				] ),
				'/categories/1': {
					data: category( 1, 'Vêtements' ),
					etag: '"c1"',
				},
				'DELETE /categories/1': new ApiError( {
					code: 'category_not_empty',
					status: 409,
					message: 'This category still has products.',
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
				'This category still has products.'
			)
		).toBeInTheDocument();
		expect( request ).toHaveBeenCalledWith( '/categories/1', {
			method: 'DELETE',
			etag: '"c1"',
		} );
	} );
} );
