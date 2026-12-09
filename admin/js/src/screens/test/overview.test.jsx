/**
 * External dependencies
 */
import { describe, it, expect, beforeEach, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

/**
 * Internal dependencies
 */
import Overview from '../overview';
import App from '../../app';
import { ApiError, request } from '../../api/client';
import { setBootData } from '../../test/helpers';

vi.mock( '../../api/client', async () => {
	const actual = await vi.importActual( '../../api/client' );
	return { ...actual, request: vi.fn() };
} );

const checks = [
	{
		code: 'woocommerce_active',
		label: 'WooCommerce is active',
		passed: true,
	},
	{ code: 'currency_mga', label: 'Currency is MGA', passed: false },
];

beforeEach( () => {
	request.mockReset();
	setBootData( {} );
} );

describe( 'Overview', () => {
	it( 'greets the member and shows the configuration status', async () => {
		request.mockResolvedValue( {
			data: { catalog_available: false, checks },
		} );

		render( <Overview /> );

		expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Loading' );
		expect(
			screen.getByText( 'Hello Hery. You are connected as Owner.' )
		).toBeInTheDocument();
		expect(
			await screen.findByText( 'Currency is MGA' )
		).toBeInTheDocument();
		expect(
			screen.getByText( /The catalogue is unavailable/ )
		).toBeInTheDocument();
		expect( request ).toHaveBeenCalledWith( '/system/status' );
	} );

	it( 'links to the screens the member can open', () => {
		request.mockReturnValue( new Promise( () => {} ) );
		setBootData( {
			pages: [
				{
					slug: 'madacommerce',
					screen: 'overview',
					title: 'Overview',
					url: '/o',
				},
				{
					slug: 'madacommerce-catalog',
					screen: 'catalog',
					title: 'Catalogue',
					url: '/c',
				},
			],
		} );

		render( <Overview /> );

		expect(
			screen.getByRole( 'link', { name: 'Catalogue' } )
		).toHaveAttribute( 'href', '/c' );
		expect(
			screen.queryByRole( 'link', { name: 'Overview' } )
		).not.toBeInTheDocument();
	} );

	it( 'lets the member try again when the status cannot load', async () => {
		request
			.mockRejectedValueOnce(
				new ApiError( {
					code: 'network_error',
					status: 0,
					message: 'Server unreachable.',
				} )
			)
			.mockResolvedValueOnce( {
				data: { catalog_available: true, checks },
			} );

		render( <Overview /> );

		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Try again' } )
		);

		expect(
			await screen.findByText( 'WooCommerce is active' )
		).toBeInTheDocument();
		expect(
			screen.queryByText( 'Server unreachable.' )
		).not.toBeInTheDocument();
		expect(
			screen.queryByText( /The catalogue is unavailable/ )
		).not.toBeInTheDocument();
	} );
} );

describe( 'App', () => {
	it( 'refuses an unknown screen', () => {
		render( <App screen="nope" /> );
		expect(
			screen.getByText( /This screen is not available/ )
		).toBeInTheDocument();
	} );
} );
