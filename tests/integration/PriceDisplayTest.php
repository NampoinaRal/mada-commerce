<?php
/**
 * Public price display integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Catalog\Price_Type;
use WP_UnitTestCase;

final class PriceDisplayTest extends WP_UnitTestCase {

	use ProductFactory;

	private function text( string $html ): string {
		return str_replace( "\u{00A0}", ' ', wp_strip_all_tags( $html ) );
	}

	public function test_fixed_price_is_shown_in_ariary(): void {
		$html = $this->create_simple( '15000' )->get_price_html();

		$this->assertSame( '15 000 Ar', $this->text( $html ) );
		$this->assertStringContainsString( 'woocommerce-Price-amount', $html );
	}

	public function test_product_on_request_shows_nothing(): void {
		$this->assertSame( '', $this->create_simple( '', Price_Type::ON_REQUEST )->get_price_html() );
	}

	public function test_product_created_in_woocommerce_uses_the_deduced_mode(): void {
		$this->assertSame( '15 000 Ar', $this->text( $this->create_simple( '15000', null )->get_price_html() ) );
		$this->assertSame( '', $this->create_simple( '', null )->get_price_html() );
	}

	public function test_invalid_or_contradictory_prices_are_never_shown(): void {
		$this->assertSame( '', $this->create_simple( '0' )->get_price_html() );
		$this->assertSame( '', $this->create_simple( '15000', Price_Type::ON_REQUEST )->get_price_html() );
	}

	public function test_sale_price_is_ignored(): void {
		$product = $this->create_simple( '15000', Price_Type::FIXED, array( 'sale_price' => '12000' ) );

		$this->assertSame( '15 000 Ar', $this->text( $product->get_price_html() ) );
	}

	public function test_variable_product_shows_only_the_range_of_fixed_prices(): void {
		list( $product ) = $this->create_variable(
			array(
				'S'  => array( '30000', Price_Type::FIXED ),
				'M'  => array( '35000', Price_Type::FIXED ),
				'XL' => array( '', Price_Type::ON_REQUEST ),
			)
		);

		$this->assertSame( '30 000 Ar – 35 000 Ar', $this->text( $product->get_price_html() ) );
	}

	public function test_variable_product_with_a_single_fixed_price(): void {
		list( $product ) = $this->create_variable(
			array(
				'S' => array( '30000', Price_Type::FIXED ),
				'M' => array( '30000', Price_Type::FIXED ),
			)
		);

		$this->assertSame( '30 000 Ar', $this->text( $product->get_price_html() ) );
	}

	public function test_variable_product_entirely_on_request(): void {
		list( $product ) = $this->create_variable(
			array(
				'S' => array( '', Price_Type::ON_REQUEST ),
				'M' => array( '', Price_Type::ON_REQUEST ),
			)
		);

		$this->assertSame( '', $product->get_price_html() );
	}

	public function test_variations_on_request_are_offered_on_the_product_page(): void {
		list( $product, $ids ) = $this->create_variable(
			array(
				'S'  => array( '30000', Price_Type::FIXED ),
				'XL' => array( '', Price_Type::ON_REQUEST ),
			)
		);

		$variations = array_column( $product->get_available_variations(), null, 'variation_id' );

		$this->assertArrayHasKey( $ids['XL'], $variations, 'A variation without a price must stay selectable.' );
		$this->assertSame( Price_Type::ON_REQUEST, $variations[ $ids['XL'] ]['price_type'] );
		$this->assertSame( '', $variations[ $ids['XL'] ]['price_html'] );
		$this->assertSame( Price_Type::FIXED, $variations[ $ids['S'] ]['price_type'] );
		$this->assertSame( '30000', $variations[ $ids['S'] ]['unit_price'] );
		$this->assertNull( $variations[ $ids['XL'] ]['unit_price'] );
		$this->assertSame( '30 000 Ar', $this->text( $variations[ $ids['S'] ]['price_html'] ) );
	}

	public function test_disabled_variations_stay_hidden(): void {
		list( $product, $ids ) = $this->create_variable( array( 'S' => array( '30000', Price_Type::FIXED ) ) );
		$disabled_id           = $this->create_variation( $product->get_id(), array( 'size' => 'M' ), '', Price_Type::ON_REQUEST, array( 'status' => 'private' ) );

		$this->assertTrue( wc_get_product( $ids['S'] )->variation_is_visible() );
		$this->assertFalse( wc_get_product( $disabled_id )->variation_is_visible() );
	}
}
