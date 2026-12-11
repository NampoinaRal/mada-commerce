<?php
/**
 * Products REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Catalog\Price_Type;
use MadaCommerce\Catalog\Product_Compatibility;
use MadaCommerce\Catalog\Product_Service;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Member_Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/products` and `/products/{id}`.
 *
 * @since 0.1.0
 */
final class Products_Controller extends Controller {

	/**
	 * Allowed values of the list filters.
	 */
	private const FILTERS = array(
		'status'     => array( Product_Service::STATUS_DRAFT, Product_Service::STATUS_PUBLISH ),
		'type'       => Product_Compatibility::SUPPORTED_TYPES,
		'price_type' => array( Price_Type::FIXED, Price_Type::ON_REQUEST ),
		'orderby'    => array( 'name', 'date', 'modified', 'id' ),
		'order'      => array( 'asc', 'desc' ),
	);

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
			'/products',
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
				'schema' => array( Schemas::class, 'product' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/products/(?P<id>\d+)',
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
				'schema' => array( Schemas::class, 'product' ),
			)
		);
	}

	/**
	 * GET /products.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_items( WP_REST_Request $request ) {
		$errors                  = array();
		list( $page, $per_page ) = self::pagination( $request, $errors );
		$filters                 = $this->filters( $request, $errors );

		if ( array() !== $errors ) {
			return self::invalid_request( $errors );
		}

		$result = $this->products->list_products( $filters, $page, $per_page );

		return self::collection( $result['items'], $result['total'], $page, $per_page );
	}

	/**
	 * POST /products.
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
			$product = $this->products->create_product( $body );
		} catch ( Business_Error $error ) {
			return self::error( $error );
		}

		$response = self::resource( $product, 201 );
		$response->header( 'Location', rest_url( self::NAMESPACE . '/products/' . $product['id'] ) );

		return $response;
	}

	/**
	 * GET /products/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		try {
			return self::resource( $this->products->get_product( (int) $request['id'] ) );
		} catch ( Business_Error $error ) {
			return self::error( $error );
		}
	}

	/**
	 * PATCH /products/{id}.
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
			$id           = (int) $request['id'];
			$precondition = self::precondition( $request, $this->products->get_product( $id ) );
			if ( null !== $precondition ) {
				return $precondition;
			}

			return self::resource( $this->products->update_product( $id, $body ) );
		} catch ( Business_Error $error ) {
			return self::error( $error );
		}
	}

	/**
	 * DELETE /products/{id}: moves the product to the trash.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		try {
			$id           = (int) $request['id'];
			$precondition = self::precondition( $request, $this->products->get_product( $id ) );
			if ( null !== $precondition ) {
				return $precondition;
			}

			$this->products->delete_product( $id );
		} catch ( Business_Error $error ) {
			return self::error( $error );
		}

		return self::no_content();
	}

	/**
	 * Validated list filters.
	 *
	 * @param WP_REST_Request         $request Request.
	 * @param array<string, string[]> $errors  Errors, completed by reference.
	 * @return array<string, mixed>
	 */
	private function filters( WP_REST_Request $request, array &$errors ): array {
		$filters = array();

		foreach ( self::FILTERS as $name => $allowed ) {
			$value = $request->get_param( $name );
			if ( null === $value || '' === $value ) {
				continue;
			}

			if ( in_array( $value, $allowed, true ) ) {
				$filters[ $name ] = $value;
			} else {
				/* translators: %s: allowed values, separated by commas. */
				$errors[ $name ][] = sprintf( __( 'Allowed values: %s.', 'mada-commerce' ), implode( ', ', $allowed ) );
			}
		}

		$category = $request->get_param( 'category' );
		if ( null !== $category && '' !== $category ) {
			if ( is_string( $category ) && 1 === preg_match( '/^[1-9][0-9]*\z/', $category ) ) {
				$filters['category'] = (int) $category;
			} else {
				$errors['category'][] = __( 'The category must be a category ID.', 'mada-commerce' );
			}
		}

		$search = $request->get_param( 'search' );
		if ( is_string( $search ) && '' !== trim( $search ) ) {
			$filters['search'] = sanitize_text_field( $search );
		}

		return $filters;
	}
}
