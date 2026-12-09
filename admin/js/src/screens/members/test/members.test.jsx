/**
 * External dependencies
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import App from '../../../app';
import { ApiError, request } from '../../../api/client';
import { fakeApi } from '../../../test/catalog-helpers';
import { setBootData } from '../../../test/helpers';

vi.mock( '../../../api/client', async () => ( {
	...( await vi.importActual( '../../../api/client' ) ),
	request: vi.fn(),
} ) );

const one = ( items ) => ( {
	data: items,
	meta: { total: items.length, total_pages: 1, page: 1, per_page: 20 },
} );
const member = ( id, name, role = 'collaborator', status = 'active' ) => ( {
	id,
	email: `${ name.toLowerCase() }@example.mg`,
	display_name: name,
	first_name: name,
	last_name: '',
	role,
	status,
} );
const invitation = ( id, email, status = 'pending', extra = {} ) => ( {
	id,
	email,
	status,
	date_created: '2026-12-01T08:00:00Z',
	date_expires: '2026-12-08T08:00:00Z',
	invited_by: 1,
	accepted_by: null,
	...extra,
} );

const open = ( query = '' ) =>
	window.history.replaceState(
		{},
		'',
		`/wp-admin/admin.php?page=madacommerce-members${ query }`
	);
const rowOf = ( text ) =>
	screen
		.getAllByRole( 'row' )
		.find( ( row ) => row.textContent.includes( text ) );

beforeEach( () => {
	request.mockReset();
	setBootData( { page: 'madacommerce-members', screen: 'members' } );
	open();
} );

describe( 'Members', () => {
	it( 'lists the members, without actions on oneself', async () => {
		request.mockImplementation(
			fakeApi( {
				'/users': one( [
					member( 1, 'Hery', 'owner' ),
					member( 2, 'Soa', 'collaborator', 'inactive' ),
				] ),
			} )
		);

		render( <App screen="members" /> );

		const me = ( await screen.findByText( 'Hery' ) ).closest( 'tr' );
		expect( me ).toHaveTextContent( 'You' );
		expect( within( me ).queryByRole( 'button' ) ).not.toBeInTheDocument();

		const soa = rowOf( 'Soa' );
		expect( soa ).toHaveTextContent( 'soa@example.mg' );
		expect( soa ).toHaveTextContent( 'Collaborator' );
		expect( soa ).toHaveTextContent( 'Deactivated' );
		expect(
			within( soa ).getByRole( 'button', { name: 'Make Owner' } )
		).toBeInTheDocument();
		expect(
			within( soa ).getByRole( 'button', { name: 'Reactivate' } )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'link', { name: 'Members' } )
		).toHaveAttribute( 'aria-current', 'page' );
	} );

	it( 'filters by role in the URL', async () => {
		request.mockImplementation( fakeApi( { '/users': one( [] ) } ) );

		render( <App screen="members" /> );
		await screen.findByText( 'No member yet.' );
		await userEvent.selectOptions(
			screen.getByLabelText( 'Role' ),
			'owner'
		);

		expect( window.location.search ).toBe(
			'?page=madacommerce-members&role=owner'
		);
		await waitFor( () =>
			expect( request ).toHaveBeenLastCalledWith(
				'/users?role=owner&page=1&per_page=20'
			)
		);
	} );

	it( 'changes a role with the ETag of the member', async () => {
		let soa = member( 2, 'Soa' );
		request.mockImplementation(
			fakeApi( {
				'/users': () => one( [ member( 1, 'Hery', 'owner' ), soa ] ),
				'/users/2': () => ( { data: soa, etag: '"u2"' } ),
				'PATCH /users/2/role': ( { data } ) => {
					soa = { ...soa, role: data.role };
					return { data: soa };
				},
			} )
		);

		render( <App screen="members" /> );
		await screen.findByText( 'Soa' );
		await userEvent.click(
			within( rowOf( 'Soa' ) ).getByRole( 'button', {
				name: 'Make Owner',
			} )
		);
		const dialog = screen.getByRole( 'dialog' );
		expect( dialog ).toHaveTextContent( 'Make Soa an Owner?' );
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Make Owner' } )
		);

		expect( request ).toHaveBeenCalledWith( '/users/2/role', {
			method: 'PATCH',
			data: { role: 'owner' },
			etag: '"u2"',
		} );
		expect(
			await screen.findByText( 'Soa is now an Owner.' )
		).toBeInTheDocument();
		await waitFor( () =>
			expect(
				within( rowOf( 'Soa' ) ).getByRole( 'button', {
					name: 'Make Collaborator',
				} )
			).toBeInTheDocument()
		);
	} );

	it( 'explains why the last Owner cannot be deactivated', async () => {
		const other = member( 3, 'Rado', 'owner' );
		request.mockImplementation(
			fakeApi( {
				'/users': one( [ member( 1, 'Hery', 'owner' ), other ] ),
				'/users/3': { data: other, etag: '"u3"' },
				'PATCH /users/3/status': new ApiError( {
					code: 'last_owner_protected',
					status: 409,
					message: 'The shop keeps at least one active Owner.',
				} ),
			} )
		);

		render( <App screen="members" /> );
		await screen.findByText( 'Rado' );
		await userEvent.click(
			within( rowOf( 'Rado' ) ).getByRole( 'button', {
				name: 'Deactivate',
			} )
		);
		const dialog = screen.getByRole( 'dialog' );
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Deactivate' } )
		);

		expect(
			await within( dialog ).findByText(
				'The shop keeps at least one active Owner.'
			)
		).toBeInTheDocument();
		expect( request ).toHaveBeenCalledWith( '/users/3/status', {
			method: 'PATCH',
			data: { status: 'inactive' },
			etag: '"u3"',
		} );
	} );

	it( 'revokes the access of a member', async () => {
		let members = [ member( 1, 'Hery', 'owner' ), member( 2, 'Soa' ) ];
		request.mockImplementation(
			fakeApi( {
				'/users': () => one( members ),
				'/users/2': { data: members[ 1 ], etag: '"u2"' },
				'DELETE /users/2': () => {
					members = [ members[ 0 ] ];
					return { status: 204 };
				},
			} )
		);

		render( <App screen="members" /> );
		await screen.findByText( 'Soa' );
		await userEvent.click(
			within( rowOf( 'Soa' ) ).getByRole( 'button', {
				name: 'Revoke the access',
			} )
		);
		await userEvent.click(
			within( screen.getByRole( 'dialog' ) ).getByRole( 'button', {
				name: 'Revoke the access',
			} )
		);

		expect( request ).toHaveBeenCalledWith( '/users/2', {
			method: 'DELETE',
			etag: '"u2"',
		} );
		expect(
			await screen.findByText( 'Soa no longer has access to the shop.' )
		).toBeInTheDocument();
		await waitFor( () =>
			expect( screen.queryByText( 'Soa' ) ).not.toBeInTheDocument()
		);
	} );
} );

describe( 'Invitations', () => {
	it( 'invites a collaborator and shows the invitation', async () => {
		let invitations = [];
		request.mockImplementation(
			fakeApi( {
				'/users': one( [ member( 1, 'Hery', 'owner' ) ] ),
				'/invitations': () => one( invitations ),
				'POST /invitations': ( { data } ) => {
					invitations = [ invitation( 7, data.email ) ];
					return {
						data: { ...invitations[ 0 ], email_sent: true },
						status: 201,
					};
				},
			} )
		);

		render( <App screen="members" /> );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Invite a collaborator' } )
		);
		const dialog = screen.getByRole( 'dialog' );
		await userEvent.type(
			within( dialog ).getByLabelText( 'Email address' ),
			' rado@example.mg '
		);
		await userEvent.click(
			within( dialog ).getByRole( 'button', {
				name: 'Send the invitation',
			} )
		);

		expect( request ).toHaveBeenCalledWith( '/invitations', {
			method: 'POST',
			data: { email: 'rado@example.mg' },
		} );
		expect(
			await screen.findByText( 'Invitation sent to rado@example.mg.' )
		).toBeInTheDocument();
		expect( window.location.search ).toBe(
			'?page=madacommerce-members&tab=invitations'
		);
		const row = ( await screen.findByText( 'rado@example.mg' ) ).closest(
			'tr'
		);
		expect( row ).toHaveTextContent( 'Waiting for an answer' );
		await waitFor( () => expect( row ).toHaveTextContent( 'Hery' ) );
	} );

	it( 'shows the refusal of an address in the dialog', async () => {
		open( '&tab=invitations' );
		request.mockImplementation(
			fakeApi( {
				'/users': one( [] ),
				'/invitations': one( [] ),
				'POST /invitations': new ApiError( {
					code: 'already_member',
					status: 409,
					message: 'This address already belongs to a member.',
				} ),
			} )
		);

		render( <App screen="members" /> );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Invite a collaborator' } )
		);
		const dialog = screen.getByRole( 'dialog' );
		await userEvent.type(
			within( dialog ).getByLabelText( 'Email address' ),
			'hery@example.mg'
		);
		await userEvent.click(
			within( dialog ).getByRole( 'button', {
				name: 'Send the invitation',
			} )
		);

		expect(
			await within( dialog ).findByText(
				'This address already belongs to a member.'
			)
		).toBeInTheDocument();
	} );

	it( 'warns when the email could not be sent after a resend', async () => {
		open( '&tab=invitations' );
		request.mockImplementation(
			fakeApi( {
				'/users': one( [] ),
				'/invitations': one( [
					invitation( 7, 'rado@example.mg', 'expired' ),
					invitation( 8, 'soa@example.mg', 'accepted' ),
				] ),
				'POST /invitations/7/resend': {
					data: {
						...invitation( 7, 'rado@example.mg' ),
						email_sent: false,
					},
				},
			} )
		);

		render( <App screen="members" /> );
		await screen.findByText( 'rado@example.mg' );
		expect(
			within( rowOf( 'soa@example.mg' ) ).queryByRole( 'button' )
		).not.toBeInTheDocument();
		expect(
			within( rowOf( 'rado@example.mg' ) ).queryByRole( 'button', {
				name: 'Cancel',
			} )
		).not.toBeInTheDocument();

		await userEvent.click(
			within( rowOf( 'rado@example.mg' ) ).getByRole( 'button', {
				name: 'Resend',
			} )
		);

		expect( request ).toHaveBeenCalledWith( '/invitations/7/resend', {
			method: 'POST',
		} );
		expect(
			await screen.findByText( /the email could not be sent/ )
		).toBeInTheDocument();
	} );

	it( 'cancels a pending invitation', async () => {
		open( '&tab=invitations' );
		let invitations = [ invitation( 7, 'rado@example.mg' ) ];
		request.mockImplementation(
			fakeApi( {
				'/users': one( [] ),
				'/invitations': () => one( invitations ),
				'DELETE /invitations/7': () => {
					invitations = [
						invitation( 7, 'rado@example.mg', 'cancelled' ),
					];
					return { status: 204 };
				},
			} )
		);

		render( <App screen="members" /> );
		await screen.findByText( 'rado@example.mg' );
		await userEvent.click(
			within( rowOf( 'rado@example.mg' ) ).getByRole( 'button', {
				name: 'Cancel',
			} )
		);
		await userEvent.click(
			within( screen.getByRole( 'dialog' ) ).getByRole( 'button', {
				name: 'Cancel the invitation',
			} )
		);

		expect( request ).toHaveBeenCalledWith( '/invitations/7', {
			method: 'DELETE',
		} );
		expect(
			await screen.findByText(
				'Invitation to rado@example.mg cancelled. Its link no longer works.'
			)
		).toBeInTheDocument();
		await waitFor( () =>
			expect( rowOf( 'rado@example.mg' ) ).toHaveTextContent(
				'Cancelled'
			)
		);
	} );
} );
