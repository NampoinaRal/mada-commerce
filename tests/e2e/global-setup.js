/**
 * Prepares the tests site: active plugins, MGA currency, permalinks, the shop pages, the administrator session for REST requests, and the test catalogue.
 */
const { execSync } = require( 'child_process' );
const { request } = require( '@playwright/test' );
const { RequestUtils } = require( '@wordpress/e2e-test-utils-playwright' );
const { createCatalog } = require( './catalog' );

/**
 * Runs WP-CLI on the tests site.
 *
 * @param {string} command WP-CLI command, without `wp`.
 */
function wp( command ) {
	execSync( `npx wp-env run tests-cli wp ${ command }`, { stdio: 'pipe' } );
}

/**
 * @param {import('@playwright/test').FullConfig} config Configuration.
 * @return {Promise<void>}
 */
module.exports = async function globalSetup( config ) {
	// The PHP integration tests share the tests site database and reset it: set the site up again.
	wp( 'plugin activate woocommerce mada-commerce' );
	wp( 'option update woocommerce_currency MGA' );
	wp( 'option update woocommerce_price_num_decimals 0' );
	wp( "rewrite structure '/%postname%/' --hard" );
	// Directly: the "wc tool" command goes through the REST API, whose loading exceeds the WP-CLI memory limit with
	// WordPress 7.2.
	wp( `eval 'WC_Install::create_pages();'` );
	wp( `eval '\\MadaCommerce\\Contact_Cart\\Contact_Cart_Page::ensure();'` );

	const { storageState, baseURL } = config.projects[ 0 ].use;
	const requestContext = await request.newContext( { baseURL } );
	const requestUtils = new RequestUtils( requestContext, {
		storageStatePath: storageState,
	} );

	await requestUtils.setupRest();
	await createCatalog( requestUtils );

	await requestContext.dispose();
};
