/**
 * Build of the public components.
 *
 * `npm run build:public` builds the blocks found in `public/js/src` (their `block.json` files list their scripts) and
 * adds the public selection script, which the blocks and the shortcodes share. The admin build names its entry on the
 * command line and is left unchanged.
 */
const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	entry: () => {
		const entries =
			typeof defaultConfig.entry === 'function'
				? defaultConfig.entry()
				: defaultConfig.entry;

		if ( process.env.WP_ENTRY ) {
			return entries;
		}

		return {
			...entries,
			selection: path.resolve(
				__dirname,
				'public/js/src/selection/index.js'
			),
		};
	},
};
