/**
 * WordPress dependencies
 */
import { Button, Flex, Modal } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import ApiErrorNotice from './api-error-notice';

/**
 * Asks to confirm an action that cannot be undone from this screen.
 *
 * @param {Object}     props
 * @param {string}     props.title        Question.
 * @param {string}     [props.message]    Consequences.
 * @param {string}     props.confirmLabel Label of the confirm button.
 * @param {boolean}    [props.isBusy]     Whether the action runs.
 * @param {Object}     [props.error]      Error of the last attempt.
 * @param {() => void} props.onConfirm    Runs the action.
 * @param {() => void} props.onCancel     Closes the dialog.
 * @return {Element} Element.
 */
export default function ConfirmDialog( {
	title,
	message,
	confirmLabel,
	isBusy = false,
	error = null,
	onConfirm,
	onCancel,
} ) {
	return (
		<Modal title={ title } onRequestClose={ onCancel } size="small">
			{ message && <p>{ message }</p> }
			<ApiErrorNotice error={ error } />
			<Flex justify="flex-end">
				<Button
					variant="tertiary"
					onClick={ onCancel }
					disabled={ isBusy }
				>
					{ __( 'Cancel', 'mada-commerce' ) }
				</Button>
				<Button
					variant="primary"
					isDestructive
					onClick={ onConfirm }
					isBusy={ isBusy }
					disabled={ isBusy }
				>
					{ confirmLabel }
				</Button>
			</Flex>
		</Modal>
	);
}
