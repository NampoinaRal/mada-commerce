<?php
/**
 * WooCommerce adapter.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Catalog\Catalog_Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Single entry point to WooCommerce.
 *
 * Every interaction with WooCommerce goes through this class and only uses its official functions, classes and hooks.
 * It never queries WooCommerce tables directly and never changes WooCommerce settings.
 *
 * @since 0.1.0
 */
final class WooCommerce_Adapter implements Catalog_Engine {

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return class_exists( \WooCommerce::class ) && function_exists( 'WC' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): ?string {
		if ( ! $this->is_available() || ! defined( 'WC_VERSION' ) ) {
			return null;
		}

		return (string) constant( 'WC_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function currency(): ?string {
		if ( ! $this->is_available() || ! function_exists( 'get_woocommerce_currency' ) ) {
			return null;
		}

		return (string) get_woocommerce_currency();
	}

	/**
	 * {@inheritDoc}
	 */
	public function price_decimals(): ?int {
		if ( ! $this->is_available() || ! function_exists( 'wc_get_price_decimals' ) ) {
			return null;
		}

		return (int) wc_get_price_decimals();
	}
}
