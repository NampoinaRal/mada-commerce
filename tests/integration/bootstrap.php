<?php
/**
 * Integration tests bootstrap: WordPress test library + WooCommerce + MadaCommerce.
 *
 * Runs inside wp-env, where WP_TESTS_DIR points to the WordPress test library.
 *
 * @package MadaCommerce
 */

$madacommerce_tests_dir  = getenv( 'WP_TESTS_DIR' );
$madacommerce_plugin_dir = dirname( __DIR__, 2 );

if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $madacommerce_plugin_dir . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Constant defined by the WordPress test library contract.
}

require_once $madacommerce_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $madacommerce_plugin_dir ) {
		require dirname( $madacommerce_plugin_dir ) . '/woocommerce/woocommerce.php';
		require $madacommerce_plugin_dir . '/mada-commerce.php';
	}
);

tests_add_filter(
	'setup_theme',
	static function () {
		WC_Install::install();

		// Configuration required by MadaCommerce. Tests that need another configuration change it themselves.
		update_option( 'woocommerce_currency', 'MGA' );
		update_option( 'woocommerce_price_num_decimals', 0 );
	}
);

// The test site runs on localhost, whose default sender address (wordpress@localhost) PHPMailer refuses.
tests_add_filter( 'wp_mail_from', static fn() => 'wordpress@example.org' );

require $madacommerce_tests_dir . '/includes/bootstrap.php';

require __DIR__ . '/ProductFactory.php';
require __DIR__ . '/ApiRequests.php';
