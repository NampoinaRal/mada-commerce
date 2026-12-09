/**
 * WordPress dependencies
 */
import { Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Shown while data loads.
 *
 * @param {Object} props
 * @param {string} [props.label] What is loading.
 * @return {Element} Element.
 */
export default function LoadingState( { label } ) {
	return (
		<div className="madacommerce-loading" role="status">
			<Spinner />
			<span>{ label ?? __( 'Loading…', 'mada-commerce' ) }</span>
		</div>
	);
}
