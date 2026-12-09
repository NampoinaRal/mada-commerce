/**
 * External dependencies
 */
import { describe, it, expect, beforeEach, vi } from 'vitest';

/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
import { ApiError, request } from '../client';
import { fakeResponse } from '../../test/helpers';

vi.mock( '@wordpress/api-fetch', () => {
	const mock = vi.fn();
	mock.nonceMiddleware = { nonce: 'old' };
	mock.nonceEndpoint = '/wp-admin/admin-ajax.php?action=rest-nonce';
	return { __esModule: true, default: mock };
} );

beforeEach( () => {
	apiFetch.mockReset();
	apiFetch.nonceMiddleware.nonce = 'old';
	window.fetch = vi.fn();
} );

describe( 'request', () => {
	it( 'reads the envelope and the ETag', async () => {
		apiFetch.mockResolvedValue(
			fakeResponse(
				200,
				{ data: [ { id: 1 } ], meta: { total: 1 } },
				{ ETag: '"abc"' }
			)
		);

		const response = await request( '/products', {
			query: { page: 2, search: 'lamba' },
		} );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/madacommerce/v1/products?page=2&search=lamba',
			method: 'GET',
			parse: false,
		} );
		expect( response ).toEqual( {
			data: [ { id: 1 } ],
			meta: { total: 1 },
			etag: '"abc"',
			status: 200,
		} );
	} );

	it( 'sends the body and If-Match', async () => {
		apiFetch.mockResolvedValue( fakeResponse( 200, { data: {} } ) );

		await request( '/products/3', {
			method: 'PATCH',
			data: { name: 'Lamba' },
			etag: '"v1"',
		} );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/madacommerce/v1/products/3',
			method: 'PATCH',
			parse: false,
			data: { name: 'Lamba' },
			headers: { 'If-Match': '"v1"' },
		} );
	} );

	it( 'accepts empty responses', async () => {
		apiFetch.mockResolvedValue( fakeResponse( 204 ) );

		const response = await request( '/products/3', { method: 'DELETE' } );

		expect( response.data ).toBeNull();
		expect( response.status ).toBe( 204 );
	} );

	it( 'turns API errors into ApiError', async () => {
		apiFetch.mockRejectedValue(
			fakeResponse( 422, {
				code: 'validation_error',
				message: 'Données invalides.',
				data: { status: 422, errors: { name: [ 'Obligatoire.' ] } },
			} )
		);

		const error = await request( '/products', {
			method: 'POST',
			data: {},
		} ).catch( ( e ) => e );

		expect( error ).toBeInstanceOf( ApiError );
		expect( error.code ).toBe( 'validation_error' );
		expect( error.status ).toBe( 422 );
		expect( error.message ).toBe( 'Données invalides.' );
		expect( error.fieldErrors ).toEqual( { name: [ 'Obligatoire.' ] } );
	} );

	it( 'reports unreadable server errors', async () => {
		apiFetch.mockRejectedValue( fakeResponse( 500 ) );

		const error = await request( '/products' ).catch( ( e ) => e );

		expect( error.code ).toBe( 'unknown_error' );
		expect( error.status ).toBe( 500 );
		expect( error.fieldErrors ).toEqual( {} );
	} );

	it( 'reports network failures', async () => {
		apiFetch.mockRejectedValue( new TypeError( 'Failed to fetch' ) );

		const error = await request( '/products' ).catch( ( e ) => e );

		expect( error.code ).toBe( 'network_error' );
		expect( error.status ).toBe( 0 );
	} );

	it( 'renews an expired nonce once and repeats the request', async () => {
		const expired = fakeResponse( 403, {
			code: 'rest_cookie_invalid_nonce',
			message: 'Cookie check failed',
			data: { status: 403 },
		} );
		apiFetch
			.mockRejectedValueOnce( expired )
			.mockResolvedValueOnce( fakeResponse( 200, { data: { ok: 1 } } ) );
		window.fetch.mockResolvedValue( {
			ok: true,
			text: () => Promise.resolve( 'fresh' ),
		} );

		const response = await request( '/settings' );

		expect( window.fetch ).toHaveBeenCalledWith( apiFetch.nonceEndpoint );
		expect( apiFetch.nonceMiddleware.nonce ).toBe( 'fresh' );
		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
		expect( response.data ).toEqual( { ok: 1 } );
	} );

	it( 'gives up when the nonce is still refused', async () => {
		const expired = () =>
			fakeResponse( 403, {
				code: 'rest_cookie_invalid_nonce',
				message: 'Cookie check failed',
				data: { status: 403 },
			} );
		apiFetch
			.mockRejectedValueOnce( expired() )
			.mockRejectedValueOnce( expired() );
		window.fetch.mockResolvedValue( {
			ok: true,
			text: () => Promise.resolve( 'fresh' ),
		} );

		const error = await request( '/settings' ).catch( ( e ) => e );

		expect( error.code ).toBe( 'rest_cookie_invalid_nonce' );
		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
	} );
} );
