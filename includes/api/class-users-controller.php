<?php
/**
 * Members REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\Permissions\Roles;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Member_Repository;
use MadaCommerce\Users\Member_Service;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/users`, `/users/me`, `/users/{id}`, `/users/{id}/role` and `/users/{id}/status`.
 *
 * Only the personal profile is open to every member; the rest is for Owners.
 *
 * @since 0.1.0
 */
final class Users_Controller extends Controller {

	/**
	 * Member service.
	 *
	 * @var Member_Service
	 */
	private Member_Service $users;

	/**
	 * Constructor.
	 *
	 * @param Member_Service    $users         Member service.
	 * @param Member_Repository $members       Member repository.
	 * @param System_Status     $system_status Configuration diagnostic.
	 */
	public function __construct( Member_Service $users, Member_Repository $members, System_Status $system_status ) {
		parent::__construct( $members, $system_status );
		$this->users = $users;
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$owner = array( $this, 'can_manage_members' );

		$routes = array(
			'/users'                    => array(
				array( WP_REST_Server::READABLE, 'list_items', $owner ),
			),
			'/users/me'                 => array(
				array( WP_REST_Server::READABLE, 'get_profile', array( $this, 'can_access' ) ),
				array( 'PATCH', 'update_profile', array( $this, 'can_access' ) ),
			),
			'/users/(?P<id>\d+)'        => array(
				array( WP_REST_Server::READABLE, 'get_item', $owner ),
				array( WP_REST_Server::DELETABLE, 'revoke', $owner ),
			),
			'/users/(?P<id>\d+)/role'   => array(
				array( 'PATCH', 'update_role', $owner ),
			),
			'/users/(?P<id>\d+)/status' => array(
				array( 'PATCH', 'update_status', $owner ),
			),
		);

		foreach ( $routes as $route => $endpoints ) {
			$args = array();
			foreach ( $endpoints as list( $method, $callback, $permission ) ) {
				$args[] = array(
					'methods'             => $method,
					'callback'            => array( $this, $callback ),
					'permission_callback' => $permission,
				);
			}

			$args['schema'] = array( Schemas::class, '/users/me' === $route ? 'profile' : 'member' );

			register_rest_route( self::NAMESPACE, $route, $args );
		}
	}

	/**
	 * GET /users. Filters: `search` (name or email), `role`, `status`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_items( WP_REST_Request $request ) {
		$errors                  = array();
		list( $page, $per_page ) = self::pagination( $request, $errors );
		$filters                 = self::search( $request ) + self::enum_filters(
			$request,
			array(
				'role'   => array( Roles::OWNER, Roles::COLLABORATOR ),
				'status' => array( Roles::STATUS_ACTIVE, Roles::STATUS_INACTIVE ),
			),
			$errors
		);

		if ( array() !== $errors ) {
			return self::invalid_request( $errors );
		}

		$result = $this->users->list_members( $filters, $page, $per_page );

		return self::collection( $result['items'], $result['total'], $page, $per_page );
	}

	/**
	 * GET /users/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		return self::handle( fn() => self::resource( $this->users->get_member( (int) $request['id'] ) ) );
	}

	/**
	 * PATCH /users/{id}/role, body `{"role": "owner"|"collaborator"}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_role( WP_REST_Request $request ) {
		return $this->change_member( $request, 'role', fn( int $id, $value ) => $this->users->change_role( get_current_user_id(), $id, $value ) );
	}

	/**
	 * PATCH /users/{id}/status, body `{"status": "active"|"inactive"}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_status( WP_REST_Request $request ) {
		return $this->change_member( $request, 'status', fn( int $id, $value ) => $this->users->change_status( get_current_user_id(), $id, $value ) );
	}

	/**
	 * DELETE /users/{id}: removes the access of a member. The WordPress account is kept.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function revoke( WP_REST_Request $request ) {
		$id = (int) $request['id'];

		return self::guarded(
			$request,
			fn() => $this->users->get_member( $id ),
			function () use ( $id ) {
				$this->users->revoke( get_current_user_id(), $id );

				return self::no_content();
			}
		);
	}

	/**
	 * GET /users/me.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_profile() {
		return self::handle( fn() => self::resource( $this->users->get_profile( get_current_user_id() ) ) );
	}

	/**
	 * PATCH /users/me.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_profile( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		$user_id = get_current_user_id();

		return self::guarded(
			$request,
			fn() => $this->users->get_profile( $user_id ),
			fn() => self::resource( $this->users->update_profile( $user_id, $body ) )
		);
	}

	/**
	 * Applies a role or status change after the precondition check.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $field   Body field holding the new value.
	 * @param callable        $change  Receives the member ID and the value; returns the updated member.
	 * @return WP_REST_Response|WP_Error
	 */
	private function change_member( WP_REST_Request $request, string $field, callable $change ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		$id = (int) $request['id'];

		return self::guarded(
			$request,
			fn() => $this->users->get_member( $id ),
			fn() => self::resource( $change( $id, $body[ $field ] ?? null ) )
		);
	}
}
