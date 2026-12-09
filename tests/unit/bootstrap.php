<?php
/**
 * Unit tests bootstrap: pure PHP, no WordPress.
 *
 * @package MadaCommerce
 */

// Plugin files stop when ABSPATH is undefined; unit tests only load classes that do not call WordPress.
define( 'ABSPATH', sys_get_temp_dir() . '/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Stands in for WordPress in pure unit tests.

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';
