<?php
/**
 * Product creation helpers for integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Catalog\Price_Type;

/**
 * Creates WooCommerce products through the official WooCommerce classes, as a merchant or an extension would.
 */
trait ProductFactory {

	/**
	 * Creates a published simple product.
	 *
	 * @param string      $regular_price Regular price ('' for none).
	 * @param string|null $price_type    Stored price mode, or null to store none (product created in WooCommerce).
	 * @param array       $props         Other WooCommerce props.
	 */
	private function create_simple( string $regular_price, ?string $price_type = Price_Type::FIXED, array $props = array() ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_props(
			array_merge(
				array(
					'name'          => 'Bottle of oil',
					'status'        => 'publish',
					'regular_price' => $regular_price,
				),
				$props
			)
		);

		if ( null !== $price_type ) {
			$product->update_meta_data( Price_Type::META_KEY, $price_type );
		}

		$product->save();

		return $product;
	}

	/**
	 * Creates a published variable product with a custom "Size" attribute (S, M, XL).
	 *
	 * @param array<string, array{0: string, 1: string|null}> $variations Size => [regular price, stored price mode].
	 * @param array                                           $props      Other WooCommerce props of the parent.
	 * @return array{0: \WC_Product_Variable, 1: array<string, int>} Product and variation IDs keyed by size.
	 */
	private function create_variable( array $variations, array $props = array() ): array {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'M', 'XL' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$product = new \WC_Product_Variable();
		$product->set_props(
			array_merge(
				array(
					'name'   => 'Shirt',
					'status' => 'publish',
				),
				$props
			)
		);
		$product->set_attributes( array( $attribute ) );
		$product->save();

		$ids = array();
		foreach ( $variations as $size => list( $regular_price, $price_type ) ) {
			$ids[ $size ] = $this->create_variation( $product->get_id(), array( 'size' => $size ), $regular_price, $price_type );
		}

		\WC_Product_Variable::sync( $product->get_id() );

		return array( wc_get_product( $product->get_id() ), $ids );
	}

	/**
	 * Creates an enabled variation.
	 *
	 * @param int                   $parent_id     Parent product ID.
	 * @param array<string, string> $attributes    Attribute key => value.
	 * @param string                $regular_price Regular price.
	 * @param string|null           $price_type    Stored price mode.
	 * @param array                 $props         Other WooCommerce props.
	 */
	private function create_variation( int $parent_id, array $attributes, string $regular_price, ?string $price_type, array $props = array() ): int {
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent_id );
		$variation->set_attributes( $attributes );
		$variation->set_props(
			array_merge(
				array(
					'status'        => 'publish',
					'regular_price' => $regular_price,
				),
				$props
			)
		);

		if ( null !== $price_type ) {
			$variation->update_meta_data( Price_Type::META_KEY, $price_type );
		}

		return $variation->save();
	}
}
