<?php
/**
 * Variations REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Catalog\Product_Service;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Member_Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/products/{id}/variations` and `/products/{id}/variations/{variation_id}`.
 *
 * @since 0.1.0
 */
final class Variations_Controller extends Controller {

	/**
	 * Product service.
	 *
	 * @var Product_Service
	 */
	private Product_Service $products;

	/**
	 * Constructor.
	 *
	 * @param Product_Service   $products      Product service.
	 * @param Member_Repository $members       Member repository.
	 * @param System_Status     $system_status Configuration diagnostic.
	 */
	public function __construct( Product_Service $products, Member_Repository $members, System_Status $system_status ) {
		parent::__construct( $members, $system_status );
		$this->products = $products;
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/products/(?P<id>\d+)/variations',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => array( $this, 'can_manage_catalog' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'can_manage_catalog' ),
				),
				'schema' => array( Schemas::class, 'variation' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/products/(?P<id>\d+)/variations/(?P<variation_id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'can_manage_catalog' ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'can_manage_catalog' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'can_manage_catalog' ),
				),
				'schema' => array( Schemas::class, 'variation' ),
			)
		);
	}

	/**
	 * GET /products/{id}/variations.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_items( WP_REST_Request $request ) {
		$errors                  = array();
		list( $page, $per_page ) = self::pagination( $request, $errors );

		if ( array() !== $errors ) {
			return self::invalid_request( $errors );
		}

		try {
			$variations = $this->products->list_variations( (int) $request['id'] );
		} catch ( Business_Error $error ) {
			return self::error( $error );
		}

		return self::collection( array_slice( $variations, ( $page - 1 ) * $per_page, $per_page ), count( $variations ), $page, $per_page );
	}

	/**
	 * POST /products/{id}/variations.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		try {
			$product_id = (int) $request['id'];
			$variation  = $this->products->create_variation( $product_id, $body );
		} catch ( Business_Error $error ) {
			return self::error( $error );
		}

		$response = self::resource( $variation, 201 );
		$response->header( 'Location', rest_url( self::NAMESPACE . '/products/' . $product_id . '/variations/' . $variation['id'] ) );

		return $response;
	}

	/**
	 * GET /products/{id}/variations/{variation_id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		try {
			return self::resource( $this->products->get_variation( (int) $request['id'], (int) $request['variation_id'] ) );
		} catch ( Business_Error $error ) {
			return self::error( $error );
		}
	}

	/**
	 * PATCH /products/{id}/variations/{variation_id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		try {
			$product_id   = (int) $request['id'];
			$variation_id = (int) $request['variation_id'];
			$precondition = self::precondition( $request, $this->products->get_variation( $product_id, $variation_id ) );
			if ( null !== $precondition ) {
				return $precondition;
			}

			return self::resource( $this->products->update_variation( $product_id, $variation_id, $body ) );
		} catch ( Business_Error $error ) {
			return self::error( $error );
		}
	}

	/**
	 * DELETE /products/{id}/variations/{variation_id}: deletes the variation permanently.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		try {
			$product_id   = (int) $request['id'];
			$variation_id = (int) $request['variation_id'];
			$precondition = self::precondition( $request, $this->products->get_variation( $product_id, $variation_id ) );
			if ( null !== $precondition ) {
				return $precondition;
			}

			$this->products->delete_variation( $product_id, $variation_id );
		} catch ( Business_Error $error ) {
			return self::error( $error );
		}

		return self::no_content();
	}
}
