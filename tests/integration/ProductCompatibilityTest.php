<?php
/**
 * Compatibility of products edited in WooCommerce.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Admin\Product_Compatibility_Column;
use MadaCommerce\Catalog\Compatibility_Report;
use MadaCommerce\Catalog\Price_Type;
use MadaCommerce\Plugin;
use WP_UnitTestCase;

final class ProductCompatibilityTest extends WP_UnitTestCase {

	use ProductFactory;

	private function check( int $product_id ): ?Compatibility_Report {
		return Plugin::instance()->catalog_engine()->check_product( $product_id );
	}

	public function test_product_created_in_woocommerce_is_checked_without_being_changed(): void {
		$product = $this->create_simple( '15000', null );

		$report = $this->check( $product->get_id() );

		$this->assertTrue( $report->is_compatible() );
		$this->assertSame( '', get_post_meta( $product->get_id(), Price_Type::META_KEY, true ), 'The deduced mode must not be written.' );
	}

	public function test_unsupported_product_types_are_reported(): void {
		$grouped = new \WC_Product_Grouped();
		$grouped->set_name( 'Gift box' );
		$grouped->save();

		$external = new \WC_Product_External();
		$external->set_name( 'Partner product' );
		$external->set_product_url( 'https://example.com/' );
		$external->save();

		$this->assertSame( array( Compatibility_Report::UNSUPPORTED_TYPE ), $this->check( $grouped->get_id() )->reasons() );
		$this->assertSame( array( Compatibility_Report::UNSUPPORTED_TYPE ), $this->check( $external->get_id() )->reasons() );
	}

	public function test_sale_price_is_reported_and_kept(): void {
		$product = $this->create_simple( '15000', Price_Type::FIXED, array( 'sale_price' => '12000' ) );

		$this->assertSame( array( Compatibility_Report::SALE_PRICE_NOT_SUPPORTED ), $this->check( $product->get_id() )->reasons() );
		$this->assertSame( '12000', wc_get_product( $product->get_id() )->get_sale_price( 'edit' ) );
	}

	public function test_variable_product_with_mixed_modes_is_compatible(): void {
		list( $product ) = $this->create_variable(
			array(
				'S'  => array( '30000', Price_Type::FIXED ),
				'XL' => array( '', Price_Type::ON_REQUEST ),
			)
		);

		$report = $this->check( $product->get_id() );

		$this->assertTrue( $report->is_compatible() );
		$this->assertSame( array(), $report->invalid_variation_ids() );
	}

	public function test_variation_with_unknown_attribute_value_is_reported(): void {
		list( $product ) = $this->create_variable( array( 'S' => array( '30000', Price_Type::FIXED ) ) );
		$invalid_id      = $this->create_variation( $product->get_id(), array( 'size' => 'XXL' ), '35000', Price_Type::FIXED );

		$report = $this->check( $product->get_id() );

		$this->assertTrue( $report->is_compatible() );
		$this->assertSame( array( $invalid_id ), $report->invalid_variation_ids() );
	}

	public function test_global_attribute_values_are_matched_by_term_slug(): void {
		$attribute_id = wc_create_attribute(
			array(
				'name' => 'Color',
				'slug' => 'color',
			)
		);
		register_taxonomy( 'pa_color', array( 'product' ) );
		$blue = wp_insert_term( 'Blue', 'pa_color' );
		wp_insert_term( 'Red', 'pa_color' );

		$attribute = new \WC_Product_Attribute();
		$attribute->set_id( $attribute_id );
		$attribute->set_name( 'pa_color' );
		$attribute->set_options( array( $blue['term_id'] ) );
		$attribute->set_variation( true );

		$product = new \WC_Product_Variable();
		$product->set_name( 'Cap' );
		$product->set_status( 'publish' );
		$product->set_attributes( array( $attribute ) );
		$product->save();

		$valid_id   = $this->create_variation( $product->get_id(), array( 'pa_color' => 'blue' ), '10000', Price_Type::FIXED );
		$invalid_id = $this->create_variation( $product->get_id(), array( 'pa_color' => 'red' ), '10000', Price_Type::FIXED );

		$report = $this->check( $product->get_id() );

		$this->assertTrue( $report->is_compatible() );
		$this->assertSame( array(), $report->variation_reasons()[ $valid_id ] );
		$this->assertSame( array( $invalid_id ), $report->invalid_variation_ids(), 'Red is a term of the attribute but not of this product.' );
	}

	public function test_published_variable_product_without_valid_variation_is_incompatible(): void {
		list( $product ) = $this->create_variable( array( 'S' => array( '0', Price_Type::FIXED ) ) );

		$this->assertSame( array( Compatibility_Report::NO_VALID_VARIATION ), $this->check( $product->get_id() )->reasons() );
	}

	public function test_variations_and_unknown_ids_are_not_checked_as_products(): void {
		list( , $ids ) = $this->create_variable( array( 'S' => array( '30000', Price_Type::FIXED ) ) );

		$this->assertNull( $this->check( $ids['S'] ) );
		$this->assertNull( $this->check( 999999 ) );
		$this->assertNull( $this->check( self::factory()->post->create() ) );
	}

	public function test_product_list_column_reports_the_reasons(): void {
		$column = new Product_Compatibility_Column( Plugin::instance()->catalog_engine() );

		$compatible   = $this->create_simple( '15000' );
		$incompatible = $this->create_simple( '15000', Price_Type::FIXED, array( 'sale_price' => '12000' ) );

		$this->assertStringContainsString( 'Compatible', $column->column_html( $compatible->get_id() ) );
		$html = $column->column_html( $incompatible->get_id() );
		$this->assertStringContainsString( 'Incompatible', $html );
		$this->assertStringContainsString( 'Sale prices are not supported', $html );
	}
}
