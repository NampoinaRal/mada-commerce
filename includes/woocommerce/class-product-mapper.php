<?php
/**
 * WooCommerce product mapping.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Catalog\Mga_Price;
use MadaCommerce\Catalog\Price_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Reads WooCommerce product objects into the plain data the MadaCommerce rules work on.
 *
 * Reads only: it never writes to a product. Values are read in the `edit` context, so that filters added by other
 * extensions do not change what the rules see.
 *
 * @since 0.2.0
 */
final class Product_Mapper {

	/**
	 * Effective price mode of a simple product or of a variation.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string One of the Price_Type constants.
	 */
	public function price_type( \WC_Product $product ): string {
		return Price_Type::resolve( $this->stored_price_type( $product ), (string) $product->get_regular_price( 'edit' ) );
	}

	/**
	 * Amount to show publicly, if any.
	 *
	 * Only a `fixed` price holding a valid MGA amount is shown. Anything else is shown as "price on request", so that
	 * a zero, decimal or contradictory price never reaches the public catalogue.
	 *
	 * @param \WC_Product $product Simple product or variation.
	 * @return int|null Amount in ariary, or null when no price must be shown.
	 */
	public function displayable_amount( \WC_Product $product ): ?int {
		if ( Price_Type::FIXED !== $this->price_type( $product ) ) {
			return null;
		}

		return Mga_Price::to_int( (string) $product->get_regular_price( 'edit' ) );
	}

	/**
	 * Amounts shown for the visible variations of a variable product. Variations on request are left out.
	 *
	 * @param \WC_Product_Variable $product Variable product.
	 * @return int[]
	 */
	public function displayable_variation_amounts( \WC_Product_Variable $product ): array {
		// WooCommerce's price list of the visible variations goes through Public_Price_Data::variation_list_price(),
		// which gives each variation its displayable amount or an empty price, and WooCommerce leaves empty prices out.
		// The list is kept in a transient that WooCommerce clears when a product changes: shop pages do not load every
		// variation of every product.
		$prices = $product->get_variation_prices( false );

		return array_values( array_map( 'intval', (array) ( $prices['price'] ?? array() ) ) );
	}

	/**
	 * Snapshot used by the compatibility rules.
	 *
	 * @see \MadaCommerce\Catalog\Product_Compatibility::check()
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, mixed>
	 */
	public function snapshot( \WC_Product $product ): array {
		$snapshot = array(
			'type'                 => $product->get_type(),
			'status'               => $product->get_status( 'edit' ),
			'price_type'           => $this->stored_price_type( $product ),
			'regular_price'        => (string) $product->get_regular_price( 'edit' ),
			'sale_price'           => (string) $product->get_sale_price( 'edit' ),
			'variation_attributes' => array(),
			'variations'           => array(),
		);

		if ( ! $product instanceof \WC_Product_Variable ) {
			return $snapshot;
		}

		$snapshot['variation_attributes'] = $this->variation_attributes( $product );

		$children = $product->get_children();
		if ( array() !== $children ) {
			WooCommerce_Product_Store::prime( array_map( 'intval', $children ) );
		}

		foreach ( $children as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! $variation instanceof \WC_Product_Variation ) {
				continue;
			}

			$snapshot['variations'][ (int) $child_id ] = array(
				'status'        => $variation->get_status( 'edit' ),
				'price_type'    => $this->stored_price_type( $variation ),
				'regular_price' => (string) $variation->get_regular_price( 'edit' ),
				'sale_price'    => (string) $variation->get_sale_price( 'edit' ),
				'attributes'    => $this->normalize_variation_values( $product, $variation->get_attributes( 'edit' ) ),
			);
		}

		return $snapshot;
	}

	/**
	 * Stored price mode, or null when absent.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string|null
	 */
	private function stored_price_type( \WC_Product $product ): ?string {
		$stored = $product->get_meta( Price_Type::META_KEY, true, 'edit' );

		return is_string( $stored ) && '' !== $stored ? $stored : null;
	}

	/**
	 * Variation attributes of a variable product, with the values each one allows.
	 *
	 * Taxonomy attributes allow their term slugs. Custom attributes allow their options, compared by sanitized title
	 * as WooCommerce does when it matches variations.
	 *
	 * @param \WC_Product_Variable $product Variable product.
	 * @return array<string, string[]> Attribute key => allowed values.
	 */
	private function variation_attributes( \WC_Product_Variable $product ): array {
		$allowed = array();

		foreach ( $product->get_attributes( 'edit' ) as $key => $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute || ! $attribute->get_variation() ) {
				continue;
			}

			$values = $attribute->is_taxonomy()
				? $attribute->get_slugs()
				: array_map( 'sanitize_title', $attribute->get_options() );

			$allowed[ (string) $key ] = array_values( array_map( 'strval', $values ) );
		}

		return $allowed;
	}

	/**
	 * Normalizes the attribute values of a variation the same way as the parent's allowed values.
	 *
	 * @param \WC_Product_Variable  $parent_product Parent product.
	 * @param array<string, string> $values         Variation attributes: key => value.
	 * @return array<string, string>
	 */
	private function normalize_variation_values( \WC_Product_Variable $parent_product, array $values ): array {
		$attributes = $parent_product->get_attributes( 'edit' );
		$normalized = array();

		foreach ( $values as $key => $value ) {
			$value     = (string) $value;
			$attribute = $attributes[ $key ] ?? null;

			if ( '' !== $value && $attribute instanceof \WC_Product_Attribute && ! $attribute->is_taxonomy() ) {
				$value = sanitize_title( $value );
			}

			$normalized[ (string) $key ] = $value;
		}

		return $normalized;
	}
}
