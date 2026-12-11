<?php
/**
 * WooCommerce stock management neutralization.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Turns off stock management for the whole catalogue.
 *
 * Nothing is written: the WooCommerce settings and the stock data of each product are kept as they are, and come
 * back when MadaCommerce is deactivated. Only the values WooCommerce reads are overridden.
 *
 * @since 0.1.0
 */
final class Stock_Neutralizer {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// With the global setting off, WooCommerce ignores the per-product "manage stock" flag and hides stock fields.
		add_filter( 'pre_option_woocommerce_manage_stock', array( $this, 'disabled' ) );
		add_filter( 'pre_option_woocommerce_hide_out_of_stock_items', array( $this, 'disabled' ) );

		// A stored "out of stock" status must neither hide a product or variation nor be displayed.
		add_filter( 'woocommerce_product_is_in_stock', '__return_true', PHP_INT_MAX );
		add_filter( 'woocommerce_get_stock_html', '__return_empty_string', PHP_INT_MAX );
	}

	/**
	 * Value of a disabled WooCommerce yes/no option.
	 *
	 * @return string
	 */
	public function disabled(): string {
		return 'no';
	}
}
