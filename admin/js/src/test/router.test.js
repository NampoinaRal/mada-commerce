/**
 * External dependencies
 */
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * Internal dependencies
 */
import { navigate, routeUrl, setNavigationGuard } from '../router';
import { openCatalog } from './catalog-helpers';

afterEach( () => setNavigationGuard( null ) );

describe( 'router', () => {
	it( 'keeps the WordPress page and leaves out empty arguments', () => {
		openCatalog( '&view=edit&id=3' );

		expect( routeUrl( { view: 'new', search: '', id: undefined } ) ).toBe(
			'/wp-admin/admin.php?page=madacommerce-catalog&view=new'
		);
	} );

	it( 'asks before leaving unsaved changes', () => {
		openCatalog( '&view=new' );
		setNavigationGuard( 'Leave?' );
		const confirm = vi.spyOn( window, 'confirm' ).mockReturnValue( false );

		expect( navigate( {} ) ).toBe( false );
		expect( window.location.search ).toBe(
			'?page=madacommerce-catalog&view=new'
		);

		confirm.mockReturnValue( true );
		expect( navigate( {} ) ).toBe( true );
		expect( window.location.search ).toBe( '?page=madacommerce-catalog' );

		expect( navigate( { view: 'new' } ) ).toBe( true );
		expect( confirm ).toHaveBeenCalledTimes( 2 );
	} );
} );
