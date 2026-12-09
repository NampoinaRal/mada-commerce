<?php
/**
 * WooCommerce adapter.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Catalog\Catalog_Engine;
use MadaCommerce\Catalog\Compatibility_Report;
use MadaCommerce\Catalog\Product_Compatibility;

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
	 * Product mapper.
	 *
	 * @var Product_Mapper
	 */
	private Product_Mapper $mapper;

	/**
	 * Constructor.
	 *
	 * @param Product_Mapper $mapper Product mapper.
	 */
	public function __construct( Product_Mapper $mapper ) {
		$this->mapper = $mapper;
	}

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

	/**
	 * Checks a product against the MadaCommerce catalogue rules, without changing it.
	 *
	 * @param int $product_id Product ID.
	 * @return Compatibility_Report|null Null when no product (variations excluded) has this ID.
	 */
	public function check_product( int $product_id ): ?Compatibility_Report {
		if ( ! $this->is_available() || $product_id <= 0 ) {
			return null;
		}

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof \WC_Product || $product instanceof \WC_Product_Variation ) {
			return null;
		}

		return Product_Compatibility::check( $this->mapper->snapshot( $product ) );
	}
}
