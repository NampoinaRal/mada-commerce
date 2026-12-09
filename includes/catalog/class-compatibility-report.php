<?php
/**
 * Product compatibility report.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Result of a product compatibility check.
 *
 * Product-level reasons make the whole product incompatible. Variation-level reasons only make that variation
 * invalid: a variable product stays compatible as long as its own rules hold.
 *
 * @since 0.2.0
 */
final class Compatibility_Report {

	public const UNSUPPORTED_TYPE             = 'unsupported_type';
	public const INVALID_PRICE                = 'invalid_price';
	public const PRICE_ON_REQUEST_HAS_PRICE   = 'price_on_request_has_price';
	public const SALE_PRICE_NOT_SUPPORTED     = 'sale_price_not_supported';
	public const PARENT_PRICE_NOT_SUPPORTED   = 'parent_price_not_supported';
	public const INVALID_VARIATION_ATTRIBUTES = 'invalid_variation_attributes';
	public const NO_VALID_VARIATION           = 'no_valid_variation';

	/**
	 * Product-level reasons.
	 *
	 * @var string[]
	 */
	private array $reasons;

	/**
	 * Reasons of each variation, keyed by variation ID. Valid variations have an empty list.
	 *
	 * @var array<int, string[]>
	 */
	private array $variation_reasons;

	/**
	 * Constructor.
	 *
	 * @param string[]             $reasons           Product-level reasons.
	 * @param array<int, string[]> $variation_reasons Reasons of each variation, keyed by variation ID.
	 */
	public function __construct( array $reasons, array $variation_reasons = array() ) {
		$this->reasons           = array_values( array_unique( $reasons ) );
		$this->variation_reasons = $variation_reasons;
	}

	/**
	 * Whether MadaCommerce can use the product.
	 *
	 * @return bool
	 */
	public function is_compatible(): bool {
		return array() === $this->reasons;
	}

	/**
	 * Product-level reasons.
	 *
	 * @return string[]
	 */
	public function reasons(): array {
		return $this->reasons;
	}

	/**
	 * Reasons of each variation, keyed by variation ID.
	 *
	 * @return array<int, string[]>
	 */
	public function variation_reasons(): array {
		return $this->variation_reasons;
	}

	/**
	 * IDs of the variations that break a rule.
	 *
	 * @return int[]
	 */
	public function invalid_variation_ids(): array {
		return array_keys( array_filter( $this->variation_reasons ) );
	}
}
