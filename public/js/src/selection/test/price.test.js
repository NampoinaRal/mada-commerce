/**
 * External dependencies
 */
import { describe, expect, it } from 'vitest';

/**
 * Internal dependencies
 */
import { formatPrice } from '../price';

describe( 'formatPrice', () => {
	it( 'formats ariary as the server does, with non-breaking spaces', () => {
		expect( formatPrice( '15000' ) ).toBe( '15 000 Ar' );
		expect( formatPrice( 500 ) ).toBe( '500 Ar' );
		expect( formatPrice( 1234567n ) ).toBe( '1 234 567 Ar' );
		expect( formatPrice( 998999999999999001n ) ).toBe(
			'998 999 999 999 999 001 Ar'
		);
	} );
} );
