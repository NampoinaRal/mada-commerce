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
}
