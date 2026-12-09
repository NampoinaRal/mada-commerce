<?php
/**
 * Uninstall entry point.
 *
 * Data is removed only when the administrator enabled "Delete all MadaCommerce data" on the setup screen.
 *
 * @package MadaCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$madacommerce_autoload = __DIR__ . '/vendor/autoload.php';

if ( is_readable( $madacommerce_autoload ) ) {
	require_once $madacommerce_autoload;
	\MadaCommerce\Core\Uninstaller::uninstall();
}
