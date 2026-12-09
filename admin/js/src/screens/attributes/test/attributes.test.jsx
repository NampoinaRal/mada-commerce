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
import { forgetTerms } from '../../../catalog/terms';
import { fakeApi, openCatalog } from '../../../test/catalog-helpers';

vi.mock( '../../../api/client', async () => ( {
	...( await vi.importActual( '../../../api/client' ) ),
	request: vi.fn(),
} ) );

const one = ( items ) => ( {
	data: items,
	meta: { total: items.length, total_pages: 1, page: 1, per_page: 100 },
} );
const colour = {
	id: 5,
	name: 'Couleur',
	slug: 'couleur',
	type: 'select',
	order_by: 'menu_order',
	has_archives: false,
};

beforeEach( () => forgetTerms() );

describe( 'Attributes', () => {
	it( 'lists the attributes and opens a new one after creating it', async () => {
		openCatalog( '&tab=attributes' );
		request.mockImplementation(
			fakeApi( {
				'/attributes': one( [ colour ] ),
				'POST /attributes': ( { data } ) => ( {
					data: { ...colour, id: 9, ...data, slug: 'habe' },
					status: 201,
				} ),
				'/attributes/9': {
					data: { ...colour, id: 9, name: 'Habe', slug: 'habe' },
					etag: '"a9"',
				},
				'/attributes/9/terms': one( [] ),
			} )
		);

		render( <Catalog /> );
		expect(
			await screen.findByRole( 'link', { name: 'Couleur' } )
		).toHaveAttribute(
			'href',
			'/wp-admin/admin.php?page=madacommerce-catalog&tab=attributes&attribute=5'
		);
		expect( screen.getByText( 'Custom order' ) ).toBeInTheDocument();

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Add an attribute' } )
		);
		const dialog = screen.getByRole( 'dialog' );
		await userEvent.type(
			within( dialog ).getByLabelText( 'Name' ),
			'Habe'
		);
		await userEvent.click(
			within( dialog ).getByRole( 'button', {
				name: 'Add the attribute',
			} )
		);

		expect( request ).toHaveBeenCalledWith( '/attributes', {
			method: 'POST',
			data: { name: 'Habe', order_by: 'menu_order', has_archives: false },
		} );
		expect(
			await screen.findByText( 'Attribute added. Now add its values.' )
		).toBeInTheDocument();
		expect( window.location.search ).toBe(
			'?page=madacommerce-catalog&tab=attributes&attribute=9'
		);
		expect(
			screen.getByRole( 'heading', { name: 'Attribute: Habe' } )
		).toBeInTheDocument();
	} );

	it( 'adds, renames and deletes values', async () => {
		openCatalog( '&tab=attributes&attribute=5' );
		let terms = [ { id: 18, name: 'Mena', slug: 'mena', description: '' } ];
		request.mockImplementation(
			fakeApi( {
				'/attributes/5': { data: colour, etag: '"a1"' },
				'/attributes/5/terms': () => one( terms ),
				'POST /attributes/5/terms': ( { data } ) => {
					terms = [
						...terms,
						{ id: 19, slug: 'manga', description: '', ...data },
					];
					return { data: terms[ 1 ], status: 201 };
				},
				'/attributes/5/terms/19': () => ( {
					data: terms[ 1 ],
					etag: '"t19"',
				} ),
				'PATCH /attributes/5/terms/19': ( { data } ) => {
					terms = [ terms[ 0 ], { ...terms[ 1 ], ...data } ];
					return { data: terms[ 1 ] };
				},
				'/attributes/5/terms/18': () => ( {
					data: terms[ 0 ],
					etag: '"t18"',
				} ),
				'DELETE /attributes/5/terms/18': new ApiError( {
					code: 'term_in_use',
					status: 409,
					message: 'Value in use.',
				} ),
			} )
		);

		render( <Catalog /> );
		await screen.findByText( 'Mena' );

		await userEvent.type( screen.getByLabelText( 'New value' ), 'Manga' );
		await userEvent.click( screen.getByRole( 'button', { name: 'Add' } ) );
		expect(
			await screen.findByText( 'Value “Manga” added.' )
		).toBeInTheDocument();
		expect( screen.getByLabelText( 'New value' ) ).toHaveValue( '' );

		const manga = ( await screen.findAllByRole( 'row' ) ).find( ( r ) =>
			r.textContent.includes( 'Manga' )
		);
		await userEvent.click(
			within( manga ).getByRole( 'button', { name: 'Edit' } )
		);
		const dialog = screen.getByRole( 'dialog' );
		const name = await within( dialog ).findByLabelText( 'Value' );
		await userEvent.clear( name );
		await userEvent.type( name, 'Manga be' );
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Save' } )
		);
		expect( request ).toHaveBeenCalledWith( '/attributes/5/terms/19', {
			method: 'PATCH',
			data: { name: 'Manga be' },
			etag: '"t19"',
		} );
		expect(
			await screen.findByText( 'Value “Manga be” saved.' )
		).toBeInTheDocument();

		const mena = screen
			.getAllByRole( 'row' )
			.find( ( r ) => r.textContent.includes( 'Mena' ) );
		await userEvent.click(
			within( mena ).getByRole( 'button', { name: 'Delete' } )
		);
		await userEvent.click(
			within( screen.getByRole( 'dialog' ) ).getByRole( 'button', {
				name: 'Delete',
			} )
		);
		expect(
			await within( screen.getByRole( 'dialog' ) ).findByText(
				'Value in use.'
			)
		).toBeInTheDocument();
	} );

	it( 'saves the settings with the ETag and deletes the attribute', async () => {
		openCatalog( '&tab=attributes&attribute=5' );
		request.mockImplementation(
			fakeApi( {
				'/attributes': one( [] ),
				'/attributes/5': { data: colour, etag: '"a1"' },
				'/attributes/5/terms': one( [] ),
				'PATCH /attributes/5': ( { data } ) => ( {
					data: { ...colour, ...data },
					etag: '"a2"',
				} ),
				'DELETE /attributes/5': { status: 204 },
			} )
		);

		render( <Catalog /> );
		await userEvent.selectOptions(
			await screen.findByLabelText( 'Order of the values on the shop' ),
			'name'
		);
		await userEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect( request ).toHaveBeenCalledWith( '/attributes/5', {
			method: 'PATCH',
			data: { order_by: 'name' },
			etag: '"a1"',
		} );
		expect(
			await screen.findByText( 'Attribute saved.' )
		).toBeInTheDocument();

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Delete the attribute' } )
		);
		await userEvent.click(
			within( screen.getByRole( 'dialog' ) ).getByRole( 'button', {
				name: 'Delete',
			} )
		);
		expect( request ).toHaveBeenCalledWith( '/attributes/5', {
			method: 'DELETE',
			etag: '"a2"',
		} );
		await waitFor( () =>
			expect( window.location.search ).toBe(
				'?page=madacommerce-catalog&tab=attributes'
			)
		);
		expect(
			await screen.findByText( 'Attribute “Couleur” deleted.' )
		).toBeInTheDocument();
	} );
} );
