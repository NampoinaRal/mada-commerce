<?php
/**
 * Variations API integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Catalog\Price_Type;
use WP_UnitTestCase;

final class VariationsApiTest extends WP_UnitTestCase {

	use ApiRequests;
	use ProductFactory;

	public function set_up(): void {
		parent::set_up();
		$this->act_as_member();
	}

	/**
	 * Creates a draft variable product with a global "Couleur" attribute and a custom "Taille" attribute.
	 *
	 * @return array{0: int, 1: int, 2: array<string, int>} Product ID, color attribute ID, color term IDs.
	 */
	private function variable_product(): array {
		list( $color_id, $colors ) = $this->create_global_attribute( 'Couleur', array( 'Bleu', 'Rouge', 'Vert' ) );

		$response = $this->api(
			'POST',
			'/products',
			array(
				'type'       => 'variable',
				'name'       => 'Chemise',
				'attributes' => array(
					array(
						'attribute_id' => $color_id,
						'term_ids'     => array( $colors['Bleu'], $colors['Rouge'] ),
						'variation'    => true,
					),
					array(
						'name'      => 'Taille',
						'options'   => array( 'S', 'XL' ),
						'variation' => true,
					),
				),
			)
		);
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return array( $this->data( $response )['id'], $color_id, $colors );
	}

	private function add_variation( int $product_id, array $body ): array {
		$response = $this->api( 'POST', '/products/' . $product_id . '/variations', $body );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $this->data( $response );
	}

	public function test_variations_have_their_own_price_mode(): void {
		list( $product_id, $color_id, $colors ) = $this->variable_product();

		$fixed = $this->add_variation(
			$product_id,
			array(
				'attributes'    => array(
					array(
						'attribute_id' => $color_id,
						'term_id'      => $colors['Bleu'],
					),
					array(
						'name'   => 'Taille',
						'option' => 'XL',
					),
				),
				'sku'           => 'CHM-B-XL',
				'regular_price' => '15000',
			)
		);

		$this->assertSame( $product_id, $fixed['parent_id'] );
		$this->assertTrue( $fixed['enabled'] );
		$this->assertTrue( $fixed['is_valid'] );
		$this->assertSame( 'fixed', $fixed['price_type'] );
		$this->assertSame( '15000', $fixed['regular_price'] );
		$this->assertSame(
			array(
				array(
					'attribute_id' => $color_id,
					'term_id'      => $colors['Bleu'],
				),
				array(
					'name'   => 'Taille',
					'option' => 'XL',
				),
			),
			$fixed['attributes']
		);

		$on_request = $this->add_variation(
			$product_id,
			array(
				'attributes' => array(
					array(
						'attribute_id' => $color_id,
						'term_id'      => $colors['Rouge'],
					),
				),
				'price_type' => 'on_request',
			)
		);

		$this->assertSame( 'on_request', $on_request['price_type'] );
		$this->assertNull( $on_request['regular_price'] );
		$this->assertSame(
			array(
				'name'   => 'Taille',
				'option' => null,
			),
			$on_request['attributes'][1],
			'An attribute left out means any value.'
		);

		$list = $this->api( 'GET', '/products/' . $product_id . '/variations' );
		$this->assertSame( 2, $list->get_data()['meta']['total'] );
		$this->assertSame( array( $fixed['id'], $on_request['id'] ), array_column( $this->data( $list ), 'id' ) );
	}

	public function test_attribute_values_must_be_offered_by_the_product(): void {
		list( $product_id, $color_id, $colors ) = $this->variable_product();

		$response = $this->api(
			'POST',
			'/products/' . $product_id . '/variations',
			array(
				'attributes'    => array(
					array(
						'attribute_id' => $color_id,
						'term_id'      => $colors['Vert'],
					),
					array(
						'name'   => 'Taille',
						'option' => 'XXL',
					),
					array(
						'name'   => 'Matière',
						'option' => 'Coton',
					),
				),
				'regular_price' => '15000',
			)
		);

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertEqualsCanonicalizing(
			array( 'attributes.0.term_id', 'attributes.1.option', 'attributes.2' ),
			array_keys( $response->get_data()['data']['errors'] )
		);
	}

	public function test_simple_products_have_no_variations(): void {
		$simple = $this->create_simple( '15000' );

		$response = $this->api( 'POST', '/products/' . $simple->get_id() . '/variations', array( 'regular_price' => '1000' ) );

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertArrayHasKey( 'product', $response->get_data()['data']['errors'] );
		$this->assertSame( array(), $this->data( $this->api( 'GET', '/products/' . $simple->get_id() . '/variations' ) ) );
	}

	public function test_publication_needs_a_valid_variation(): void {
		list( $product_id, $color_id, $colors ) = $this->variable_product();
		$route                                  = '/products/' . $product_id;

		$this->assertApiError( 422, 'variation_required', $this->api_with_etag( 'PATCH', $route, array( 'status' => 'publish' ) ) );

		$this->add_variation(
			$product_id,
			array(
				'attributes' => array(
					array(
						'attribute_id' => $color_id,
						'term_id'      => $colors['Bleu'],
					),
				),
				'price_type' => 'on_request',
			)
		);

		$published = $this->api_with_etag( 'PATCH', $route, array( 'status' => 'publish' ) );
		$this->assertSame( 200, $published->get_status(), wp_json_encode( $published->get_data() ) );
		$this->assertSame( 'publish', $this->data( $published )['status'] );
	}

	public function test_attribute_change_cannot_invalidate_the_last_variation_of_a_published_product(): void {
		list( $product_id, $color_id, $colors ) = $this->variable_product();
		$this->add_variation(
			$product_id,
			array(
				'attributes'    => array(
					array(
						'attribute_id' => $color_id,
						'term_id'      => $colors['Bleu'],
					),
				),
				'regular_price' => '15000',
			)
		);
		$route = '/products/' . $product_id;
		$this->api_with_etag( 'PATCH', $route, array( 'status' => 'publish' ) );

		// Removing "Bleu" from the product would leave its only variation without a valid value.
		$response = $this->api_with_etag(
			'PATCH',
			$route,
			array(
				'attributes' => array(
					array(
						'attribute_id' => $color_id,
						'term_ids'     => array( $colors['Rouge'] ),
						'variation'    => true,
					),
					array(
						'name'      => 'Taille',
						'options'   => array( 'S', 'XL' ),
						'variation' => true,
					),
				),
			)
		);

		$this->assertApiError( 422, 'variation_required', $response );
	}

	public function test_variation_update_requires_the_etag_and_follows_price_rules(): void {
		list( $product_id, $color_id, $colors ) = $this->variable_product();
		$variation                              = $this->add_variation(
			$product_id,
			array(
				'attributes'    => array(
					array(
						'attribute_id' => $color_id,
						'term_id'      => $colors['Bleu'],
					),
				),
				'regular_price' => '15000',
			)
		);
		$route                                  = '/products/' . $product_id . '/variations/' . $variation['id'];

		$this->assertApiError( 428, 'precondition_required', $this->api( 'PATCH', $route, array( 'regular_price' => '16000' ) ) );
		$this->assertApiError( 422, 'validation_error', $this->api_with_etag( 'PATCH', $route, array( 'regular_price' => '0' ) ) );

		$updated = $this->data( $this->api_with_etag( 'PATCH', $route, array( 'regular_price' => '16000' ) ) );
		$this->assertSame( '16000', $updated['regular_price'] );

		$updated = $this->data( $this->api_with_etag( 'PATCH', $route, array( 'price_type' => 'on_request' ) ) );
		$this->assertNull( $updated['regular_price'] );
	}

	public function test_last_valid_variation_of_a_published_product_is_protected(): void {
		list( $product_id, $color_id, $colors ) = $this->variable_product();
		$variation                              = $this->add_variation(
			$product_id,
			array(
				'attributes' => array(
					array(
						'attribute_id' => $color_id,
						'term_id'      => $colors['Bleu'],
					),
				),
				'price_type' => 'on_request',
			)
		);
		$this->api_with_etag( 'PATCH', '/products/' . $product_id, array( 'status' => 'publish' ) );
		$route = '/products/' . $product_id . '/variations/' . $variation['id'];

		$this->assertApiError( 409, 'last_variation_protected', $this->api_with_etag( 'DELETE', $route ) );

		$this->api_with_etag( 'PATCH', '/products/' . $product_id, array( 'status' => 'draft' ) );
		$this->assertSame( 204, $this->api_with_etag( 'DELETE', $route )->get_status() );
		$this->assertNull( get_post( $variation['id'] ), 'Variations are deleted permanently.' );
	}

	public function test_variation_of_another_product_is_not_found(): void {
		list( , $ids ) = $this->create_variable( array( 'S' => array( '30000', Price_Type::FIXED ) ) );
		list( $other ) = $this->create_variable( array( 'M' => array( '35000', Price_Type::FIXED ) ) );

		$this->assertApiError( 404, 'variation_not_found', $this->api( 'GET', '/products/' . $other->get_id() . '/variations/' . $ids['S'] ) );
	}
}
