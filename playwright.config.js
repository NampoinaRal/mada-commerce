/**
 * End-to-end tests of the public site, run by `npm run test:e2e` against the wp-env tests site (port 8889).
 *
 * Each scenario runs with a block theme (Twenty Twenty-Five) and a classic theme (Storefront), at desktop and phone
 * sizes.
 */
const path = require( 'path' );
const { defineConfig, devices } = require( '@playwright/test' );
const baseConfig = require( '@wordpress/scripts/config/playwright.config.js' );

const themes = [ 'twentytwentyfive', 'storefront' ];
const sizes = {
	desktop: {
		...devices[ 'Desktop Chrome' ],
		viewport: { width: 1280, height: 800 },
	},
	mobile: { ...devices[ 'Pixel 7' ] },
};

module.exports = defineConfig( {
	...baseConfig,
	testDir: './tests/e2e/specs',
	globalSetup: require.resolve( './tests/e2e/global-setup.js' ),
	webServer: { ...baseConfig.webServer, command: 'npm run env:start' },
	use: {
		...baseConfig.use,
		storageState: path.join(
			process.env.WP_ARTIFACTS_PATH,
			'storage-states/admin.json'
		),
	},
	projects: themes.flatMap( ( theme ) =>
		Object.entries( sizes ).map( ( [ size, device ] ) => ( {
			name: `${ theme }-${ size }`,
			use: { ...device, theme },
		} ) )
	),
} );
