/**
 * WordPress dependencies
 */
import { Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import PageTabs from '../../components/page-tabs';
import Screen from '../../components/screen';
import { navigate, useRoute } from '../../router';
import InvitationList from './invitation-list';
import InviteForm from './invite-form';
import MemberList from './member-list';

/**
 * Members page. Members (default) and `tab=invitations`. Owners only.
 *
 * @return {Element} Element.
 */
export default function MembersScreen() {
	const route = useRoute();
	const tab = route.tab === 'invitations' ? 'invitations' : 'members';
	const [ isInviting, setIsInviting ] = useState( false );
	// A new invitation is shown on the invitations tab, with the outcome of its email.
	const [ invited, setInvited ] = useState( null );

	return (
		<Screen
			title={ __( 'Members', 'mada-commerce' ) }
			actions={
				<Button
					className="page-title-action"
					onClick={ () => setIsInviting( true ) }
				>
					{ __( 'Invite a collaborator', 'mada-commerce' ) }
				</Button>
			}
		>
			<PageTabs
				label={ __( 'Members', 'mada-commerce' ) }
				current={ tab }
				tabs={ [
					{
						tab: 'members',
						label: __( 'Members', 'mada-commerce' ),
						to: {},
					},
					{
						tab: 'invitations',
						label: __( 'Invitations', 'mada-commerce' ),
						to: { tab: 'invitations' },
					},
				] }
			/>

			{ tab === 'invitations' ? (
				<InvitationList
					key={ invited?.id ?? 'list' }
					route={ route }
					invited={ invited }
				/>
			) : (
				<MemberList route={ route } />
			) }

			{ isInviting && (
				<InviteForm
					onInvited={ ( invitation ) => {
						setIsInviting( false );
						setInvited( invitation );
						navigate( { tab: 'invitations' } );
					} }
					onClose={ () => setIsInviting( false ) }
				/>
			) }
		</Screen>
	);
}
