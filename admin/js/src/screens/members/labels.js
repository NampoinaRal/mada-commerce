/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Label of a member status.
 *
 * @param {string} status `active` or `inactive`.
 * @return {string} Label.
 */
export function memberStatusLabel( status ) {
	return status === 'active'
		? __( 'Active', 'mada-commerce' )
		: __( 'Deactivated', 'mada-commerce' );
}

/**
 * Label of an invitation status.
 *
 * @param {string} status `pending`, `accepted`, `expired` or `cancelled`.
 * @return {string} Label.
 */
export function invitationStatusLabel( status ) {
	switch ( status ) {
		case 'pending':
			return __( 'Waiting for an answer', 'mada-commerce' );
		case 'accepted':
			return __( 'Accepted', 'mada-commerce' );
		case 'expired':
			return __( 'Expired', 'mada-commerce' );
		case 'cancelled':
			return __( 'Cancelled', 'mada-commerce' );
		default:
			return status;
	}
}
