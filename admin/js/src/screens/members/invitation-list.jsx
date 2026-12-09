/**
 * WordPress dependencies
 */
import { Button, Notice, SelectControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../../api/client';
import { useAllPages } from '../../api/use-all-pages';
import { useApi } from '../../api/use-api';
import ApiErrorNotice from '../../components/api-error-notice';
import ConfirmDialog from '../../components/confirm-dialog';
import LoadingState from '../../components/loading-state';
import Pagination from '../../components/pagination';
import { formatDate } from '../../format';
import { navigate } from '../../router';
import { invitationStatusLabel } from './labels';

const PER_PAGE = 20;
const STATUSES = [ 'pending', 'accepted', 'expired', 'cancelled' ];

/**
 * Notice about an invitation just sent: whether WordPress took the email for delivery.
 *
 * @param {Object}  invitation Invitation, with `email_sent`.
 * @param {boolean} [isResent] Whether it was sent again.
 * @return {{status: string, text: string}} Notice.
 */
export function sentNotice( invitation, isResent = false ) {
	if ( ! invitation.email_sent ) {
		return {
			status: 'warning',
			text: sprintf(
				/* translators: %s: email address. */
				__(
					'The invitation to %s is saved, but the email could not be sent. Check that the site can send emails, then resend it.',
					'mada-commerce'
				),
				invitation.email
			),
		};
	}

	return {
		status: 'success',
		text: isResent
			? sprintf(
					/* translators: %s: email address. */
					__(
						'Invitation sent again to %s. The previous link no longer works.',
						'mada-commerce'
					),
					invitation.email
				)
			: sprintf(
					/* translators: %s: email address. */
					__( 'Invitation sent to %s.', 'mada-commerce' ),
					invitation.email
				),
	};
}

/**
 * Invitations, with their status, and the resend and cancel actions.
 *
 * @param {Object}      props
 * @param {Object}      props.route   Arguments of the URL.
 * @param {Object|null} props.invited Invitation just created, with `email_sent`.
 * @return {Element} Element.
 */
export default function InvitationList( { route, invited } ) {
	const status = STATUSES.includes( route.status ) ? route.status : '';
	const page = Math.max( 1, parseInt( route.paged ?? '1', 10 ) || 1 );

	const [ notice, setNotice ] = useState(
		invited ? sentNotice( invited ) : null
	);
	const [ busyId, setBusyId ] = useState( null );
	const [ resendError, setResendError ] = useState( null );
	const [ cancelling, setCancelling ] = useState( null );
	const [ isCancelling, setIsCancelling ] = useState( false );
	const [ cancelError, setCancelError ] = useState( null );

	const invitations = useApi( '/invitations', {
		...( status ? { status } : {} ),
		page,
		per_page: PER_PAGE,
	} );
	const { items: members } = useAllPages( '/users' );
	const names = Object.fromEntries(
		members.map( ( member ) => [
			member.id,
			member.display_name || member.email,
		] )
	);

	const resend = async ( invitation ) => {
		setBusyId( invitation.id );
		setResendError( null );
		setNotice( null );
		try {
			const response = await request(
				`/invitations/${ invitation.id }/resend`,
				{ method: 'POST' }
			);
			setNotice( sentNotice( response.data, true ) );
			invitations.reload();
		} catch ( failure ) {
			setResendError( failure );
		} finally {
			setBusyId( null );
		}
	};

	const cancel = async () => {
		setIsCancelling( true );
		setCancelError( null );
		try {
			await request( `/invitations/${ cancelling.id }`, {
				method: 'DELETE',
			} );
			setNotice( {
				status: 'success',
				text: sprintf(
					/* translators: %s: email address. */
					__(
						'Invitation to %s cancelled. Its link no longer works.',
						'mada-commerce'
					),
					cancelling.email
				),
			} );
			setCancelling( null );
			invitations.reload();
		} catch ( failure ) {
			setCancelError( failure );
		} finally {
			setIsCancelling( false );
		}
	};

	const items = invitations.data ?? [];

	return (
		<>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			<ApiErrorNotice error={ resendError } />

			<div className="madacommerce-filters">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Status', 'mada-commerce' ) }
					value={ status }
					options={ [
						{ label: __( 'All', 'mada-commerce' ), value: '' },
						...STATUSES.map( ( value ) => ( {
							label: invitationStatusLabel( value ),
							value,
						} ) ),
					] }
					onChange={ ( value ) =>
						navigate(
							{ tab: 'invitations', status: value || undefined },
							{ replace: true }
						)
					}
				/>
			</div>

			<ApiErrorNotice
				error={ invitations.error }
				onRetry={ invitations.reload }
			/>
			{ invitations.isLoading && ! invitations.data && <LoadingState /> }

			{ invitations.data && items.length === 0 && (
				<p className="madacommerce-empty">
					{ status
						? __(
								'No invitation has this status.',
								'mada-commerce'
							)
						: __(
								'No invitation yet. Invite a collaborator to manage the catalogue with you.',
								'mada-commerce'
							) }
				</p>
			) }

			{ items.length > 0 && (
				<table className="wp-list-table widefat striped madacommerce-invitations">
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Email', 'mada-commerce' ) }
							</th>
							<th scope="col">
								{ __( 'Status', 'mada-commerce' ) }
							</th>
							<th scope="col">
								{ __( 'Sent', 'mada-commerce' ) }
							</th>
							<th scope="col">
								{ __( 'Invited by', 'mada-commerce' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ items.map( ( invitation ) => {
							const canResend = [ 'pending', 'expired' ].includes(
								invitation.status
							);
							return (
								<tr key={ invitation.id }>
									<td>
										<strong>{ invitation.email }</strong>
										{ canResend && (
											<div className="row-actions visible">
												<Button
													variant="link"
													isBusy={
														busyId === invitation.id
													}
													disabled={ busyId !== null }
													accessibleWhenDisabled
													onClick={ () =>
														resend( invitation )
													}
												>
													{ __(
														'Resend',
														'mada-commerce'
													) }
												</Button>
												{ invitation.status ===
													'pending' && (
													<>
														{ ' | ' }
														<Button
															variant="link"
															isDestructive
															onClick={ () => {
																setCancelError(
																	null
																);
																setCancelling(
																	invitation
																);
															} }
														>
															{ __(
																'Cancel',
																'mada-commerce'
															) }
														</Button>
													</>
												) }
											</div>
										) }
									</td>
									<td>
										{ invitationStatusLabel(
											invitation.status
										) }
										{ invitation.status === 'pending' && (
											<div className="madacommerce-product-meta">
												{ sprintf(
													/* translators: %s: date. */
													__(
														'Valid until %s',
														'mada-commerce'
													),
													formatDate(
														invitation.date_expires
													)
												) }
											</div>
										) }
									</td>
									<td>
										{ formatDate(
											invitation.date_created
										) }
									</td>
									<td>
										{ names[ invitation.invited_by ] ??
											'—' }
									</td>
								</tr>
							);
						} ) }
					</tbody>
				</table>
			) }

			{ invitations.meta && (
				<Pagination
					meta={ invitations.meta }
					onChangePage={ ( paged ) =>
						navigate( {
							tab: 'invitations',
							status: status || undefined,
							paged,
						} )
					}
				/>
			) }

			{ cancelling && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: email address. */
						__( 'Cancel the invitation to %s?', 'mada-commerce' ),
						cancelling.email
					) }
					message={ __(
						'The link in the email will no longer work. You can invite this address again later.',
						'mada-commerce'
					) }
					confirmLabel={ __(
						'Cancel the invitation',
						'mada-commerce'
					) }
					isBusy={ isCancelling }
					error={ cancelError }
					onConfirm={ cancel }
					onCancel={ () => setCancelling( null ) }
				/>
			) }
		</>
	);
}
