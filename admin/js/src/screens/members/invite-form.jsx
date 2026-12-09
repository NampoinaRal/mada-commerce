/**
 * WordPress dependencies
 */
import { Button, Modal, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../../api/client';
import ApiErrorNotice from '../../components/api-error-notice';
import FieldError from '../../components/field-error';
import { useForm } from '../../components/use-form';

/**
 * Invites a collaborator by email, in a dialog.
 *
 * @param {Object}                       props
 * @param {(invitation: Object) => void} props.onInvited Receives the new invitation, with `email_sent`.
 * @param {() => void}                   props.onClose   Closes the dialog.
 * @return {Element} Element.
 */
export default function InviteForm( { onInvited, onClose } ) {
	const form = useForm( { email: '' } );
	const email = form.values.email.trim();

	const save = async ( event ) => {
		event.preventDefault();
		let response;
		const succeeded = await form.submit( async () => {
			response = await request( '/invitations', {
				method: 'POST',
				data: { email },
			} );
		} );
		if ( succeeded ) {
			onInvited( response.data );
		}
	};

	return (
		<Modal
			title={ __( 'Invite a collaborator', 'mada-commerce' ) }
			onRequestClose={ onClose }
		>
			<form
				className="madacommerce-modal-form"
				onSubmit={ save }
				noValidate
			>
				<p>
					{ __(
						'The person receives an email with a link valid for seven days. They join as a Collaborator: they manage the catalogue, not the settings or the members.',
						'mada-commerce'
					) }
				</p>
				<ApiErrorNotice error={ form.error } />
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="email"
					label={ __( 'Email address', 'mada-commerce' ) }
					value={ form.values.email }
					onChange={ form.field( 'email' ) }
					aria-describedby={
						form.fieldErrors.email
							? 'madacommerce-error-email'
							: undefined
					}
				/>
				<FieldError
					id="madacommerce-error-email"
					messages={ form.fieldErrors.email }
				/>
				<div className="madacommerce-form-buttons">
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ onClose }
					>
						{ __( 'Cancel', 'mada-commerce' ) }
					</Button>
					<Button
						__next40pxDefaultSize
						variant="primary"
						type="submit"
						isBusy={ form.isSaving }
						disabled={ email === '' || form.isSaving }
						accessibleWhenDisabled
					>
						{ __( 'Send the invitation', 'mada-commerce' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}
