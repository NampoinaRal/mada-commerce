<?php
/**
 * Product compatibility rules.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that a product follows the MadaCommerce catalogue rules.
 *
 * Products edited directly in WooCommerce may break these rules. They are reported, never corrected silently.
 * The rules work on a plain snapshot of the product, so that they do not depend on WooCommerce.
 *
 * @since 0.2.0
 *
 * @phpstan-type Priced array{price_type: string|null, regular_price: string, sale_price: string}
 * @phpstan-type Variation array{status: string, price_type: string|null, regular_price: string, sale_price: string, attributes: array<string, string>}
 * @phpstan-type Snapshot array{type: string, status: string, price_type: string|null, regular_price: string, sale_price: string, variation_attributes: array<string, string[]>, variations: array<int, Variation>}
 */
final class Product_Compatibility {

	/**
	 * Product types MadaCommerce supports.
	 */
	public const SUPPORTED_TYPES = array( 'simple', 'variable' );

	/**
	 * Status of a published product or of an enabled variation.
	 */
	private const PUBLISHED = 'publish';

	/**
	 * Checks a product.
	 *
	 * Snapshot keys: `type`, `status`, `price_type` (stored mode or null), `regular_price`, `sale_price`. Variable
	 * products also give `variation_attributes` (attribute key => allowed values) and `variations` (variation ID =>
	 * `status`, `price_type`, `regular_price`, `sale_price`, `attributes` as attribute key => value, '' meaning any).
	 *
	 * @param array<string, mixed> $product Product snapshot.
	 * @return Compatibility_Report
	 */
	public static function check( array $product ): Compatibility_Report {
		if ( ! in_array( $product['type'], self::SUPPORTED_TYPES, true ) ) {
			return new Compatibility_Report( array( Compatibility_Report::UNSUPPORTED_TYPE ) );
		}

		if ( 'simple' === $product['type'] ) {
			return new Compatibility_Report( self::price_reasons( $product ) );
		}

		return self::check_variable( $product );
	}

	/**
	 * Checks a variable product and its variations.
	 *
	 * @param array<string, mixed> $product Product snapshot.
	 * @return Compatibility_Report
	 */
	private static function check_variable( array $product ): Compatibility_Report {
		$reasons = array();

		// The parent never carries a price: each variation defines its own.
		if ( '' !== $product['regular_price'] || '' !== $product['sale_price'] ) {
			$reasons[] = Compatibility_Report::PARENT_PRICE_NOT_SUPPORTED;
		}

		$variation_reasons = array();
		$valid_enabled     = 0;

		foreach ( $product['variations'] as $variation_id => $variation ) {
			$found = self::price_reasons( $variation );

			if ( ! self::attributes_match( $product['variation_attributes'], $variation['attributes'] ) ) {
				$found[] = Compatibility_Report::INVALID_VARIATION_ATTRIBUTES;
			}

			$variation_reasons[ (int) $variation_id ] = $found;

			if ( array() === $found && self::PUBLISHED === $variation['status'] ) {
				++$valid_enabled;
			}
		}

		if ( self::PUBLISHED === $product['status'] && 0 === $valid_enabled ) {
			$reasons[] = Compatibility_Report::NO_VALID_VARIATION;
		}

		return new Compatibility_Report( $reasons, $variation_reasons );
	}

	/**
	 * Price rules of a simple product or of a variation.
	 *
	 * @param array<string, mixed> $item Snapshot with `price_type`, `regular_price` and `sale_price`.
	 * @return string[]
	 */
	private static function price_reasons( array $item ): array {
		$reasons = array();
		$type    = Price_Type::resolve( $item['price_type'], $item['regular_price'] );

		if ( Price_Type::FIXED === $type && ! Mga_Price::is_valid( $item['regular_price'] ) ) {
			$reasons[] = Compatibility_Report::INVALID_PRICE;
		}

		if ( Price_Type::ON_REQUEST === $type && '' !== $item['regular_price'] ) {
			$reasons[] = Compatibility_Report::PRICE_ON_REQUEST_HAS_PRICE;
		}

		// Promotions are not part of the MVP.
		if ( '' !== $item['sale_price'] ) {
			$reasons[] = Compatibility_Report::SALE_PRICE_NOT_SUPPORTED;
		}

		return $reasons;
	}

	/**
	 * Whether the attributes of a variation match the variation attributes of its parent.
	 *
	 * The variation must give a value for every variation attribute of the parent and no other. A value is either
	 * empty ("any") or one of the values the parent allows.
	 *
	 * @param array<string, string[]> $allowed   Parent variation attributes: key => allowed values.
	 * @param array<string, string>   $variation Variation attributes: key => value.
	 * @return bool
	 */
	private static function attributes_match( array $allowed, array $variation ): bool {
		if ( array() === $allowed ) {
			return false;
		}

		$expected = array_keys( $allowed );
		$given    = array_keys( $variation );
		sort( $expected );
		sort( $given );

		if ( $expected !== $given ) {
			return false;
		}

		foreach ( $variation as $key => $value ) {
			if ( '' !== $value && ! in_array( $value, $allowed[ $key ], true ) ) {
				return false;
			}
		}

		return true;
	}
}
