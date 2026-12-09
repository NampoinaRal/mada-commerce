<?php
/**
 * REST request helpers for integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use MadaCommerce\WooCommerce\WooCommerce_Media_Store;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Sends requests to the `madacommerce/v1` API as a given user.
 */
trait ApiRequests {

	/**
	 * Logs in a new shop member.
	 */
	private function act_as_member( string $role = Roles::COLLABORATOR, string $status = Roles::STATUS_ACTIVE ): int {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		Plugin::instance()->members()->save( $user_id, $role, $status );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Sends a request.
	 *
	 * @param string     $method  HTTP method.
	 * @param string     $route   Route, without the namespace (for example `/products`).
	 * @param array|null $body    JSON body (POST, PATCH) or query parameters (GET).
	 * @param array      $headers Extra headers.
	 */
	private function api( string $method, string $route, ?array $body = null, array $headers = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/madacommerce/v1' . $route );

		if ( null !== $body && 'GET' === $method ) {
			$request->set_query_params( $body );
		} elseif ( null !== $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}

		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}

		return rest_ensure_response( rest_get_server()->dispatch( $request ) );
	}

	/**
	 * Sends a PATCH or DELETE with the current ETag of the resource, read from `$etag_route` when the change has its
	 * own route (for example `/users/{id}/role`).
	 */
	private function api_with_etag( string $method, string $route, ?array $body = null, ?string $etag_route = null ): WP_REST_Response {
		$etag = $this->api( 'GET', $etag_route ?? $route )->get_headers()['ETag'];

		return $this->api( $method, $route, $body, array( 'If-Match' => $etag ) );
	}

	/**
	 * Data of a response, or its error data.
	 */
	private function data( WP_REST_Response $response ): array {
		$body = $response->get_data();

		return $response->is_error() ? $body : ( $body['data'] ?? array() );
	}

	/**
	 * Asserts an error response.
	 */
	private function assertApiError( int $status, string $code, WP_REST_Response $response ): void {
		$this->assertSame( $status, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( $code, $response->get_data()['code'] ?? null, wp_json_encode( $response->get_data() ) );
	}

	/**
	 * Creates an image as if it had been uploaded through MadaCommerce.
	 */
	private function create_shop_image(): int {
		$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $id, WooCommerce_Media_Store::ORIGIN_META, WooCommerce_Media_Store::ORIGIN_VALUE );

		return $id;
	}

	/**
	 * Creates a global attribute with terms.
	 *
	 * @return array{0: int, 1: array<string, int>} Attribute ID, and term IDs keyed by term name.
	 */
	private function create_global_attribute( string $name, array $terms ): array {
		$slug = sanitize_title( $name );

		// Taxonomies stay registered between tests, and WooCommerce refuses a slug whose taxonomy exists.
		unregister_taxonomy( 'pa_' . $slug );

		$attribute_id = wc_create_attribute(
			array(
				'name' => $name,
				'slug' => $slug,
			)
		);
		register_taxonomy( 'pa_' . $slug, array( 'product' ) );

		$ids = array();
		foreach ( $terms as $term ) {
			$ids[ $term ] = wp_insert_term( $term, 'pa_' . $slug )['term_id'];
		}

		return array( $attribute_id, $ids );
	}
}
