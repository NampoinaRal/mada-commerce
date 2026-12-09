<?php
/**
 * Plugin Name:          MadaCommerce
 * Description:          Product catalogue and contact cart for Malagasy merchants: buyers send their selection to the seller via WhatsApp or Messenger, without checkout or online payment.
 * Version:              0.1.0
 * Requires at least:    7.1
 * Requires PHP:         8.5
 * Requires Plugins:     woocommerce
 * Author:               MadaCommerce contributors
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          mada-commerce
 * Domain Path:          /languages
 * WC requires at least: 11.2
 * WC tested up to:      11.3
 *
 * @package MadaCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'MADACOMMERCE_VERSION', '0.1.0' );
define( 'MADACOMMERCE_FILE', __FILE__ );
define( 'MADACOMMERCE_PATH', plugin_dir_path( __FILE__ ) );
define( 'MADACOMMERCE_URL', plugin_dir_url( __FILE__ ) );
define( 'MADACOMMERCE_MIN_PHP', '8.5' );
define( 'MADACOMMERCE_MIN_WP', '7.1' );
define( 'MADACOMMERCE_MIN_WC', '11.2' );

// Stop before loading any class if the PHP version is too old: the code below may use syntax it cannot parse.
if ( version_compare( PHP_VERSION, MADACOMMERCE_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: required PHP version, 2: current PHP version. */
						__( 'MadaCommerce requires PHP %1$s or later. This site runs PHP %2$s.', 'mada-commerce' ),
						MADACOMMERCE_MIN_PHP,
						PHP_VERSION
					)
				)
			);
		}
	);
	return;
}

$madacommerce_autoload = MADACOMMERCE_PATH . 'vendor/autoload.php';

if ( ! is_readable( $madacommerce_autoload ) ) {
	add_action(
		'admin_notices',
		static function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'MadaCommerce is incomplete: the vendor/autoload.php file is missing. Install a release archive, or run "composer install" in the plugin folder.', 'mada-commerce' )
			);
		}
	);
	return;
}

require_once $madacommerce_autoload;
unset( $madacommerce_autoload );

register_activation_hook( __FILE__, array( \MadaCommerce\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \MadaCommerce\Core\Deactivator::class, 'deactivate' ) );

\MadaCommerce\Plugin::instance()->boot();
