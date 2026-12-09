<?php
/**
 * Public price data integration tests: what themes, blocks, the Store API and the structured data receive.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Catalog\Price_Type;
use WP_UnitTestCase;

final class PublicPriceDataTest extends WP_UnitTestCase {

	use ProductFactory;

	private function store_api_product( int $id ): array {
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/wc/store/v1/products/' . $id ) );
		$this->assertSame( 200, $response->get_status() );

		// The Store API returns objects: compare plain arrays.
		return json_decode( (string) wp_json_encode( rest_get_server()->response_to_data( $response, false ) ), true );
	}

	private function text( string $html ): string {
		return str_replace( "\u{00A0}", ' ', html_entity_decode( wp_strip_all_tags( $html ) ) );
	}

	public function test_the_displayed_price_is_the_regular_fixed_price_never_a_sale(): void {
		$product = wc_get_product( $this->create_simple( '15000', Price_Type::FIXED, array( 'sale_price' => '12000' ) )->get_id() );

		$this->assertSame( '15000', $product->get_price() );
		$this->assertSame( '15000', $product->get_regular_price() );
		$this->assertSame( '', $product->get_sale_price() );
		$this->assertFalse( $product->is_on_sale() );

		$this->assertSame( '12000', $product->get_sale_price( 'edit' ), 'Stored values are not changed.' );
		$this->assertSame( '15000', $product->get_regular_price( 'edit' ) );
	}

	public function test_products_without_a_displayable_price_have_no_price(): void {
		foreach ( array( array( '', Price_Type::ON_REQUEST ), array( '0', Price_Type::FIXED ), array( '15000', Price_Type::ON_REQUEST ) ) as list( $price, $type ) ) {
			$product = wc_get_product( $this->create_simple( $price, $type )->get_id() );

			$this->assertSame( '', $product->get_price(), "$price / $type" );
			$this->assertSame( '', $product->get_regular_price(), "$price / $type" );
		}
	}

	public function test_variation_prices_leave_out_variations_on_request(): void {
		list( $product, $ids ) = $this->create_variable(
			array(
				'S'  => array( '30000', Price_Type::FIXED ),
				'M'  => array( '35000', Price_Type::FIXED ),
				'XL' => array( '', Price_Type::ON_REQUEST ),
			)
		);
		$product               = wc_get_product( $product->get_id() );

		$prices = $product->get_variation_prices();
		$this->assertSame( array( $ids['S'], $ids['M'] ), array_keys( $prices['price'] ) );
		$this->assertEquals( $prices['regular_price'], $prices['sale_price'], 'No variation is on sale.' );
		$this->assertSame( '30000', $product->get_price() );
		$this->assertFalse( $product->is_on_sale() );
	}

	public function test_a_variable_product_entirely_on_request_has_no_price(): void {
		list( $product ) = $this->create_variable( array( 'S' => array( '', Price_Type::ON_REQUEST ) ) );

		$this->assertSame( '', wc_get_product( $product->get_id() )->get_price() );
	}

	public function test_woocommerce_formats_amounts_in_ariary(): void {
		$this->assertSame( '35 000 Ar', $this->text( wc_price( 35000 ) ) );
		$this->assertSame( 'right_space', get_option( 'woocommerce_currency_pos' ) );
	}

	public function test_store_api_products_tell_their_price_mode(): void {
		$fixed      = $this->create_simple( '15000', Price_Type::FIXED, array( 'sale_price' => '12000' ) );
		$on_request = $this->create_simple( '', Price_Type::ON_REQUEST );

		$data = $this->store_api_product( $fixed->get_id() );
		$this->assertSame( 'fixed', $data['extensions']['madacommerce']['price_type'] );
		$this->assertSame( '15000', $data['prices']['price'] );
		$this->assertSame( '15000', $data['prices']['sale_price'] );
		$this->assertFalse( $data['on_sale'] );
		$this->assertSame( "\u{00A0}", $data['prices']['currency_thousand_separator'] );
		$this->assertSame( '', $data['prices']['currency_prefix'] );
		$this->assertSame( ' Ar', str_replace( "\u{00A0}", ' ', html_entity_decode( $data['prices']['currency_suffix'] ) ) );

		$data = $this->store_api_product( $on_request->get_id() );
		$this->assertSame( 'on_request', $data['extensions']['madacommerce']['price_type'] );
		$this->assertSame( '', $data['price_html'] );
	}

	public function test_store_api_variable_products_give_the_range_of_fixed_prices(): void {
		list( $product, $ids ) = $this->create_variable(
			array(
				'S'  => array( '30000', Price_Type::FIXED ),
				'M'  => array( '35000', Price_Type::FIXED ),
				'XL' => array( '', Price_Type::ON_REQUEST ),
			)
		);

		$data = $this->store_api_product( $product->get_id() );
		$this->assertNull( $data['extensions']['madacommerce']['price_type'] );
		$this->assertSame( '30000', $data['prices']['price_range']['min_amount'] );
		$this->assertSame( '35000', $data['prices']['price_range']['max_amount'] );

		$this->assertSame( 'on_request', $this->store_api_product( $ids['XL'] )['extensions']['madacommerce']['price_type'] );
	}

	public function test_structured_data_never_announces_a_missing_or_sale_price(): void {
		if ( ! class_exists( \WC_Structured_Data::class ) ) {
			$this->markTestSkipped( 'WooCommerce structured data is not loaded.' );
		}

		$on_request = new \WC_Structured_Data();
		$on_request->generate_product_data( wc_get_product( $this->create_simple( '', Price_Type::ON_REQUEST )->get_id() ) );
		$this->assertSame( array(), (array) $on_request->get_data(), 'Without an offer, WooCommerce gives no product data at all.' );

		$fixed = new \WC_Structured_Data();
		$fixed->generate_product_data( wc_get_product( $this->create_simple( '15000', Price_Type::FIXED, array( 'sale_price' => '12000' ) )->get_id() ) );
		$offer = $fixed->get_data()[0]['offers'][0];
		$this->assertSame( '15000', $offer['price'] ?? $offer['priceSpecification'][0]['price'] ?? null );
	}
}
