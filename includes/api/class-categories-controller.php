<?php
/**
 * Categories REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\Catalog\Category_Service;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Member_Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/categories` and `/categories/{id}`.
 *
 * @since 0.1.0
 */
final class Categories_Controller extends Controller {

	/**
	 * Category service.
	 *
	 * @var Category_Service
	 */
	private Category_Service $categories;

	/**
	 * Constructor.
	 *
	 * @param Category_Service  $categories    Category service.
	 * @param Member_Repository $members       Member repository.
	 * @param System_Status     $system_status Configuration diagnostic.
	 */
	public function __construct( Category_Service $categories, Member_Repository $members, System_Status $system_status ) {
		parent::__construct( $members, $system_status );
		$this->categories = $categories;
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/categories',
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
				'schema' => array( Schemas::class, 'category' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/categories/(?P<id>\d+)',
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
				'schema' => array( Schemas::class, 'category' ),
			)
		);
	}

	/**
	 * GET /categories. Filters: `parent` (0 for the top level) and `search`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_items( WP_REST_Request $request ) {
		$errors                  = array();
		list( $page, $per_page ) = self::pagination( $request, $errors );
		$filters                 = self::search( $request );

		$parent = $request->get_param( 'parent' );
		if ( null !== $parent && '' !== $parent ) {
			if ( is_string( $parent ) && 1 === preg_match( '/^(0|[1-9][0-9]*)\z/', $parent ) ) {
				$filters['parent'] = (int) $parent;
			} else {
				$errors['parent'][] = __( 'The parent must be a category ID, or 0 for the top level.', 'mada-commerce' );
			}
		}

		if ( array() !== $errors ) {
			return self::invalid_request( $errors );
		}

		$result = $this->categories->list_categories( $filters, $page, $per_page );

		return self::collection( $result['items'], $result['total'], $page, $per_page );
	}

	/**
	 * POST /categories.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		return self::handle(
			function () use ( $body ) {
				$category = $this->categories->create_category( $body );

				return self::created( $category, '/categories/' . $category['id'] );
			}
		);
	}

	/**
	 * GET /categories/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		return self::handle( fn() => self::resource( $this->categories->get_category( (int) $request['id'] ) ) );
	}

	/**
	 * PATCH /categories/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		$id = (int) $request['id'];

		return self::guarded(
			$request,
			fn() => $this->categories->get_category( $id ),
			fn() => self::resource( $this->categories->update_category( $id, $body ) )
		);
	}

	/**
	 * DELETE /categories/{id}: deletes an empty category permanently.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		$id = (int) $request['id'];

		return self::guarded(
			$request,
			fn() => $this->categories->get_category( $id ),
			function () use ( $id ) {
				$this->categories->delete_category( $id );

				return self::no_content();
			}
		);
	}
}
