<?php
/**
 * Invitations REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Invitation_Service;
use MadaCommerce\Users\Member_Repository;
use MadaCommerce\Users\Member_Service;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/invitations`, `/invitations/{id}`, `/invitations/{id}/resend` and `/invitations/{id}/accept`.
 *
 * Invitations have no ETag: they are not edited, and their state only moves forward.
 *
 * @since 0.1.0
 */
final class Invitations_Controller extends Controller {

	/**
	 * Invitation service.
	 *
	 * @var Invitation_Service
	 */
	private Invitation_Service $invitations;

	/**
	 * Member service, which describes the new member after acceptance.
	 *
	 * @var Member_Service
	 */
	private Member_Service $users;

	/**
	 * Constructor.
	 *
	 * @param Invitation_Service $invitations   Invitation service.
	 * @param Member_Service     $users         Member service.
	 * @param Member_Repository  $members       Member repository.
	 * @param System_Status      $system_status Configuration diagnostic.
	 */
	public function __construct( Invitation_Service $invitations, Member_Service $users, Member_Repository $members, System_Status $system_status ) {
		parent::__construct( $members, $system_status );
		$this->invitations = $invitations;
		$this->users       = $users;
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$owner  = array( $this, 'can_manage_members' );
		$schema = array( Schemas::class, 'invitation' );

		register_rest_route(
			self::NAMESPACE,
			'/invitations',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => $owner,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => $owner,
				),
				'schema' => $schema,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/invitations/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => $owner,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'cancel' ),
					'permission_callback' => $owner,
				),
				'schema' => $schema,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/invitations/(?P<id>\d+)/resend',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'resend' ),
				'permission_callback' => $owner,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/invitations/(?P<id>\d+)/accept',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'accept' ),
				'permission_callback' => array( $this, 'can_accept' ),
			)
		);
	}

	/**
	 * Permission callback of the acceptance: any logged-in WordPress account. Membership is what it grants.
	 *
	 * @return true|WP_Error
	 */
	public function can_accept() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'authentication_failed', __( 'Log in with the invited account first.', 'mada-commerce' ), array( 'status' => 401 ) );
		}

		return true;
	}

	/**
	 * GET /invitations. Filter: `status`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_items( WP_REST_Request $request ) {
		$errors                  = array();
		list( $page, $per_page ) = self::pagination( $request, $errors );
		$filters                 = self::enum_filters( $request, array( 'status' => Invitation_Service::STATUSES ), $errors );

		if ( array() !== $errors ) {
			return self::invalid_request( $errors );
		}

		$result = $this->invitations->list_invitations( $filters['status'] ?? null, $page, $per_page );

		return self::collection( $result['items'], $result['total'], $page, $per_page );
	}

	/**
	 * POST /invitations, body `{"email": "…"}`. The response tells whether the email was handed over for delivery.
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
				$invitation = $this->invitations->invite( $body, get_current_user_id() );

				return self::created( $invitation, '/invitations/' . $invitation['id'] );
			}
		);
	}

	/**
	 * GET /invitations/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		return self::handle( fn() => self::resource( $this->invitations->get_invitation( (int) $request['id'] ) ) );
	}

	/**
	 * DELETE /invitations/{id}: cancels the invitation, which stays listed as cancelled.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function cancel( WP_REST_Request $request ) {
		return self::handle(
			function () use ( $request ) {
				$this->invitations->cancel( (int) $request['id'] );

				return self::no_content();
			}
		);
	}

	/**
	 * POST /invitations/{id}/resend.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function resend( WP_REST_Request $request ) {
		return self::handle( fn() => self::resource( $this->invitations->resend( (int) $request['id'] ) ) );
	}

	/**
	 * POST /invitations/{id}/accept, body `{"token": "…"}`: the current account becomes a Collaborator.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function accept( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		$token = is_string( $body['token'] ?? null ) ? $body['token'] : '';

		return self::handle(
			function () use ( $request, $token ) {
				$user = wp_get_current_user();
				$this->invitations->accept( (int) $request['id'], $token, $user );

				return self::resource( $this->users->get_profile( (int) $user->ID ) );
			}
		);
	}
}
