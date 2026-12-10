/**
 * WP-CLI on the tests site, and the shop settings the tests use.
 */
const { execSync } = require( 'child_process' );

const SHOP_SETTINGS = {
	shop_name: 'Tsena E2E',
	contact_channels: {
		whatsapp: { enabled: true, phone: '261340000000' },
		messenger: { enabled: true, url: 'https://m.me/tsena-e2e' },
	},
};

/**
 * Runs WP-CLI on the tests site.
 *
 * @param {string} command WP-CLI command, without `wp`.
 */
function wp( command ) {
	execSync( `npx wp-env run tests-cli wp ${ command }`, { stdio: 'pipe' } );
}

/**
 * Stores the shop settings, both channels enabled unless changed.
 *
 * @param {Object} [channels] Contact channels replacing those of the tests.
 */
function saveShopSettings( channels = SHOP_SETTINGS.contact_channels ) {
	const settings = JSON.stringify( {
		...SHOP_SETTINGS,
		contact_channels: channels,
	} );
	wp( `option update madacommerce_settings '${ settings }' --format=json` );
}

module.exports = { SHOP_SETTINGS, saveShopSettings, wp };
