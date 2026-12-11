<?php
/**
 * Products API integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Catalog\Price_Type;
use MadaCommerce\Permissions\Roles;
use WP_UnitTestCase;

final class ProductsApiTest extends WP_UnitTestCase {

	use ApiRequests;
	use ProductFactory;

	public function set_up(): void {
		parent::set_up();
		$this->act_as_member();
	}

	private function create( array $body ): array {
		$response = $this->api( 'POST', '/products', $body );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $this->data( $response );
	}

	/*
	 * Access.
	 */

	public function test_authentication_is_required(): void {
		wp_set_current_user( 0 );

		$this->assertApiError( 401, 'authentication_failed', $this->api( 'GET', '/products' ) );
	}

	public function test_wordpress_administrator_without_business_role_is_refused(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertApiError( 403, 'forbidden', $this->api( 'GET', '/products' ) );
	}

	public function test_inactive_member_is_refused(): void {
		$this->act_as_member( Roles::COLLABORATOR, Roles::STATUS_INACTIVE );

		$this->assertApiError( 403, 'account_disabled', $this->api( 'GET', '/products' ) );
	}

	public function test_owner_and_collaborator_manage_the_catalogue(): void {
		$this->assertSame( 200, $this->api( 'GET', '/products' )->get_status() );

		$this->act_as_member( Roles::OWNER );
		$this->assertSame( 200, $this->api( 'GET', '/products' )->get_status() );
	}

	public function test_wrong_configuration_blocks_the_catalogue_but_not_the_status(): void {
		update_option( 'woocommerce_currency', 'EUR' );

		$response = $this->api( 'GET', '/products' );

		$this->assertApiError( 503, 'configuration_error', $response );
		$this->assertContains( 'currency_mga', $response->get_data()['data']['checks'] );

		$status = $this->api( 'GET', '/system/status' );
		$this->assertSame( 200, $status->get_status() );
		$this->assertFalse( $this->data( $status )['catalog_available'] );
		$this->assertSame( 'EUR', get_option( 'woocommerce_currency' ), 'The configuration is never corrected automatically.' );
	}

	/*
	 * Creation.
	 */

	public function test_simple_product_is_published_by_default(): void {
		$response = $this->api(
			'POST',
			'/products',
			array(
				'type'              => 'simple',
				'name'              => 'Chemise homme',
				'short_description' => 'Chemise en coton',
				'sku'               => 'CHM-001',
				'price_type'        => 'fixed',
				'regular_price'     => '12500',
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$product = $this->data( $response );

		$this->assertSame( 'simple', $product['type'] );
		$this->assertSame( 'publish', $product['status'] );
		$this->assertSame( 'Chemise homme', $product['name'] );
		$this->assertSame( 'CHM-001', $product['sku'] );
		$this->assertSame( 'fixed', $product['price_type'] );
		$this->assertSame( '12500', $product['regular_price'] );
		$this->assertTrue( $product['compatibility']['is_compatible'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $product['date_created'] );
		$this->assertStringEndsWith( '/madacommerce/v1/products/' . $product['id'], $response->get_headers()['Location'] );
		$this->assertArrayHasKey( 'ETag', $response->get_headers() );
		$this->assertSame( 'fixed', get_post_meta( $product['id'], Price_Type::META_KEY, true ) );
	}

	public function test_product_on_request_is_published_without_price(): void {
		$product = $this->create(
			array(
				'type'          => 'simple',
				'name'          => 'Sac en raphia',
				'status'        => 'publish',
				'price_type'    => 'on_request',
				'regular_price' => null,
			)
		);

		$this->assertSame( 'publish', $product['status'] );
		$this->assertSame( 'on_request', $product['price_type'] );
		$this->assertNull( $product['regular_price'] );
	}

	public function test_required_fields_and_supported_types(): void {
		$response = $this->api( 'POST', '/products', array( 'type' => 'grouped' ) );

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertArrayHasKey( 'type', $response->get_data()['data']['errors'] );
		$this->assertArrayHasKey( 'name', $response->get_data()['data']['errors'] );
	}

	/**
	 * @dataProvider invalid_prices
	 */
	public function test_invalid_mga_prices_are_rejected( $price ): void {
		$response = $this->api(
			'POST',
			'/products',
			array(
				'type'          => 'simple',
				'name'          => 'Huile',
				'price_type'    => 'fixed',
				'regular_price' => $price,
			)
		);

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertArrayHasKey( 'regular_price', $response->get_data()['data']['errors'] );
	}

	public static function invalid_prices(): array {
		return array(
			'decimals' => array( '12500.50' ),
			'zero'     => array( '0' ),
			'negative' => array( '-100' ),
			'float'    => array( 12.5 ),
			'missing'  => array( null ),
		);
	}

	public function test_price_on_request_must_not_carry_a_price(): void {
		$response = $this->api(
			'POST',
			'/products',
			array(
				'type'          => 'simple',
				'name'          => 'Huile',
				'price_type'    => 'on_request',
				'regular_price' => '12500',
			)
		);

		$this->assertApiError( 422, 'validation_error', $response );
	}

	public function test_product_can_be_created_as_a_draft(): void {
		$product = $this->data(
			$this->api(
				'POST',
				'/products',
				array(
					'type'          => 'simple',
					'name'          => 'Chemise homme',
					'status'        => 'draft',
					'price_type'    => 'fixed',
					'regular_price' => '12500',
				)
			)
		);

		$this->assertSame( 'draft', $product['status'] );
	}

	public function test_variable_product_has_no_price_and_cannot_be_published_without_variation(): void {
		$priced = $this->api(
			'POST',
			'/products',
			array(
				'type'          => 'variable',
				'name'          => 'Chemise',
				'regular_price' => '12500',
			)
		);
		$this->assertApiError( 422, 'validation_error', $priced );

		$published = $this->api(
			'POST',
			'/products',
			array(
				'type'   => 'variable',
				'name'   => 'Chemise',
				'status' => 'publish',
			)
		);
		$this->assertApiError( 422, 'variation_required', $published );
	}

	public function test_duplicate_sku_is_a_validation_error(): void {
		$this->create(
			array(
				'type' => 'simple',
				'name' => 'A',
				'sku'  => 'DUP-1',
			)
		);

		$response = $this->api(
			'POST',
			'/products',
			array(
				'type' => 'simple',
				'name' => 'B',
				'sku'  => 'DUP-1',
			)
		);

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertArrayHasKey( 'sku', $response->get_data()['data']['errors'] );
	}

	public function test_sku_taken_by_a_concurrent_creation_is_a_validation_error(): void {
		// WooCommerce locks the SKU on REST requests only. Another request takes it between the insertion
		// of the product and its lock.
		$uri                    = $_SERVER['REQUEST_URI'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$_SERVER['REQUEST_URI'] = '/wp-json/madacommerce/v1/products';
		add_filter( 'wc_product_pre_lock_on_sku', '__return_false' );
		$count  = static fn(): int => (int) wp_count_posts( 'product' )->draft + (int) wp_count_posts( 'product' )->publish;
		$before = $count();

		$response = $this->api(
			'POST',
			'/products',
			array(
				'type' => 'simple',
				'name' => 'B',
				'sku'  => 'RACE-1',
			)
		);

		remove_filter( 'wc_product_pre_lock_on_sku', '__return_false' );
		if ( null === $uri ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $uri;
		}

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertArrayHasKey( 'sku', $response->get_data()['data']['errors'] );
		wp_cache_delete( _count_posts_cache_key( 'product' ), 'counts' );
		$this->assertSame( $before, $count() );
	}

	public function test_malformed_body_is_an_invalid_request(): void {
		$request = new \WP_REST_Request( 'POST', '/madacommerce/v1/products' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( '{"type": "simple",' );

		$this->assertApiError( 400, 'invalid_request', rest_ensure_response( rest_get_server()->dispatch( $request ) ) );
	}

	public function test_categories_images_and_attributes(): void {
		$category                  = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$image                     = $this->create_shop_image();
		list( $color_id, $colors ) = $this->create_global_attribute( 'Couleur', array( 'Bleu', 'Rouge' ) );

		$product = $this->create(
			array(
				'type'         => 'simple',
				'name'         => 'Chemise',
				'image_id'     => $image,
				'gallery_ids'  => array( $image ),
				'category_ids' => array( $category ),
				'attributes'   => array(
					array(
						'attribute_id' => $color_id,
						'term_ids'     => array( $colors['Bleu'] ),
					),
					array(
						'name'    => 'Matière',
						'options' => array( 'Coton', 'Lin' ),
						'visible' => false,
					),
				),
			)
		);

		$this->assertSame( $image, $product['image_id'] );
		$this->assertSame( array( $image ), $product['gallery_ids'] );
		$this->assertSame( array( $category ), $product['category_ids'] );
		$this->assertSame(
			array(
				array(
					'attribute_id' => $color_id,
					'name'         => 'Couleur',
					'term_ids'     => array( $colors['Bleu'] ),
					'visible'      => true,
					'variation'    => false,
				),
				array(
					'name'      => 'Matière',
					'options'   => array( 'Coton', 'Lin' ),
					'visible'   => false,
					'variation' => false,
				),
			),
			$product['attributes']
		);
	}

	public function test_invalid_references_are_rejected(): void {
		list( $color_id ) = $this->create_global_attribute( 'Taille', array( 'S' ) );

		$response = $this->api(
			'POST',
			'/products',
			array(
				'type'         => 'simple',
				'name'         => 'Chemise',
				'image_id'     => 999999,
				'category_ids' => array( 999999 ),
				'attributes'   => array(
					array(
						'attribute_id' => $color_id,
						'term_ids'     => array( 999999 ),
					),
					array(
						'name'      => 'Matière',
						'options'   => array( 'Coton' ),
						'variation' => true,
					),
				),
			)
		);

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertEqualsCanonicalizing(
			array( 'image_id', 'category_ids.0', 'attributes.0.term_ids.0', 'attributes.1.variation' ),
			array_keys( $response->get_data()['data']['errors'] )
		);
	}

	public function test_images_of_the_site_outside_the_catalogue_cannot_be_used(): void {
		$site_image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		$response = $this->api(
			'POST',
			'/products',
			array(
				'type'     => 'simple',
				'name'     => 'Chemise',
				'image_id' => $site_image,
			)
		);

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertArrayHasKey( 'image_id', $response->get_data()['data']['errors'] );
	}

	/*
	 * Reading.
	 */

	public function test_missing_and_trashed_products_are_not_found(): void {
		$this->assertApiError( 404, 'product_not_found', $this->api( 'GET', '/products/999999' ) );

		$product = $this->create_simple( '15000' );
		$product->delete( false );

		$this->assertApiError( 404, 'product_not_found', $this->api( 'GET', '/products/' . $product->get_id() ) );
	}

	public function test_product_changed_in_woocommerce_is_reported(): void {
		$product = $this->create_simple( '15000', Price_Type::FIXED, array( 'sale_price' => '12000' ) );

		$read = $this->data( $this->api( 'GET', '/products/' . $product->get_id() ) );
		$this->assertFalse( $read['compatibility']['is_compatible'] );
		$this->assertSame( array( 'sale_price_not_supported' ), $read['compatibility']['reasons'] );

		$response = $this->api_with_etag( 'PATCH', '/products/' . $product->get_id(), array( 'name' => 'New name' ) );
		$this->assertApiError( 422, 'product_incompatible', $response );
		$this->assertSame( array( 'sale_price_not_supported' ), $response->get_data()['data']['reasons'] );
	}

	public function test_product_created_in_woocommerce_gets_its_mode_written_on_next_save(): void {
		$product = $this->create_simple( '15000', null );

		$read = $this->data( $this->api( 'GET', '/products/' . $product->get_id() ) );
		$this->assertSame( 'fixed', $read['price_type'] );
		$this->assertSame( '', get_post_meta( $product->get_id(), Price_Type::META_KEY, true ), 'Reading never writes.' );

		$this->api_with_etag( 'PATCH', '/products/' . $product->get_id(), array( 'regular_price' => '16000' ) );
		$this->assertSame( 'fixed', get_post_meta( $product->get_id(), Price_Type::META_KEY, true ) );
	}

	/*
	 * Updates.
	 */

	public function test_update_requires_the_current_etag(): void {
		$product = $this->create(
			array(
				'type' => 'simple',
				'name' => 'Huile',
			)
		);
		$route   = '/products/' . $product['id'];

		$this->assertApiError( 428, 'precondition_required', $this->api( 'PATCH', $route, array( 'name' => 'Huile de coco' ) ) );
		$this->assertApiError( 412, 'precondition_failed', $this->api( 'PATCH', $route, array( 'name' => 'Huile de coco' ), array( 'If-Match' => '"stale"' ) ) );

		$etag     = $this->api( 'GET', $route )->get_headers()['ETag'];
		$response = $this->api( 'PATCH', $route, array( 'name' => 'Huile de coco' ), array( 'If-Match' => $etag ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Huile de coco', $this->data( $response )['name'] );
		$this->assertNotSame( $etag, $response->get_headers()['ETag'] );
		$this->assertApiError( 412, 'precondition_failed', $this->api( 'PATCH', $route, array( 'name' => 'Again' ), array( 'If-Match' => $etag ) ) );
	}

	public function test_partial_update_keeps_absent_fields(): void {
		$product = $this->create(
			array(
				'type'              => 'simple',
				'name'              => 'Huile',
				'short_description' => 'Un litre',
				'regular_price'     => '8000',
			)
		);

		$updated = $this->data( $this->api_with_etag( 'PATCH', '/products/' . $product['id'], array( 'name' => 'Huile de coco' ) ) );

		$this->assertSame( 'Un litre', $updated['short_description'] );
		$this->assertSame( '8000', $updated['regular_price'] );
		$this->assertSame( 'fixed', $updated['price_type'] );
	}

	public function test_type_cannot_change(): void {
		$product = $this->create(
			array(
				'type' => 'simple',
				'name' => 'Huile',
			)
		);

		$this->assertApiError( 422, 'product_type_immutable', $this->api_with_etag( 'PATCH', '/products/' . $product['id'], array( 'type' => 'variable' ) ) );
	}

	public function test_switching_to_on_request_removes_the_price(): void {
		$product = $this->create(
			array(
				'type'          => 'simple',
				'name'          => 'Huile',
				'regular_price' => '8000',
			)
		);

		$updated = $this->data( $this->api_with_etag( 'PATCH', '/products/' . $product['id'], array( 'price_type' => 'on_request' ) ) );

		$this->assertSame( 'on_request', $updated['price_type'] );
		$this->assertNull( $updated['regular_price'] );
		$this->assertSame( '', wc_get_product( $product['id'] )->get_regular_price( 'edit' ) );
	}

	public function test_switching_to_fixed_requires_a_price(): void {
		$product = $this->create(
			array(
				'type' => 'simple',
				'name' => 'Huile',
			)
		);

		$response = $this->api_with_etag( 'PATCH', '/products/' . $product['id'], array( 'price_type' => 'fixed' ) );

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertArrayHasKey( 'regular_price', $response->get_data()['data']['errors'] );
	}

	public function test_list_fields_are_replaced_and_emptied(): void {
		$first   = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$second  = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$product = $this->create(
			array(
				'type'         => 'simple',
				'name'         => 'Huile',
				'category_ids' => array( $first ),
			)
		);
		$route   = '/products/' . $product['id'];

		$this->assertSame( array( $second ), $this->data( $this->api_with_etag( 'PATCH', $route, array( 'category_ids' => array( $second ) ) ) )['category_ids'] );
		$this->assertSame( array(), $this->data( $this->api_with_etag( 'PATCH', $route, array( 'category_ids' => array() ) ) )['category_ids'] );
	}

	public function test_empty_category_list_falls_back_to_the_woocommerce_default_category(): void {
		$default = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$other   = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		update_option( 'default_product_cat', $default );

		$product = $this->create(
			array(
				'type'         => 'simple',
				'name'         => 'Huile',
				'category_ids' => array( $other ),
			)
		);

		$updated = $this->data( $this->api_with_etag( 'PATCH', '/products/' . $product['id'], array( 'category_ids' => array() ) ) );

		$this->assertSame( array( $default ), $updated['category_ids'], 'WooCommerce always keeps a product in a category.' );
	}

	/*
	 * Deletion.
	 */

	public function test_delete_moves_the_product_to_the_trash(): void {
		$image   = $this->create_shop_image();
		$product = $this->create(
			array(
				'type'     => 'simple',
				'name'     => 'Huile',
				'image_id' => $image,
			)
		);

		$this->assertApiError( 428, 'precondition_required', $this->api( 'DELETE', '/products/' . $product['id'] ) );

		$response = $this->api_with_etag( 'DELETE', '/products/' . $product['id'] );

		$this->assertSame( 204, $response->get_status() );
		$this->assertNull( $response->get_data() );
		$this->assertSame( 'trash', get_post_status( $product['id'] ) );
		$this->assertSame( 'attachment', get_post_type( $image ), 'Images are never deleted with the product.' );
	}

	/*
	 * Listing.
	 */

	public function test_list_paginates_and_filters(): void {
		$category = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );

		$fixed            = $this->create_simple( '15000' );
		$on_request       = $this->create_simple( '', Price_Type::ON_REQUEST, array( 'status' => 'draft' ) );
		$deduced          = $this->create_simple( '9000', null, array( 'category_ids' => array( $category ) ) );
		list( $variable ) = $this->create_variable( array( 'S' => array( '30000', Price_Type::FIXED ) ) );
		$this->create_simple( '5000', Price_Type::FIXED, array( 'status' => 'private' ) );

		$all = $this->api( 'GET', '/products', array( 'per_page' => 2 ) );
		$this->assertSame(
			array(
				'total'       => 4,
				'total_pages' => 2,
				'page'        => 1,
				'per_page'    => 2,
			),
			$all->get_data()['meta'],
			'Private products are not listed.'
		);

		$ids = fn( array $query ): array => array_column( $this->data( $this->api( 'GET', '/products', $query ) ), 'id' );

		$this->assertEqualsCanonicalizing( array( $fixed->get_id(), $deduced->get_id() ), $ids( array( 'price_type' => 'fixed' ) ) );
		$this->assertSame( array( $on_request->get_id() ), $ids( array( 'price_type' => 'on_request' ) ) );
		$this->assertSame( array( $on_request->get_id() ), $ids( array( 'status' => 'draft' ) ) );
		$this->assertSame( array( $variable->get_id() ), $ids( array( 'type' => 'variable' ) ) );
		$this->assertSame( array( $deduced->get_id() ), $ids( array( 'category' => (string) $category ) ) );
		$this->assertSame(
			array( $fixed->get_id(), $on_request->get_id(), $deduced->get_id(), $variable->get_id() ),
			$ids(
				array(
					'orderby' => 'id',
					'order'   => 'asc',
				)
			)
		);
	}

	public function test_search_covers_name_and_variation_sku(): void {
		$oil                        = $this->create_simple( '15000', Price_Type::FIXED, array( 'name' => 'Huile de coco' ) );
		list( $shirt, $variations ) = $this->create_variable( array( 'S' => array( '30000', Price_Type::FIXED ) ) );
		$variation                  = wc_get_product( $variations['S'] );
		$variation->set_sku( 'CHM-XL-42' );
		$variation->save();

		$ids = fn( string $search ): array => array_column( $this->data( $this->api( 'GET', '/products', array( 'search' => $search ) ) ), 'id' );

		$this->assertSame( array( $oil->get_id() ), $ids( 'coco' ) );
		$this->assertSame( array( $shirt->get_id() ), $ids( 'CHM-XL' ), 'A variation SKU finds its parent product.' );
		$this->assertSame( array(), $ids( 'nothing-matches' ) );
	}

	public function test_invalid_list_parameters_are_rejected(): void {
		$response = $this->api(
			'GET',
			'/products',
			array(
				'per_page' => '500',
				'status'   => 'private',
				'orderby'  => 'price',
			)
		);

		$this->assertApiError( 400, 'invalid_request', $response );
		$this->assertEqualsCanonicalizing( array( 'per_page', 'status', 'orderby' ), array_keys( $response->get_data()['data']['errors'] ) );
	}
}
