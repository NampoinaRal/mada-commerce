/**
 * External dependencies
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import { formatPrice, normalizePrice } from '../format';

describe( 'formatPrice', () => {
	it( 'groups thousands with non-breaking spaces, as on the public site', () => {
		expect( formatPrice( '35000' ) ).toBe( '35 000 Ar' );
		expect( formatPrice( 1250000 ) ).toBe( '1 250 000 Ar' );
		expect( formatPrice( '500' ) ).toBe( '500 Ar' );
	} );
} );

describe( 'normalizePrice', () => {
	it( 'accepts spaces between groups', () => {
		expect( normalizePrice( ' 35 000 ' ) ).toBe( '35000' );
		expect( normalizePrice( '35 000' ) ).toBe( '35000' );
	} );

	it( 'leaves other values for the server to explain', () => {
		expect( normalizePrice( '35,5' ) ).toBe( '35,5' );
		expect( normalizePrice( '' ) ).toBe( '' );
	} );
} );
