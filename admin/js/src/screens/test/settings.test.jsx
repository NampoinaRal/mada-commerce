/**
 * External dependencies
 */
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import App from '../../app';
import { ApiError, request } from '../../api/client';
import { setNavigationGuard } from '../../router';
import { fakeApi } from '../../test/catalog-helpers';
import { setBootData } from '../../test/helpers';
import { settingsPayload } from '../settings';

vi.mock( '../../api/client', async () => ( {
	...( await vi.importActual( '../../api/client' ) ),
	request: vi.fn(),
} ) );

const settings = ( whatsapp = {}, messenger = {} ) => ( {
	shop_name: 'Tsena Hery',
	contact_channels: {
		whatsapp: { enabled: false, phone: '', ...whatsapp },
		messenger: { enabled: false, url: '', ...messenger },
	},
} );

beforeEach( () => {
	request.mockReset();
	setBootData( { page: 'madacommerce-settings', screen: 'settings' } );
	window.history.replaceState(
		{},
		'',
		'/wp-admin/admin.php?page=madacommerce-settings'
	);
} );

afterEach( () => setNavigationGuard( null ) );

describe( 'settingsPayload', () => {
	it( 'sends only the changed values, trimmed, at every level', () => {
		expect( settingsPayload( {} ) ).toEqual( {} );
		expect(
			settingsPayload( {
				shop_name: ' Tsena ',
				whatsapp_phone: ' 261 34 ',
				messenger_enabled: true,
			} )
		).toEqual( {
			shop_name: 'Tsena',
			contact_channels: {
				whatsapp: { phone: '261 34' },
				messenger: { enabled: true },
			},
		} );
	} );
} );

describe( 'Settings', () => {
	it( 'enables WhatsApp with its number and shows the stored values', async () => {
		request.mockImplementation(
			fakeApi( {
				'/settings': { data: settings(), etag: '"s1"' },
				'PATCH /settings': ( { data } ) => ( {
					data: settings( {
						enabled: data.contact_channels.whatsapp.enabled,
						phone: '261340000000',
					} ),
					etag: '"s2"',
				} ),
			} )
		);

		render( <App screen="settings" /> );
		expect(
			await screen.findByText( /No contact channel is enabled/ )
		).toBeInTheDocument();
		const save = screen.getByRole( 'button', {
			name: 'Save the settings',
		} );
		expect( save ).toHaveAttribute( 'aria-disabled', 'true' );

		await userEvent.click(
			screen.getByLabelText(
				'Buyers can send their selection on WhatsApp'
			)
		);
		await userEvent.type(
			screen.getByLabelText( 'WhatsApp number' ),
			'+261 34 00 000 00'
		);
		await userEvent.click( save );

		expect( request ).toHaveBeenCalledWith( '/settings', {
			method: 'PATCH',
			data: {
				contact_channels: {
					whatsapp: { enabled: true, phone: '+261 34 00 000 00' },
				},
			},
			etag: '"s1"',
		} );
		expect(
			await screen.findByText( 'Settings saved.' )
		).toBeInTheDocument();
		expect( screen.getByLabelText( 'WhatsApp number' ) ).toHaveValue(
			'261340000000'
		);
		expect(
			screen.queryByText( /No contact channel is enabled/ )
		).not.toBeInTheDocument();
		expect(
			screen.getByRole( 'link', { name: /Try the saved number/ } )
		).toHaveAttribute( 'href', 'https://wa.me/261340000000' );
		expect( save ).toHaveAttribute( 'aria-disabled', 'true' );
	} );

	it( 'shows the refusal of a value next to its field, and keeps the changes', async () => {
		request.mockImplementation(
			fakeApi( {
				'/settings': { data: settings(), etag: '"s1"' },
				'PATCH /settings': new ApiError( {
					code: 'validation_error',
					status: 400,
					message: 'Some values are invalid.',
					data: {
						errors: {
							'contact_channels.messenger.url': [
								'Enter a Messenger link.',
							],
						},
					},
				} ),
			} )
		);

		render( <App screen="settings" /> );
		const url = await screen.findByLabelText( 'Messenger link' );
		await userEvent.type( url, 'https://example.com/page' );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save the settings' } )
		);

		expect(
			await screen.findByText( 'Enter a Messenger link.' )
		).toBeInTheDocument();
		expect( url ).toHaveAttribute(
			'aria-describedby',
			'madacommerce-error-contact_channels.messenger.url'
		);
		expect( url ).toHaveValue( 'https://example.com/page' );
	} );

	it( 'offers to reload after a conflict', async () => {
		let reads = 0;
		request.mockImplementation(
			fakeApi( {
				'/settings': () => {
					reads++;
					return {
						data: {
							...settings(),
							shop_name:
								reads === 1 ? 'Tsena Hery' : 'Tsena vaovao',
						},
						etag: `"s${ reads }"`,
					};
				},
				'PATCH /settings': new ApiError( {
					code: 'precondition_failed',
					status: 412,
					message: 'Changed.',
				} ),
			} )
		);

		render( <App screen="settings" /> );
		const name = await screen.findByLabelText( 'Shop name' );
		await userEvent.type( name, ' 2' );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save the settings' } )
		);
		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Reload' } )
		);

		await waitFor( () =>
			expect( screen.getByLabelText( 'Shop name' ) ).toHaveValue(
				'Tsena vaovao'
			)
		);
	} );
} );
