/**
 * External dependencies
 */
import { vi } from 'vitest';

/**
 * A product as the API returns it.
 *
 * @param {Object} [changes] Fields to change.
 * @return {Object} Product.
 */
export function product( changes = {} ) {
	return {
		id: 10,
		type: 'simple',
		status: 'publish',
		name: 'Lamba mena',
		slug: 'lamba-mena',
		permalink: 'http://shop.test/product/lamba-mena/',
		description: '',
		short_description: '',
		sku: 'LM-1',
		price_type: 'fixed',
		regular_price: '35000',
		image_id: null,
		gallery_ids: [],
		category_ids: [ 3 ],
		attributes: [],
		variation_ids: [],
		date_created: '2026-12-01T08:00:00Z',
		date_modified: '2026-12-02T08:00:00Z',
		compatibility: {
			is_compatible: true,
			reasons: [],
			invalid_variation_ids: [],
		},
		...changes,
	};
}

export const CATEGORIES = [
	{ id: 3, name: 'Vêtements', parent: 0 },
	{ id: 4, name: 'Lamba', parent: 3 },
];

/**
 * Answers of a fake API, by "METHOD path" or by path for GET. A function receives the options of the request.
 *
 * @param {Object<string, Object|((options: Object) => Object)|Error>} routes Answers.
 * @return {import('vitest').Mock} Implementation for the mocked `request`.
 */
export function fakeApi( routes ) {
	return vi.fn( async ( path, options = {} ) => {
		const method = options.method ?? 'GET';
		const route = path.split( '?' )[ 0 ];
		const answer =
			routes[ `${ method } ${ route }` ] ??
			( method === 'GET' ? routes[ route ] : undefined );

		if ( answer === undefined ) {
			throw new Error( `Unexpected request: ${ method } ${ path }` );
		}
		const value =
			typeof answer === 'function' ? await answer( options ) : answer;
		if ( value instanceof Error ) {
			throw value;
		}
		return { data: null, meta: null, etag: null, status: 200, ...value };
	} );
}

/**
 * Opens a URL of the catalogue page.
 *
 * @param {string} [query] Query string after `page=madacommerce-catalog`.
 */
export function openCatalog( query = '' ) {
	window.history.replaceState(
		{},
		'',
		`/wp-admin/admin.php?page=madacommerce-catalog${ query }`
	);
}
