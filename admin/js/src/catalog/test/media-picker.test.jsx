/**
 * External dependencies
 */
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import { ImageField } from '../image-fields';
import MediaPicker from '../media-picker';
import { forgetMedia } from '../media';
import { ApiError, request } from '../../api/client';
import { fakeApi } from '../../test/catalog-helpers';

vi.mock( '../../api/client', async () => ( {
	...( await vi.importActual( '../../api/client' ) ),
	request: vi.fn(),
} ) );

const image = ( id ) => ( {
	id,
	url: `/full-${ id }.jpg`,
	thumbnail_url: `/thumb-${ id }.jpg`,
	alt_text: `Photo ${ id }`,
} );

beforeEach( () => forgetMedia() );

describe( 'MediaPicker', () => {
	it( 'lists images page by page and returns the chosen ones', async () => {
		request.mockImplementation(
			fakeApi( {
				'/media': ( { query } ) =>
					query.page === 1
						? {
								data: [ image( 1 ), image( 2 ) ],
								meta: {
									total: 3,
									total_pages: 2,
									page: 1,
									per_page: 24,
								},
							}
						: {
								data: [ image( 3 ) ],
								meta: {
									total: 3,
									total_pages: 2,
									page: 2,
									per_page: 24,
								},
							},
			} )
		);
		const onSelect = vi.fn();

		render(
			<MediaPicker
				multiple
				title="Gallery"
				onSelect={ onSelect }
				onClose={ vi.fn() }
			/>
		);

		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Photo 2' } )
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Show more images' } )
		);
		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Photo 3' } )
		);
		expect(
			screen.getByRole( 'button', { name: 'Photo 3' } )
		).toHaveAttribute( 'aria-pressed', 'true' );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Use 2 images' } )
		);

		expect( onSelect ).toHaveBeenCalledWith( [ 2, 3 ] );
	} );

	it( 'uploads an image with its description and selects it', async () => {
		request.mockImplementation(
			fakeApi( {
				'/media': {
					data: [ image( 1 ) ],
					meta: { total: 1, total_pages: 1, page: 1, per_page: 24 },
				},
				'POST /media': ( { body } ) => {
					expect( body.get( 'file' ).name ).toBe( 'lamba.webp' );
					expect( body.get( 'alt_text' ) ).toBe( 'Lamba rouge' );
					return { data: image( 5 ), status: 201 };
				},
			} )
		);
		const onSelect = vi.fn();
		const { container } = render(
			<MediaPicker
				title="Image"
				onSelect={ onSelect }
				onClose={ vi.fn() }
			/>
		);

		await screen.findByRole( 'button', { name: 'Photo 1' } );
		await userEvent.type(
			screen.getByLabelText( 'Description of the next image (optional)' ),
			'Lamba rouge'
		);
		await userEvent.upload(
			container.ownerDocument.querySelector( 'input[type="file"]' ),
			new window.File( [ 'x' ], 'lamba.webp', { type: 'image/webp' } )
		);

		expect(
			await screen.findByRole( 'button', { name: 'Photo 5' } )
		).toHaveAttribute( 'aria-pressed', 'true' );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Use this image' } )
		);
		expect( onSelect ).toHaveBeenCalledWith( [ 5 ] );
	} );

	it( 'explains a refused upload', async () => {
		request.mockImplementation(
			fakeApi( {
				'/media': {
					data: [],
					meta: { total: 0, total_pages: 1, page: 1, per_page: 24 },
				},
				'POST /media': new ApiError( {
					code: 'media_type_not_allowed',
					status: 422,
					message: 'Only JPEG, PNG and WebP images.',
				} ),
			} )
		);
		const { container } = render(
			<MediaPicker
				title="Image"
				onSelect={ vi.fn() }
				onClose={ vi.fn() }
			/>
		);

		expect(
			await screen.findByText( 'No images yet. Upload the first one.' )
		).toBeInTheDocument();
		await userEvent.upload(
			container.ownerDocument.querySelector( 'input[type="file"]' ),
			new window.File( [ 'x' ], 'lamba.gif', { type: 'image/gif' } ),
			{ applyAccept: false }
		);

		expect(
			await screen.findByText( 'Only JPEG, PNG and WebP images.' )
		).toBeInTheDocument();
	} );
} );

describe( 'ImageField', () => {
	it( 'shows, replaces and removes the image', async () => {
		request.mockImplementation(
			fakeApi( {
				'/media': ( { query } ) =>
					query.include
						? { data: [ image( 1 ) ] }
						: {
								data: [ image( 1 ), image( 2 ) ],
								meta: {
									total: 2,
									total_pages: 1,
									page: 1,
									per_page: 24,
								},
							},
			} )
		);
		const onChange = vi.fn();
		render( <ImageField value={ 1 } onChange={ onChange } /> );

		expect( await screen.findByAltText( 'Photo 1' ) ).toHaveAttribute(
			'src',
			'/thumb-1.jpg'
		);

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Replace' } )
		);
		const dialog = screen.getByRole( 'dialog' );
		await userEvent.click(
			await within( dialog ).findByRole( 'button', { name: 'Photo 2' } )
		);
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Use this image' } )
		);
		expect( onChange ).toHaveBeenCalledWith( 2 );

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Remove' } )
		);
		expect( onChange ).toHaveBeenLastCalledWith( null );
	} );
} );
