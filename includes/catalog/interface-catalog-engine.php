<?php
/**
 * Catalogue engine contract.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * The storage engine behind the catalogue.
 *
 * Business services depend on this interface, never on WooCommerce directly. The WooCommerce adapter is the only
 * implementation in the MVP; the interface grows with the needs of each phase and is not a speculative abstraction.
 *
 * @since 0.1.0
 */
interface Catalog_Engine {

	/**
	 * Whether the engine is installed and active.
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Engine version, or null when unavailable.
	 *
	 * @return string|null
	 */
	public function version(): ?string;

	/**
	 * ISO 4217 code of the configured currency, or null when unavailable.
	 *
	 * @return string|null
	 */
	public function currency(): ?string;

	/**
	 * Number of decimals configured for prices, or null when unavailable.
	 *
	 * @return int|null
	 */
	public function price_decimals(): ?int;

	/**
	 * Checks a product against the MadaCommerce catalogue rules, without changing it.
	 *
	 * @since 0.1.0
	 *
	 * @param int $product_id Product ID.
	 * @return Compatibility_Report|null Null when no product (variations excluded) has this ID.
	 */
	public function check_product( int $product_id ): ?Compatibility_Report;
}
