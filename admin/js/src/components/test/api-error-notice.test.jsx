/**
 * External dependencies
 */
import { describe, it, expect, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

/**
 * Internal dependencies
 */
import ApiErrorNotice from '../api-error-notice';
import { ApiError } from '../../api/client';

const error = ( code, status, message = 'Message du serveur.' ) =>
	new ApiError( { code, status, message } );

describe( 'ApiErrorNotice', () => {
	it( 'shows nothing without error', () => {
		const { container } = render( <ApiErrorNotice error={ null } /> );
		expect( container ).toBeEmptyDOMElement();
	} );

	it( 'shows the server message', () => {
		render( <ApiErrorNotice error={ error( 'forbidden', 403 ) } /> );

		expect( screen.getByText( 'Message du serveur.' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'offers to reload after a conflict', async () => {
		const onReload = vi.fn();
		render(
			<ApiErrorNotice
				error={ error( 'precondition_failed', 412 ) }
				onReload={ onReload }
			/>
		);

		expect(
			screen.getByText( /Someone changed this item/ )
		).toBeInTheDocument();
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Reload' } )
		);
		expect( onReload ).toHaveBeenCalled();
	} );

	it( 'offers to try again after a network or server failure', async () => {
		const onRetry = vi.fn();
		const { rerender } = render(
			<ApiErrorNotice
				error={ error( 'network_error', 0 ) }
				onRetry={ onRetry }
			/>
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Try again' } )
		);
		expect( onRetry ).toHaveBeenCalledTimes( 1 );

		rerender(
			<ApiErrorNotice
				error={ error( 'validation_error', 422 ) }
				onRetry={ onRetry }
			/>
		);
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'explains a blocked configuration', () => {
		render(
			<ApiErrorNotice error={ error( 'configuration_error', 503 ) } />
		);

		expect(
			screen.getByText( /Ask the site administrator/ )
		).toBeInTheDocument();
	} );
} );
