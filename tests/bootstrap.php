<?php
/**
 * PHPUnit bootstrap.
 *
 * The integration suite needs the WordPress test library (WP_TESTS_DIR, provided by wp-env). Without it, only the
 * unit suite can run.
 *
 * @package MadaCommerce
 */

$madacommerce_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( false === $madacommerce_tests_dir || '' === $madacommerce_tests_dir ) {
	require __DIR__ . '/unit/bootstrap.php';
	return;
}

require __DIR__ . '/integration/bootstrap.php';
