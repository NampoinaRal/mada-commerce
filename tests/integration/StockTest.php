<?php
/**
 * Stock neutralization integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Catalog\Price_Type;
use MadaCommerce\WooCommerce\Stock_Neutralizer;
use WP_UnitTestCase;

final class StockTest extends WP_UnitTestCase {

	use ProductFactory;

	public function test_stock_management_is_disabled_without_changing_the_setting(): void {
		// Store the merchant's setting as WooCommerce would without MadaCommerce, then enable the neutralization again.
		remove_all_filters( 'pre_option_woocommerce_manage_stock' );
		update_option( 'woocommerce_manage_stock', 'yes' );
		( new Stock_Neutralizer() )->register();

		$this->assertSame( 'no', get_option( 'woocommerce_manage_stock' ) );

		remove_all_filters( 'pre_option_woocommerce_manage_stock' );
		$this->assertSame( 'yes', get_option( 'woocommerce_manage_stock' ), 'The stored setting must be kept.' );
	}

	public function test_product_stock_data_is_ignored_but_kept(): void {
		$product = $this->create_simple(
			'15000',
			Price_Type::FIXED,
			array(
				'manage_stock'   => true,
				'stock_quantity' => 0,
				'stock_status'   => 'outofstock',
			)
		);
		$product = wc_get_product( $product->get_id() );

		$this->assertFalse( $product->managing_stock() );
		$this->assertTrue( $product->is_in_stock() );
		$this->assertSame( '', wc_get_stock_html( $product ) );
		$this->assertTrue( $product->get_manage_stock( 'edit' ), 'Stored stock data must not be deleted.' );
		$this->assertSame( 'outofstock', $product->get_stock_status( 'edit' ) );
	}

	public function test_out_of_stock_items_are_not_hidden(): void {
		update_option( 'woocommerce_hide_out_of_stock_items', 'yes' );

		list( $product, $ids ) = $this->create_variable(
			array(
				'S' => array( '30000', Price_Type::FIXED ),
				'M' => array( '35000', Price_Type::FIXED ),
			)
		);
		$variation             = wc_get_product( $ids['M'] );
		$variation->set_stock_status( 'outofstock' );
		$variation->save();

		$this->assertSame( 'no', get_option( 'woocommerce_hide_out_of_stock_items' ) );
		$this->assertContains( $ids['M'], array_column( wc_get_product( $product->get_id() )->get_available_variations(), 'variation_id' ) );
	}
}
