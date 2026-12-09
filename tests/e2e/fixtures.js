/**
 * Test helpers: the theme of the project, a visitor who is not signed in, and the test catalogue.
 */
const {
	test: base,
	expect,
} = require( '@wordpress/e2e-test-utils-playwright' );
const { readCatalog } = require( './catalog' );

const test = base.extend( {
	// Set by each project of playwright.config.js.
	theme: [ 'twentytwentyfive', { option: true, scope: 'worker' } ],

	catalog: async ( {}, provide ) => {
		await provide( readCatalog() );
	},

	// The product cards of a list, in either kind of theme, by product name.
	productCard: async ( { page }, provide ) => {
		await provide( ( name ) =>
			page
				.locator( 'li.product, li.wc-block-product' )
				.filter( {
					has: page.getByRole( 'heading', { name, exact: true } ),
				} )
				.first()
		);
	},
} );

// Buyers are visitors: no session, no admin bar.
test.use( { storageState: { cookies: [], origins: [] } } );

test.beforeAll( async ( { requestUtils, theme } ) => {
	await requestUtils.activateTheme( theme );
} );

/**
 * Fails when the page is wider than the screen, which forces a horizontal scroll on phones.
 *
 * @param {import('@playwright/test').Page} page Page.
 */
async function expectNoHorizontalScroll( page ) {
	const overflow = await page.evaluate(
		() => document.documentElement.scrollWidth - window.innerWidth
	);
	expect( overflow ).toBeLessThanOrEqual( 0 );
}

module.exports = { test, expect, expectNoHorizontalScroll };
