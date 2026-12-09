/**
 * The catalogue the end-to-end tests use: created before the run, through the WooCommerce REST API.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const PRICE_TYPE = '_madacommerce_price_type';
// Test products are recognised by their name. They have no SKU: the integration tests reset the database but leave the
// WooCommerce SKU lookup table, which would reject a SKU used before.
const NAME_PREFIX = 'E2E ';

const CATALOG_PATH = () =>
	path.join( process.env.WP_ARTIFACTS_PATH, 'e2e-catalog.json' );

const priceMeta = ( type ) => [ { key: PRICE_TYPE, value: type } ];

/**
 * Deletes the products of a previous run, then creates the catalogue.
 *
 * @param {import('@wordpress/e2e-test-utils-playwright').RequestUtils} requestUtils Request utils, as an administrator.
 * @return {Promise<Object>} Products, by role.
 */
async function createCatalog( requestUtils ) {
	const previous = await requestUtils.rest( {
		path: '/wc/v3/products',
		params: { search: 'E2E', per_page: 100, status: 'any' },
	} );
	for ( const product of previous ) {
		if ( product.name.startsWith( NAME_PREFIX ) ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wc/v3/products/${ product.id }`,
				params: { force: true },
			} );
		}
	}

	const create = ( data ) =>
		requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { status: 'publish', ...data },
		} );

	const simple = await create( {
		name: `${ NAME_PREFIX }Lamba mena`,
		type: 'simple',
		regular_price: '15000',
		meta_data: priceMeta( 'fixed' ),
	} );
	const onRequest = await create( {
		name: `${ NAME_PREFIX }Sobika`,
		type: 'simple',
		regular_price: '',
		meta_data: priceMeta( 'on_request' ),
	} );
	const variable = await create( {
		name: `${ NAME_PREFIX }Akanjo`,
		type: 'variable',
		attributes: [
			{
				name: 'Size',
				options: [ 'S', 'XL' ],
				visible: true,
				variation: true,
			},
		],
	} );
	for ( const [ size, price, type ] of [
		[ 'S', '30000', 'fixed' ],
		[ 'XL', '', 'on_request' ],
	] ) {
		await requestUtils.rest( {
			method: 'POST',
			path: `/wc/v3/products/${ variable.id }/variations`,
			data: {
				regular_price: price,
				attributes: [ { name: 'Size', option: size } ],
				meta_data: priceMeta( type ),
			},
		} );
	}

	const catalog = Object.fromEntries(
		Object.entries( { simple, onRequest, variable } ).map(
			( [ role, product ] ) => [
				role,
				{ id: product.id, name: product.name, url: product.permalink },
			]
		)
	);
	fs.writeFileSync( CATALOG_PATH(), JSON.stringify( catalog, null, '\t' ) );

	return catalog;
}

/**
 * The catalogue created before the run.
 *
 * @return {Object} Products, by role.
 */
function readCatalog() {
	return JSON.parse( fs.readFileSync( CATALOG_PATH(), 'utf8' ) );
}

module.exports = { createCatalog, readCatalog };
