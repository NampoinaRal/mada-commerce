<?php
/**
 * System status REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\System\System_Status;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /system/status`: the configuration diagnostic, for every active member.
 *
 * Stays available when the catalogue is blocked, so that clients can explain why. No server detail is exposed.
 *
 * @since 0.1.0
 */
final class System_Controller extends Controller {

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/system/status',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_status' ),
					'permission_callback' => array( $this, 'can_access' ),
				),
				'schema' => array( Schemas::class, 'system_status' ),
			)
		);
	}

	/**
	 * GET /system/status.
	 *
	 * @return WP_REST_Response
	 */
	public function get_status(): WP_REST_Response {
		$checks = array();
		foreach ( $this->system_status->checks() as $code => $passed ) {
			$checks[] = array(
				'code'   => $code,
				'passed' => $passed,
				'label'  => System_Status::label( $code ),
			);
		}

		return new WP_REST_Response(
			array(
				'data' => array(
					'catalog_available' => $this->system_status->is_catalog_available(),
					'checks'            => $checks,
				),
			)
		);
	}
}
