<?php
/**
 * Settings REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\Settings\Settings_Service;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Member_Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/settings`, for Owners.
 *
 * @since 0.2.0
 */
final class Settings_Controller extends Controller {

	/**
	 * Settings service.
	 *
	 * @var Settings_Service
	 */
	private Settings_Service $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings_Service  $settings      Settings service.
	 * @param Member_Repository $members       Member repository.
	 * @param System_Status     $system_status Configuration diagnostic.
	 */
	public function __construct( Settings_Service $settings, Member_Repository $members, System_Status $system_status ) {
		parent::__construct( $members, $system_status );
		$this->settings = $settings;
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'can_manage_settings' ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'can_manage_settings' ),
				),
				'schema' => array( Schemas::class, 'settings' ),
			)
		);
	}

	/**
	 * GET /settings.
	 *
	 * @return WP_REST_Response
	 */
	public function get_item(): WP_REST_Response {
		return self::resource( $this->settings->get_settings() );
	}

	/**
	 * PATCH /settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$body = self::body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}

		return self::guarded(
			$request,
			fn() => $this->settings->get_settings(),
			fn() => self::resource( $this->settings->update_settings( $body ) )
		);
	}
}
