<?php
/**
 * Attributes and terms API integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use WP_UnitTestCase;

final class AttributesApiTest extends WP_UnitTestCase {

	use ApiRequests;
	use ProductFactory;

	public function set_up(): void {
		parent::set_up();
		$this->act_as_member();
	}

	public function tear_down(): void {
		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			wc_delete_attribute( (int) $attribute->attribute_id );
		}
		parent::tear_down();
	}

	private function create_attribute( array $body ): array {
		$response = $this->api( 'POST', '/attributes', $body );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $this->data( $response );
	}

	private function create_term( int $attribute_id, string $name ): array {
		$response = $this->api( 'POST', '/attributes/' . $attribute_id . '/terms', array( 'name' => $name ) );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $this->data( $response );
	}

	/**
	 * Creates a draft product using a global attribute, through the API.
	 */
	private function create_product_with( int $attribute_id, array $term_ids, string $type = 'simple' ): int {
		$response = $this->api(
			'POST',
			'/products',
			array(
				'type'       => $type,
				'name'       => 'Chemise',
				'status'     => 'draft',
				'attributes' => array(
					array(
						'attribute_id' => $attribute_id,
						'term_ids'     => $term_ids,
						'variation'    => 'variable' === $type,
					),
				),
			)
		);
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $this->data( $response )['id'];
	}

	/*
	 * Attributes.
	 */

	public function test_attribute_is_created_with_defaults(): void {
		$response = $this->api( 'POST', '/attributes', array( 'name' => 'Couleur' ) );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame(
			array(
				'name'         => 'Couleur',
				'slug'         => 'couleur',
				'type'         => 'select',
				'order_by'     => 'menu_order',
				'has_archives' => false,
			),
			array_diff_key( $this->data( $response ), array( 'id' => true ) )
		);
		$this->assertArrayHasKey( 'Location', $response->get_headers() );
	}

	public function test_attribute_fields_are_validated(): void {
		$response = $this->api(
			'POST',
			'/attributes',
			array(
				'type'         => 'color',
				'order_by'     => 'price',
				'has_archives' => 'yes',
			)
		);

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertEqualsCanonicalizing( array( 'name', 'type', 'order_by', 'has_archives' ), array_keys( $response->get_data()['data']['errors'] ) );
	}

	public function test_slug_must_be_free_and_allowed(): void {
		$this->create_attribute( array( 'name' => 'Couleur' ) );

		$taken = $this->api( 'POST', '/attributes', array( 'name' => 'Couleur' ) );
		$this->assertApiError( 422, 'validation_error', $taken );
		$this->assertArrayHasKey( 'slug', $taken->get_data()['data']['errors'] );

		$reserved = $this->api(
			'POST',
			'/attributes',
			array(
				'name' => 'Type',
				'slug' => 'type',
			)
		);
		$this->assertApiError( 422, 'validation_error', $reserved );
		$this->assertArrayHasKey( 'slug', $reserved->get_data()['data']['errors'] );
	}

	public function test_list_is_ordered_by_name(): void {
		$this->create_attribute( array( 'name' => 'Taille' ) );
		$this->create_attribute( array( 'name' => 'Couleur' ) );

		$list = $this->api( 'GET', '/attributes' );

		$this->assertSame( array( 'Couleur', 'Taille' ), array_column( $this->data( $list ), 'name' ) );
		$this->assertSame( 2, $list->get_data()['meta']['total'] );
	}

	public function test_new_attribute_and_terms_are_usable_by_products_right_away(): void {
		$color = $this->create_attribute( array( 'name' => 'Couleur' ) );
		$blue  = $this->create_term( $color['id'], 'Bleu' );

		$product = $this->data( $this->api( 'GET', '/products/' . $this->create_product_with( $color['id'], array( $blue['id'] ) ) ) );

		$this->assertSame( $color['id'], $product['attributes'][0]['attribute_id'] );
		$this->assertSame( array( $blue['id'] ), $product['attributes'][0]['term_ids'] );
	}

	public function test_slug_change_is_followed_by_products(): void {
		$color      = $this->create_attribute( array( 'name' => 'Couleur' ) );
		$blue       = $this->create_term( $color['id'], 'Bleu' );
		$product_id = $this->create_product_with( $color['id'], array( $blue['id'] ) );

		$this->assertApiError( 428, 'precondition_required', $this->api( 'PATCH', '/attributes/' . $color['id'], array( 'slug' => 'teinte' ) ) );
		$this->assertApiError( 422, 'validation_error', $this->api_with_etag( 'PATCH', '/attributes/' . $color['id'], array( 'slug' => '' ) ) );

		$updated = $this->data(
			$this->api_with_etag(
				'PATCH',
				'/attributes/' . $color['id'],
				array(
					'slug'     => 'teinte',
					'order_by' => 'name',
				)
			)
		);
		$this->assertSame( 'teinte', $updated['slug'] );
		$this->assertSame( 'Couleur', $updated['name'] );
		$this->assertSame( 'name', $updated['order_by'] );

		$product = $this->data( $this->api( 'GET', '/products/' . $product_id ) );
		$this->assertSame( $color['id'], $product['attributes'][0]['attribute_id'] );
		$this->assertSame( array( $blue['id'] ), $product['attributes'][0]['term_ids'] );
	}

	public function test_slug_change_is_followed_by_variations(): void {
		$color = $this->create_attribute( array( 'name' => 'Couleur' ) );
		$blue  = $this->create_term( $color['id'], 'Bleu' );
		$id    = $this->create_product_with( $color['id'], array( $blue['id'] ), 'variable' );
		$route = '/products/' . $id . '/variations';
		$this->api(
			'POST',
			$route,
			array(
				'attributes' => array(
					array(
						'attribute_id' => $color['id'],
						'term_id'      => $blue['id'],
					),
				),
				'price_type' => 'on_request',
			)
		);

		$this->api_with_etag( 'PATCH', '/attributes/' . $color['id'], array( 'slug' => 'teinte' ) );

		$variation = $this->data( $this->api( 'GET', $route ) )[0];
		$this->assertSame(
			array(
				array(
					'attribute_id' => $color['id'],
					'term_id'      => $blue['id'],
				),
			),
			$variation['attributes']
		);
		$this->assertTrue( $variation['is_valid'] );
	}

	public function test_used_attribute_cannot_be_deleted(): void {
		$color      = $this->create_attribute( array( 'name' => 'Couleur' ) );
		$blue       = $this->create_term( $color['id'], 'Bleu' );
		$product_id = $this->create_product_with( $color['id'], array( $blue['id'] ) );

		$this->assertApiError( 409, 'attribute_in_use', $this->api_with_etag( 'DELETE', '/attributes/' . $color['id'] ) );

		wc_get_product( $product_id )->delete( false );

		$this->assertSame( 204, $this->api_with_etag( 'DELETE', '/attributes/' . $color['id'] )->get_status(), 'Products in the trash do not count.' );
		$this->assertApiError( 404, 'attribute_not_found', $this->api( 'GET', '/attributes/' . $color['id'] ) );
	}

	public function test_attribute_used_only_by_a_variation_cannot_be_deleted(): void {
		$color = $this->create_attribute( array( 'name' => 'Couleur' ) );
		$blue  = $this->create_term( $color['id'], 'Bleu' );
		$id    = $this->create_product_with( $color['id'], array( $blue['id'] ), 'variable' );
		$this->api(
			'POST',
			'/products/' . $id . '/variations',
			array(
				'attributes' => array(
					array(
						'attribute_id' => $color['id'],
						'term_id'      => $blue['id'],
					),
				),
				'price_type' => 'on_request',
			)
		);

		// The product no longer offers the attribute, but its variation still refers to it.
		wp_delete_object_term_relationships( $id, 'pa_couleur' );

		$this->assertApiError( 409, 'attribute_in_use', $this->api_with_etag( 'DELETE', '/attributes/' . $color['id'] ) );
	}

	/*
	 * Terms.
	 */

	public function test_terms_are_created_listed_and_renamed_without_changing_their_slug(): void {
		$color = $this->create_attribute( array( 'name' => 'Couleur' ) );
		$this->create_term( $color['id'], 'Rouge' );
		$blue = $this->create_term( $color['id'], 'Bleu ciel' );

		$this->assertSame( 'bleu-ciel', $blue['slug'] );

		$duplicate = $this->api( 'POST', '/attributes/' . $color['id'] . '/terms', array( 'name' => 'Rouge' ) );
		$this->assertApiError( 422, 'validation_error', $duplicate );
		$this->assertArrayHasKey( 'name', $duplicate->get_data()['data']['errors'] );

		$list = $this->api( 'GET', '/attributes/' . $color['id'] . '/terms' );
		$this->assertSame( array( 'Bleu ciel', 'Rouge' ), array_column( $this->data( $list ), 'name' ) );
		$this->assertSame( array( 'Rouge' ), array_column( $this->data( $this->api( 'GET', '/attributes/' . $color['id'] . '/terms', array( 'search' => 'rou' ) ) ), 'name' ) );

		$route = '/attributes/' . $color['id'] . '/terms/' . $blue['id'];
		$this->assertApiError( 428, 'precondition_required', $this->api( 'PATCH', $route, array( 'name' => 'Bleu' ) ) );

		$renamed = $this->data( $this->api_with_etag( 'PATCH', $route, array( 'name' => 'Bleu' ) ) );
		$this->assertSame( 'Bleu', $renamed['name'] );
		$this->assertSame( 'bleu-ciel', $renamed['slug'], 'Variations refer to the slug.' );

		$this->assertApiError( 422, 'validation_error', $this->api_with_etag( 'PATCH', $route, array( 'name' => 'Rouge' ) ) );
	}

	public function test_terms_belong_to_their_attribute(): void {
		$color = $this->create_attribute( array( 'name' => 'Couleur' ) );
		$size  = $this->create_attribute( array( 'name' => 'Taille' ) );
		$blue  = $this->create_term( $color['id'], 'Bleu' );

		$this->assertApiError( 404, 'term_not_found', $this->api( 'GET', '/attributes/' . $size['id'] . '/terms/' . $blue['id'] ) );
		$this->assertApiError( 404, 'attribute_not_found', $this->api( 'GET', '/attributes/999999/terms' ) );
		$this->assertApiError( 404, 'attribute_not_found', $this->api( 'POST', '/attributes/999999/terms', array( 'name' => 'X' ) ) );
	}

	public function test_used_term_cannot_be_deleted(): void {
		$color = $this->create_attribute( array( 'name' => 'Couleur' ) );
		$blue  = $this->create_term( $color['id'], 'Bleu' );
		$red   = $this->create_term( $color['id'], 'Rouge' );
		$this->create_product_with( $color['id'], array( $blue['id'] ) );

		$this->assertApiError( 409, 'term_in_use', $this->api_with_etag( 'DELETE', '/attributes/' . $color['id'] . '/terms/' . $blue['id'] ) );

		$this->assertSame( 204, $this->api_with_etag( 'DELETE', '/attributes/' . $color['id'] . '/terms/' . $red['id'] )->get_status() );
		$this->assertApiError( 404, 'term_not_found', $this->api( 'GET', '/attributes/' . $color['id'] . '/terms/' . $red['id'] ) );
	}
}
