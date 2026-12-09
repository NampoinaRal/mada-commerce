/**
 * WordPress dependencies
 */
import { Button, Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Explains an API error, and offers the way out that suits it.
 *
 * - `precondition_failed`: the item changed elsewhere; reloading shows the latest version.
 * - `configuration_error`: the shop is blocked until the site administrator fixes it.
 * - Network and server errors: trying again may work.
 * - Others, such as `validation_error`: the message of the server, translated in the language of the member.
 *
 * @param {Object}                                props
 * @param {import('../api/client').ApiError|null} props.error      Error, or null to show nothing.
 * @param {() => void}                            [props.onRetry]  Tries the failed operation again.
 * @param {() => void}                            [props.onReload] Reloads the item, after a conflict.
 * @return {Element|null} Element.
 */
export default function ApiErrorNotice( { error, onRetry, onReload } ) {
	if ( ! error ) {
		return null;
	}

	let explanation = null;
	let action = null;

	if ( error.code === 'precondition_failed' ) {
		explanation = __(
			'Someone changed this item since you opened it. Reload it to see the latest version, then make your changes again.',
			'mada-commerce'
		);
		if ( onReload ) {
			action = {
				label: __( 'Reload', 'mada-commerce' ),
				onClick: onReload,
			};
		}
	} else if ( error.code === 'configuration_error' ) {
		explanation = __(
			'Ask the site administrator to fix the configuration shown on the MadaCommerce overview.',
			'mada-commerce'
		);
	} else if ( ( error.status === 0 || error.status >= 500 ) && onRetry ) {
		action = {
			label: __( 'Try again', 'mada-commerce' ),
			onClick: onRetry,
		};
	}

	return (
		<Notice
			status="error"
			isDismissible={ false }
			className="madacommerce-error"
			// Spoken as text: otherwise Notice renders its children, buttons included, inside its own hooks.
			spokenMessage={ [ error.message, explanation ]
				.filter( Boolean )
				.join( ' ' ) }
		>
			<p>{ error.message }</p>
			{ explanation && <p>{ explanation }</p> }
			{ action && (
				<Button variant="secondary" onClick={ action.onClick }>
					{ action.label }
				</Button>
			) }
		</Notice>
	);
}
