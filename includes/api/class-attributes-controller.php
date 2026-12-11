<?php
/**
 * Global attributes REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\Catalog\Attribute_Service;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Member_Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/attributes`, `/attributes/{id}`, `/attributes/{id}/terms` and `/attributes/{id}/terms/{term_id}`.
 *
 * @since 0.1.0
 */
final class Attributes_Controller extends Controller {

	/**
	 * Attribute service.
	 *
	 * @var Attribute_Service
	 */
	private Attribute_Service $attributes;

	/**
	 * Constructor.
	 *
	 * @param Attribute_Service $attributes    Attribute service.
	 * @param Member_Repository $members       Member repository.
	 * @param System_Status     $system_status Configuration diagnostic.
	 */
	public function __construct( Attribute_Service $attributes, Member_Repository $members, System_Status $system_status ) {
		parent::__construct( $members, $system_status );
		$this->attributes = $attributes;
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$routes = array(
			'/attributes'                   => array( 'attribute', array( 'list_attributes', 'create_attribute' ) ),
			'/attributes/(?P<id>\d+)'       => array( 'attribute', array( 'get_attribute', 'update_attribute', 'delete_attribute' ) ),
			'/attributes/(?P<id>\d+)/terms' => array( 'attribute_term', array( 'list_terms', 'create_term' ) ),
			'/attributes/(?P<id>\d+)/terms/(?P<term_id>\d+)' => array( 'attribute_term', array( 'get_term', 'update_term', 'delete_term' ) ),
		);

		$methods = array(
			'list'   => WP_REST_Server::READABLE,
			'get'    => WP_REST_Server::READABLE,
			'create' => WP_REST_Server::CREATABLE,
			'update' => 'PATCH',
			'delete' => WP_REST_Server::DELETABLE,
		);

		foreach ( $routes as $route => list( $schema, $callbacks ) ) {
			$endpoints = array();
			foreach ( $callbacks as $callback ) {
				$endpoints[] = array(
					'methods'             => $methods[ strtok( $callback, '_' ) ],
					'callback'            => array( $this, $callback ),
					'permission_callback' => array( $this, 'can_manage_catalog' ),
				);
			}

			register_rest_route( self::NAMESPACE, $route, $endpoints + array( 'schema' => array( Schemas::class, $schema ) ) );
		}
	}

	/**
	 * GET /attributes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_attributes( WP_REST_Request $request ) {
		$errors                  = array();
		list( $page, $per_page ) = self::pagination( $request, $errors );

		if ( array() !== $errors ) {
			return self::invalid_request( $errors );
		}

		$result = $this->attributes->list_attributes( $page, $per_page );

		return self::collection( $result['items'], $result['total'], $page, $per_page );
	}

	/**
	 * POST /attributes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_attribute( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		return self::handle(
			function () use ( $body ) {
				$attribute = $this->attributes->create_attribute( $body );

				return self::created( $attribute, '/attributes/' . $attribute['id'] );
			}
		);
	}

	/**
	 * GET /attributes/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_attribute( WP_REST_Request $request ) {
		return self::handle( fn() => self::resource( $this->attributes->get_attribute( (int) $request['id'] ) ) );
	}

	/**
	 * PATCH /attributes/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_attribute( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		$id = (int) $request['id'];

		return self::guarded(
			$request,
			fn() => $this->attributes->get_attribute( $id ),
			fn() => self::resource( $this->attributes->update_attribute( $id, $body ) )
		);
	}

	/**
	 * DELETE /attributes/{id}: deletes an unused attribute and its terms.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_attribute( WP_REST_Request $request ) {
		$id = (int) $request['id'];

		return self::guarded(
			$request,
			fn() => $this->attributes->get_attribute( $id ),
			function () use ( $id ) {
				$this->attributes->delete_attribute( $id );

				return self::no_content();
			}
		);
	}

	/**
	 * GET /attributes/{id}/terms. Filter: `search`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_terms( WP_REST_Request $request ) {
		$errors                  = array();
		list( $page, $per_page ) = self::pagination( $request, $errors );

		if ( array() !== $errors ) {
			return self::invalid_request( $errors );
		}

		return self::handle(
			function () use ( $request, $page, $per_page ) {
				$result = $this->attributes->list_terms( (int) $request['id'], self::search( $request ), $page, $per_page );

				return self::collection( $result['items'], $result['total'], $page, $per_page );
			}
		);
	}

	/**
	 * POST /attributes/{id}/terms.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_term( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		$attribute_id = (int) $request['id'];

		return self::handle(
			function () use ( $attribute_id, $body ) {
				$term = $this->attributes->create_term( $attribute_id, $body );

				return self::created( $term, '/attributes/' . $attribute_id . '/terms/' . $term['id'] );
			}
		);
	}

	/**
	 * GET /attributes/{id}/terms/{term_id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_term( WP_REST_Request $request ) {
		return self::handle( fn() => self::resource( $this->attributes->get_term( (int) $request['id'], (int) $request['term_id'] ) ) );
	}

	/**
	 * PATCH /attributes/{id}/terms/{term_id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_term( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		$attribute_id = (int) $request['id'];
		$term_id      = (int) $request['term_id'];

		return self::guarded(
			$request,
			fn() => $this->attributes->get_term( $attribute_id, $term_id ),
			fn() => self::resource( $this->attributes->update_term( $attribute_id, $term_id, $body ) )
		);
	}

	/**
	 * DELETE /attributes/{id}/terms/{term_id}: deletes an unused term.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_term( WP_REST_Request $request ) {
		$attribute_id = (int) $request['id'];
		$term_id      = (int) $request['term_id'];

		return self::guarded(
			$request,
			fn() => $this->attributes->get_term( $attribute_id, $term_id ),
			function () use ( $attribute_id, $term_id ) {
				$this->attributes->delete_term( $attribute_id, $term_id );

				return self::no_content();
			}
		);
	}
}
