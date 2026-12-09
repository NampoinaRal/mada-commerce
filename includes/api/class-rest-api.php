<?php
/**
 * REST API registration.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the `madacommerce/v1` routes and keeps their errors in the contract format.
 *
 * @since 0.2.0
 */
final class Rest_Api {

	/**
	 * WordPress request errors reported as `invalid_request`.
	 */
	private const INVALID_REQUEST_CODES = array( 'rest_invalid_json', 'rest_invalid_param', 'rest_missing_callback_param' );

	/**
	 * Controllers.
	 *
	 * @var Controller[]
	 */
	private array $controllers;

	/**
	 * Constructor.
	 *
	 * @param Controller ...$controllers Controllers.
	 */
	public function __construct( Controller ...$controllers ) {
		$this->controllers = $controllers;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_request_after_callbacks', array( $this, 'normalize_errors' ), 10, 3 );
	}

	/**
	 * Registers the routes of every controller.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		foreach ( $this->controllers as $controller ) {
			$controller->register_routes();
		}
	}

	/**
	 * Reports WordPress request errors on MadaCommerce routes with the stable `invalid_request` code.
	 *
	 * @param mixed           $response Response or error.
	 * @param mixed           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function normalize_errors( $response, $handler, $request ) {
		if ( ! $response instanceof WP_Error || ! $request instanceof WP_REST_Request
			|| ! str_starts_with( $request->get_route(), '/' . Controller::NAMESPACE . '/' )
			|| ! in_array( $response->get_error_code(), self::INVALID_REQUEST_CODES, true )
		) {
			return $response;
		}

		$data = $response->get_error_data();

		return new WP_Error(
			'invalid_request',
			$response->get_error_message(),
			array( 'status' => 400 ) + ( is_array( $data ) ? $data : array() )
		);
	}
}
