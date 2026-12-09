/**
 * WordPress dependencies
 */
import {
	Button,
	Notice,
	SearchControl,
	SelectControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../../api/client';
import { useApi } from '../../api/use-api';
import { getBootData } from '../../boot';
import ApiErrorNotice from '../../components/api-error-notice';
import ConfirmDialog from '../../components/confirm-dialog';
import LoadingState from '../../components/loading-state';
import Pagination from '../../components/pagination';
import { useDebounced } from '../../components/use-debounced';
import { navigate } from '../../router';
import { roleLabel } from '../overview';
import { memberStatusLabel } from './labels';

const PER_PAGE = 20;
const FILTERS = [ 'search', 'role', 'status' ];

/**
 * Changes a member: reads the member for its ETag, then sends the change.
 *
 * @param {number} id     Member ID.
 * @param {string} path   Route after `/users/{id}`, or '' to revoke.
 * @param {Object} [data] Body.
 * @return {Promise<Object>} Response.
 */
async function changeMember( id, path, data ) {
	const { etag } = await request( `/users/${ id }` );

	return path === ''
		? request( `/users/${ id }`, { method: 'DELETE', etag } )
		: request( `/users/${ id }${ path }`, { method: 'PATCH', data, etag } );
}

/**
 * Confirmation, action and success message of each change of a member.
 *
 * @param {string} kind   `role`, `status` or `revoke`.
 * @param {Object} member Member.
 * @return {Object} `title`, `message`, `confirmLabel`, `run`, `success`.
 */
export function memberAction( kind, member ) {
	const name = member.display_name || member.email;

	if ( kind === 'role' && member.role === 'collaborator' ) {
		return {
			title: sprintf(
				/* translators: %s: member name. */
				__( 'Make %s an Owner?', 'mada-commerce' ),
				name
			),
			message: __(
				'Owners manage the settings and the members, including the other Owners.',
				'mada-commerce'
			),
			confirmLabel: __( 'Make Owner', 'mada-commerce' ),
			run: () => changeMember( member.id, '/role', { role: 'owner' } ),
			success: sprintf(
				/* translators: %s: member name. */
				__( '%s is now an Owner.', 'mada-commerce' ),
				name
			),
		};
	}
	if ( kind === 'role' ) {
		return {
			title: sprintf(
				/* translators: %s: member name. */
				__( 'Make %s a Collaborator?', 'mada-commerce' ),
				name
			),
			message: __(
				'Collaborators keep the catalogue, but no longer manage the settings or the members.',
				'mada-commerce'
			),
			confirmLabel: __( 'Make Collaborator', 'mada-commerce' ),
			run: () =>
				changeMember( member.id, '/role', { role: 'collaborator' } ),
			success: sprintf(
				/* translators: %s: member name. */
				__( '%s is now a Collaborator.', 'mada-commerce' ),
				name
			),
		};
	}
	if ( kind === 'status' && member.status === 'active' ) {
		return {
			title: sprintf(
				/* translators: %s: member name. */
				__( 'Deactivate %s?', 'mada-commerce' ),
				name
			),
			message: __(
				'They can no longer use MadaCommerce, on this site or in the app, until you reactivate them. They are logged out of the app now.',
				'mada-commerce'
			),
			confirmLabel: __( 'Deactivate', 'mada-commerce' ),
			run: () =>
				changeMember( member.id, '/status', { status: 'inactive' } ),
			success: sprintf(
				/* translators: %s: member name. */
				__( '%s is deactivated.', 'mada-commerce' ),
				name
			),
		};
	}
	if ( kind === 'status' ) {
		return {
			title: sprintf(
				/* translators: %s: member name. */
				__( 'Reactivate %s?', 'mada-commerce' ),
				name
			),
			message: __(
				'They get back the access of their role.',
				'mada-commerce'
			),
			confirmLabel: __( 'Reactivate', 'mada-commerce' ),
			run: () =>
				changeMember( member.id, '/status', { status: 'active' } ),
			success: sprintf(
				/* translators: %s: member name. */
				__( '%s is reactivated.', 'mada-commerce' ),
				name
			),
		};
	}

	return {
		title: sprintf(
			/* translators: %s: member name. */
			__( 'Revoke the access of %s?', 'mada-commerce' ),
			name
		),
		message: __(
			'They leave the shop and are logged out of the app. Their WordPress account and the products they created are kept. To give them access again, invite them.',
			'mada-commerce'
		),
		confirmLabel: __( 'Revoke the access', 'mada-commerce' ),
		run: () => changeMember( member.id, '' ),
		success: sprintf(
			/* translators: %s: member name. */
			__( '%s no longer has access to the shop.', 'mada-commerce' ),
			name
		),
	};
}

/**
 * Members of the shop, with search, filters, pages, and the changes of role, status and access.
 *
 * @param {Object} props
 * @param {Object} props.route Arguments of the URL.
 * @return {Element} Element.
 */
export default function MemberList( { route } ) {
	const { user } = getBootData();
	const filters = Object.fromEntries(
		FILTERS.filter( ( name ) => route[ name ] ).map( ( name ) => [
			name,
			route[ name ],
		] )
	);
	const page = Math.max( 1, parseInt( route.paged ?? '1', 10 ) || 1 );

	const [ search, setSearch ] = useState( filters.search ?? '' );
	const debouncedSearch = useDebounced( search, 400 );
	const [ notice, setNotice ] = useState( null );
	const [ action, setAction ] = useState( null );
	const [ isBusy, setIsBusy ] = useState( false );
	const [ actionError, setActionError ] = useState( null );

	const members = useApi( '/users', {
		...filters,
		page,
		per_page: PER_PAGE,
	} );

	const setFilters = ( changes ) =>
		navigate(
			{ ...filters, ...changes, paged: undefined },
			{ replace: true }
		);

	useEffect( () => {
		if ( debouncedSearch !== ( filters.search ?? '' ) ) {
			setFilters( { search: debouncedSearch } );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Runs when the typed search settles.
	}, [ debouncedSearch ] );

	const open = ( kind, member ) => {
		setActionError( null );
		setAction( memberAction( kind, member ) );
	};

	const confirm = async () => {
		setIsBusy( true );
		setActionError( null );
		try {
			await action.run();
			setNotice( action.success );
			setAction( null );
			members.reload();
		} catch ( failure ) {
			setActionError( failure );
		} finally {
			setIsBusy( false );
		}
	};

	const items = members.data ?? [];
	const isFiltered = Object.keys( filters ).length > 0;

	return (
		<>
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( null ) }>
					{ notice }
				</Notice>
			) }

			<div className="madacommerce-filters">
				<SearchControl
					__nextHasNoMarginBottom
					label={ __( 'Search members', 'mada-commerce' ) }
					placeholder={ __( 'Name or email', 'mada-commerce' ) }
					value={ search }
					onChange={ setSearch }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Role', 'mada-commerce' ) }
					value={ filters.role ?? '' }
					options={ [
						{ label: __( 'All', 'mada-commerce' ), value: '' },
						{ label: roleLabel( 'owner' ), value: 'owner' },
						{
							label: roleLabel( 'collaborator' ),
							value: 'collaborator',
						},
					] }
					onChange={ ( role ) => setFilters( { role } ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Status', 'mada-commerce' ) }
					value={ filters.status ?? '' }
					options={ [
						{ label: __( 'All', 'mada-commerce' ), value: '' },
						{
							label: memberStatusLabel( 'active' ),
							value: 'active',
						},
						{
							label: memberStatusLabel( 'inactive' ),
							value: 'inactive',
						},
					] }
					onChange={ ( status ) => setFilters( { status } ) }
				/>
			</div>

			<ApiErrorNotice
				error={ members.error }
				onRetry={ members.reload }
			/>
			{ members.isLoading && ! members.data && <LoadingState /> }

			{ members.data && items.length === 0 && (
				<p className="madacommerce-empty">
					{ isFiltered
						? __(
								'No member matches these filters.',
								'mada-commerce'
							)
						: __( 'No member yet.', 'mada-commerce' ) }
				</p>
			) }

			{ items.length > 0 && (
				<table className="wp-list-table widefat striped madacommerce-members">
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Name', 'mada-commerce' ) }
							</th>
							<th scope="col">
								{ __( 'Email', 'mada-commerce' ) }
							</th>
							<th scope="col">
								{ __( 'Role', 'mada-commerce' ) }
							</th>
							<th scope="col">
								{ __( 'Status', 'mada-commerce' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ items.map( ( member ) => {
							const isMe = member.id === user.id;
							return (
								<tr key={ member.id }>
									<td>
										<strong>
											{ member.display_name ||
												member.email }
										</strong>
										{ isMe && (
											<span className="madacommerce-badge">
												{ __( 'You', 'mada-commerce' ) }
											</span>
										) }
										{ ! isMe && (
											<div className="row-actions visible">
												<Button
													variant="link"
													onClick={ () =>
														open( 'role', member )
													}
												>
													{ member.role === 'owner'
														? __(
																'Make Collaborator',
																'mada-commerce'
															)
														: __(
																'Make Owner',
																'mada-commerce'
															) }
												</Button>
												{ ' | ' }
												<Button
													variant="link"
													onClick={ () =>
														open( 'status', member )
													}
												>
													{ member.status === 'active'
														? __(
																'Deactivate',
																'mada-commerce'
															)
														: __(
																'Reactivate',
																'mada-commerce'
															) }
												</Button>
												{ ' | ' }
												<Button
													variant="link"
													isDestructive
													onClick={ () =>
														open( 'revoke', member )
													}
												>
													{ __(
														'Revoke the access',
														'mada-commerce'
													) }
												</Button>
											</div>
										) }
									</td>
									<td>{ member.email }</td>
									<td>{ roleLabel( member.role ) }</td>
									<td>
										{ member.status === 'active' ? (
											memberStatusLabel( member.status )
										) : (
											<span className="madacommerce-badge is-warning">
												{ memberStatusLabel(
													member.status
												) }
											</span>
										) }
									</td>
								</tr>
							);
						} ) }
					</tbody>
				</table>
			) }

			{ members.meta && (
				<Pagination
					meta={ members.meta }
					onChangePage={ ( paged ) =>
						navigate( { ...filters, paged } )
					}
				/>
			) }

			{ action && (
				<ConfirmDialog
					title={ action.title }
					message={ action.message }
					confirmLabel={ action.confirmLabel }
					isBusy={ isBusy }
					error={ actionError }
					onConfirm={ confirm }
					onCancel={ () => setAction( null ) }
				/>
			) }
		</>
	);
}
