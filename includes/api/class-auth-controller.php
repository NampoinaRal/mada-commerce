<?php
/**
 * Mobile authentication REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\Auth\Bearer_Authentication;
use MadaCommerce\Auth\Session_Service;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Member_Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/auth/login`, `/auth/refresh`, `/auth/logout` and `/auth/sessions`.
 *
 * Login and refresh need no session. Token responses are never cached.
 *
 * @since 0.1.0
 */
final class Auth_Controller extends Controller {

	/**
	 * Session service.
	 *
	 * @var Session_Service
	 */
	private Session_Service $sessions;

	/**
	 * Bearer authentication, which knows the session of the request.
	 *
	 * @var Bearer_Authentication
	 */
	private Bearer_Authentication $bearer;

	/**
	 * Constructor.
	 *
	 * @param Session_Service       $sessions      Session service.
	 * @param Bearer_Authentication $bearer        Bearer authentication.
	 * @param Member_Repository     $members       Member repository.
	 * @param System_Status         $system_status Configuration diagnostic.
	 */
	public function __construct( Session_Service $sessions, Bearer_Authentication $bearer, Member_Repository $members, System_Status $system_status ) {
		parent::__construct( $members, $system_status );
		$this->sessions = $sessions;
		$this->bearer   = $bearer;
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$routes = array(
			'/auth/login'                         => array( WP_REST_Server::CREATABLE, 'login', '__return_true' ),
			'/auth/refresh'                       => array( WP_REST_Server::CREATABLE, 'refresh', '__return_true' ),
			'/auth/logout'                        => array( WP_REST_Server::CREATABLE, 'logout', array( $this, 'can_use_session' ) ),
			'/auth/sessions'                      => array( WP_REST_Server::READABLE, 'list_sessions', array( $this, 'can_access' ) ),
			'/auth/sessions/(?P<id>[a-f0-9]{32})' => array( WP_REST_Server::DELETABLE, 'revoke_session', array( $this, 'can_access' ) ),
			'/auth/sessions/revoke-others'        => array( WP_REST_Server::CREATABLE, 'revoke_others', array( $this, 'can_access' ) ),
		);

		foreach ( $routes as $route => list( $method, $callback, $permission ) ) {
			register_rest_route(
				self::NAMESPACE,
				$route,
				array(
					'methods'             => $method,
					'callback'            => array( $this, $callback ),
					'permission_callback' => $permission,
				)
			);
		}
	}

	/**
	 * Permission callback of the routes that act on the session of the token.
	 *
	 * @return true|WP_Error
	 */
	public function can_use_session() {
		if ( null === $this->bearer->current_session_id() ) {
			return new WP_Error( 'authentication_failed', __( 'Send the access token of the session.', 'mada-commerce' ), array( 'status' => 401 ) );
		}

		return true;
	}

	/**
	 * POST /auth/login, body `{"email", "password", "device_type", "device_name"}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function login( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		return self::handle( fn() => self::tokens( $this->sessions->login( $body, self::client_ip() ) ) );
	}

	/**
	 * POST /auth/refresh, body `{"refresh_token"}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function refresh( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		return self::handle( fn() => self::tokens( $this->sessions->refresh( $body, self::client_ip() ) ) );
	}

	/**
	 * POST /auth/logout: ends the session of the token.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function logout() {
		return self::handle(
			function () {
				$this->sessions->revoke( get_current_user_id(), (string) $this->bearer->current_session_id(), Session_Service::REASON_LOGOUT );

				return self::no_content();
			}
		);
	}

	/**
	 * GET /auth/sessions: active sessions of the current user.
	 *
	 * @return WP_REST_Response
	 */
	public function list_sessions(): WP_REST_Response {
		return new WP_REST_Response( array( 'data' => $this->sessions->list_sessions( get_current_user_id(), $this->bearer->current_session_id() ) ) );
	}

	/**
	 * DELETE /auth/sessions/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function revoke_session( WP_REST_Request $request ) {
		return self::handle(
			function () use ( $request ) {
				$this->sessions->revoke( get_current_user_id(), (string) $request['id'] );

				return self::no_content();
			}
		);
	}

	/**
	 * POST /auth/sessions/revoke-others: every session except the one of the token. From WordPress Admin, which has
	 * no session, every session is revoked.
	 *
	 * @return WP_REST_Response
	 */
	public function revoke_others(): WP_REST_Response {
		$this->sessions->revoke_all( get_current_user_id(), Session_Service::REASON_USER, $this->bearer->current_session_id() );

		return self::no_content();
	}

	/**
	 * Token response, never stored by caches.
	 *
	 * @param array<string, mixed> $tokens Tokens and user.
	 * @return WP_REST_Response
	 */
	private static function tokens( array $tokens ): WP_REST_Response {
		$response = new WP_REST_Response( array( 'data' => $tokens ) );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}
}
