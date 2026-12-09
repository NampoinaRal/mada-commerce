<?php
/**
 * Categories API integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use WP_UnitTestCase;

final class CategoriesApiTest extends WP_UnitTestCase {

	use ApiRequests;
	use ProductFactory;

	public function set_up(): void {
		parent::set_up();
		$this->act_as_member();
	}

	private function create( array $body ): array {
		$response = $this->api( 'POST', '/categories', $body );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $this->data( $response );
	}

	public function test_category_is_created_with_parent_and_image(): void {
		$image  = $this->create_shop_image();
		$parent = $this->create( array( 'name' => 'Vêtements' ) );

		$response = $this->api(
			'POST',
			'/categories',
			array(
				'name'        => 'Chemises & polos',
				'description' => 'Pour homme',
				'parent'      => $parent['id'],
				'image_id'    => $image,
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$category = $this->data( $response );
		$this->assertSame( 'Chemises & polos', $category['name'] );
		$this->assertSame( 'chemises-polos', $category['slug'] );
		$this->assertSame( 'Pour homme', $category['description'] );
		$this->assertSame( $parent['id'], $category['parent'] );
		$this->assertSame( $image, $category['image_id'] );
		$this->assertSame( 0, $category['product_count'] );
		$this->assertNull( $parent['parent'] );
		$this->assertStringEndsWith( '/madacommerce/v1/categories/' . $category['id'], $response->get_headers()['Location'] );
		$this->assertSame( $image, (int) get_term_meta( $category['id'], 'thumbnail_id', true ), 'The image is stored where WooCommerce reads it.' );
	}

	public function test_names_are_required_and_unique_per_level(): void {
		$this->assertApiError( 422, 'validation_error', $this->api( 'POST', '/categories', array( 'description' => 'x' ) ) );

		$clothes = $this->create( array( 'name' => 'Vêtements' ) );
		$this->create( array( 'name' => 'Homme' ) );

		$duplicate = $this->api( 'POST', '/categories', array( 'name' => 'Homme' ) );
		$this->assertApiError( 422, 'validation_error', $duplicate );
		$this->assertArrayHasKey( 'name', $duplicate->get_data()['data']['errors'] );

		$this->create(
			array(
				'name'   => 'Homme',
				'parent' => $clothes['id'],
			)
		);
	}

	public function test_invalid_references_are_rejected(): void {
		$site_image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		$response = $this->api(
			'POST',
			'/categories',
			array(
				'name'     => 'Homme',
				'parent'   => 999999,
				'image_id' => $site_image,
			)
		);

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertEqualsCanonicalizing( array( 'parent', 'image_id' ), array_keys( $response->get_data()['data']['errors'] ) );
	}

	public function test_a_category_cannot_move_under_itself_or_its_descendants(): void {
		$top   = $this->create( array( 'name' => 'Vêtements' ) );
		$child = $this->create(
			array(
				'name'   => 'Homme',
				'parent' => $top['id'],
			)
		);
		$route = '/categories/' . $top['id'];

		$this->assertApiError( 422, 'validation_error', $this->api_with_etag( 'PATCH', $route, array( 'parent' => $top['id'] ) ) );
		$this->assertApiError( 422, 'validation_error', $this->api_with_etag( 'PATCH', $route, array( 'parent' => $child['id'] ) ) );
	}

	public function test_update_requires_the_etag_and_keeps_absent_fields(): void {
		$image    = $this->create_shop_image();
		$top      = $this->create( array( 'name' => 'Vêtements' ) );
		$category = $this->create(
			array(
				'name'        => 'Homme',
				'description' => 'Pour homme',
				'parent'      => $top['id'],
				'image_id'    => $image,
			)
		);
		$route    = '/categories/' . $category['id'];

		$this->assertApiError( 428, 'precondition_required', $this->api( 'PATCH', $route, array( 'name' => 'Hommes' ) ) );
		$this->assertApiError( 412, 'precondition_failed', $this->api( 'PATCH', $route, array( 'name' => 'Hommes' ), array( 'If-Match' => '"stale"' ) ) );

		$updated = $this->data( $this->api_with_etag( 'PATCH', $route, array( 'name' => 'Hommes' ) ) );
		$this->assertSame( 'Hommes', $updated['name'] );
		$this->assertSame( 'homme', $updated['slug'], 'The slug does not follow the name.' );
		$this->assertSame( 'Pour homme', $updated['description'] );
		$this->assertSame( $top['id'], $updated['parent'] );

		$updated = $this->data(
			$this->api_with_etag(
				'PATCH',
				$route,
				array(
					'parent'   => null,
					'image_id' => null,
				)
			)
		);
		$this->assertNull( $updated['parent'] );
		$this->assertNull( $updated['image_id'] );
	}

	public function test_list_paginates_and_filters(): void {
		$clothes = $this->create( array( 'name' => 'Vêtements' ) );
		$this->create( array( 'name' => 'Alimentation' ) );
		$men = $this->create(
			array(
				'name'   => 'Homme',
				'parent' => $clothes['id'],
			)
		);

		$names = fn( array $query ): array => array_column( $this->data( $this->api( 'GET', '/categories', $query ) ), 'name' );

		$this->assertSame( array( 'Homme' ), $names( array( 'parent' => (string) $clothes['id'] ) ) );
		$this->assertNotContains( 'Homme', $names( array( 'parent' => '0' ) ) );
		$this->assertSame( array( 'Alimentation' ), $names( array( 'search' => 'aliment' ) ) );

		$page = $this->api(
			'GET',
			'/categories',
			array(
				'per_page' => '1',
				'page'     => '2',
				'search'   => 'e',
			)
		);
		$this->assertSame( 1, count( $this->data( $page ) ) );
		$this->assertSame( 2, $page->get_data()['meta']['page'] );

		$this->assertApiError( 400, 'invalid_request', $this->api( 'GET', '/categories', array( 'parent' => 'abc' ) ) );
		$this->assertSame( $men['id'], $this->data( $this->api( 'GET', '/categories/' . $men['id'] ) )['id'] );
	}

	public function test_categories_with_products_or_sub_categories_cannot_be_deleted(): void {
		$top   = $this->create( array( 'name' => 'Vêtements' ) );
		$child = $this->create(
			array(
				'name'   => 'Homme',
				'parent' => $top['id'],
			)
		);
		$this->create_simple(
			'15000',
			null,
			array(
				'status'       => 'draft',
				'category_ids' => array( $child['id'] ),
			)
		);

		$read = $this->data( $this->api( 'GET', '/categories/' . $child['id'] ) );
		$this->assertSame( 1, $read['product_count'], 'Draft products count.' );

		$this->assertApiError( 409, 'category_not_empty', $this->api_with_etag( 'DELETE', '/categories/' . $child['id'] ) );
		$this->assertApiError( 409, 'category_not_empty', $this->api_with_etag( 'DELETE', '/categories/' . $top['id'] ) );
	}

	public function test_products_in_the_trash_do_not_block_deletion(): void {
		$category = $this->create( array( 'name' => 'Homme' ) );
		$product  = $this->create_simple( '15000', null, array( 'category_ids' => array( $category['id'] ) ) );
		$product->delete( false );

		$this->assertApiError( 428, 'precondition_required', $this->api( 'DELETE', '/categories/' . $category['id'] ) );
		$this->assertSame( 204, $this->api_with_etag( 'DELETE', '/categories/' . $category['id'] )->get_status() );
		$this->assertApiError( 404, 'category_not_found', $this->api( 'GET', '/categories/' . $category['id'] ) );
	}

	public function test_default_category_is_protected(): void {
		$default = $this->create( array( 'name' => 'Non classé' ) );
		update_option( 'default_product_cat', $default['id'] );

		$this->assertApiError( 409, 'default_category_protected', $this->api_with_etag( 'DELETE', '/categories/' . $default['id'] ) );
	}

	public function test_access_rules_apply(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertApiError( 403, 'forbidden', $this->api( 'GET', '/categories' ) );
	}
}
