/**
 * WordPress dependencies
 */
import { Card, CardBody, CardHeader, Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { useApi } from '../api/use-api';
import { getBootData } from '../boot';
import ApiErrorNotice from '../components/api-error-notice';
import LoadingState from '../components/loading-state';
import Screen from '../components/screen';

/**
 * Label of a business role.
 *
 * @param {string|null} role Role.
 * @return {string} Label.
 */
export function roleLabel( role ) {
	switch ( role ) {
		case 'owner':
			return __( 'Owner', 'mada-commerce' );
		case 'collaborator':
			return __( 'Collaborator', 'mada-commerce' );
		default:
			return '';
	}
}

/**
 * Configuration checks.
 *
 * @param {Object}   props
 * @param {Object[]} props.checks Checks: `code`, `label`, `passed`.
 * @return {Element} Element.
 */
function StatusList( { checks } ) {
	return (
		<ul className="madacommerce-status">
			{ checks.map( ( check ) => (
				<li
					key={ check.code }
					className={
						check.passed
							? 'madacommerce-status__item is-passed'
							: 'madacommerce-status__item is-failed'
					}
				>
					<span className="madacommerce-status__mark" aria-hidden>
						{ check.passed ? '✓' : '✗' }
					</span>
					<span>{ check.label }</span>
					<span className="screen-reader-text">
						{ check.passed
							? __( 'OK', 'mada-commerce' )
							: __( 'To fix', 'mada-commerce' ) }
					</span>
				</li>
			) ) }
		</ul>
	);
}

/**
 * Home of the MadaCommerce menu: who is connected, the configuration status, and the screens available.
 *
 * @return {Element} Element.
 */
export default function Overview() {
	const { user, pages } = getBootData();
	const status = useApi( '/system/status' );
	const others = pages.filter( ( page ) => page.screen !== 'overview' );

	return (
		<Screen title={ __( 'MadaCommerce', 'mada-commerce' ) }>
			<p className="madacommerce-welcome">
				{ sprintf(
					/* translators: 1: member name, 2: role, such as Owner. */
					__(
						'Hello %1$s. You are connected as %2$s.',
						'mada-commerce'
					),
					user.name,
					roleLabel( user.role )
				) }
			</p>

			{ others.length > 0 && (
				<ul className="madacommerce-links">
					{ others.map( ( page ) => (
						<li key={ page.slug }>
							<a className="button" href={ page.url }>
								{ page.title }
							</a>
						</li>
					) ) }
				</ul>
			) }

			<Card>
				<CardHeader>
					<h2>{ __( 'Configuration status', 'mada-commerce' ) }</h2>
				</CardHeader>
				<CardBody>
					{ status.isLoading && <LoadingState /> }
					<ApiErrorNotice
						error={ status.error }
						onRetry={ status.reload }
					/>
					{ status.data && ! status.data.catalog_available && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'The catalogue is unavailable until the site administrator fixes the configuration below.',
								'mada-commerce'
							) }
						</Notice>
					) }
					{ status.data && (
						<StatusList checks={ status.data.checks } />
					) }
				</CardBody>
			</Card>
		</Screen>
	);
}
