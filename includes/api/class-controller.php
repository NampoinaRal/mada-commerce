<?php
/**
 * Base REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Permissions\Capabilities;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Member_Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Shared behaviour of the `madacommerce/v1` controllers.
 *
 * Controllers only translate HTTP to service calls and back: authentication and permissions, configuration check,
 * ETag preconditions, request parsing, and the `data` / `meta` response envelope. Business rules live in services.
 *
 * @since 0.1.0
 */
abstract class Controller {

	/**
	 * REST namespace.
	 */
	public const NAMESPACE = 'madacommerce/v1';

	/**
	 * Default and maximum page sizes.
	 */
	private const PER_PAGE     = 20;
	private const MAX_PER_PAGE = 100;

	/**
	 * Member repository.
	 *
	 * @var Member_Repository
	 */
	private Member_Repository $members;

	/**
	 * Configuration diagnostic.
	 *
	 * @var System_Status
	 */
	protected System_Status $system_status;

	/**
	 * Constructor.
	 *
	 * @param Member_Repository $members       Member repository.
	 * @param System_Status     $system_status Configuration diagnostic.
	 */
	public function __construct( Member_Repository $members, System_Status $system_status ) {
		$this->members       = $members;
		$this->system_status = $system_status;
	}

	/**
	 * Registers the routes of the controller.
	 *
	 * @return void
	 */
	abstract public function register_routes(): void;

	/**
	 * Permission callback of the catalogue routes.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage_catalog() {
		return $this->authorize( Capabilities::MANAGE_CATALOG, true );
	}

	/**
	 * Permission callback of the media routes.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage_media() {
		return $this->authorize( Capabilities::MANAGE_MEDIA, true );
	}

	/**
	 * Permission callback of the member and invitation routes. They do not need the catalogue.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage_members() {
		return $this->authorize( Capabilities::MANAGE_MEMBERS, false );
	}

	/**
	 * Permission callback of the settings routes. They stay available while the catalogue is blocked.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage_settings() {
		return $this->authorize( Capabilities::MANAGE_SETTINGS, false );
	}

	/**
	 * Permission callback of the routes open to every active member.
	 *
	 * @return true|WP_Error
	 */
	public function can_access() {
		return $this->authorize( Capabilities::ACCESS, false );
	}

	/**
	 * Checks authentication, membership, capability and, if needed, the catalogue configuration.
	 *
	 * A WordPress administrator without a business role is refused, like any other non-member.
	 *
	 * @param string $capability    Required MadaCommerce capability.
	 * @param bool   $needs_catalog Whether the route needs a correctly configured catalogue.
	 * @return true|WP_Error
	 */
	protected function authorize( string $capability, bool $needs_catalog ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'authentication_failed', __( 'Authentication is required.', 'mada-commerce' ), array( 'status' => 401 ) );
		}

		$user_id = get_current_user_id();

		if ( null !== $this->members->role( $user_id ) && ! $this->members->is_active_member( $user_id ) ) {
			return new WP_Error( 'account_disabled', __( 'Your access to the shop is disabled.', 'mada-commerce' ), array( 'status' => 403 ) );
		}

		if ( ! current_user_can( $capability ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to do this.', 'mada-commerce' ), array( 'status' => 403 ) );
		}

		if ( $needs_catalog && ! $this->system_status->is_catalog_available() ) {
			return new WP_Error(
				'configuration_error',
				__( 'The shop is not configured correctly. Check the MadaCommerce status.', 'mada-commerce' ),
				array(
					'status' => 503,
					'checks' => $this->system_status->failed_checks(),
				)
			);
		}

		return true;
	}

	/**
	 * Response holding one resource.
	 *
	 * @param array<string, mixed> $data   Resource.
	 * @param int                  $status HTTP status.
	 * @return WP_REST_Response
	 */
	protected static function resource( array $data, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( array( 'data' => $data ), $status );
		$response->header( 'ETag', Etag::of( $data ) );

		return $response;
	}

	/**
	 * Response holding one page of a collection.
	 *
	 * @param array<int, array<string, mixed>> $items    Items of the page.
	 * @param int                              $total    Total number of items.
	 * @param int                              $page     Page number.
	 * @param int                              $per_page Page size.
	 * @return WP_REST_Response
	 */
	protected static function collection( array $items, int $total, int $page, int $per_page ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'data' => array_values( $items ),
				'meta' => array(
					'total'       => $total,
					'total_pages' => (int) ceil( $total / $per_page ),
					'page'        => $page,
					'per_page'    => $per_page,
				),
			)
		);
	}

	/**
	 * Empty response.
	 *
	 * @return WP_REST_Response
	 */
	protected static function no_content(): WP_REST_Response {
		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Error response of a business error.
	 *
	 * @param Business_Error $error Business error.
	 * @return WP_Error
	 */
	protected static function error( Business_Error $error ): WP_Error {
		return new WP_Error( $error->error_code(), $error->getMessage(), array( 'status' => $error->status() ) + $error->data() );
	}

	/**
	 * Runs a service call and converts its business error.
	 *
	 * @param callable $call Service call, returning the response.
	 * @return WP_REST_Response|WP_Error
	 */
	protected static function handle( callable $call ) {
		try {
			return $call();
		} catch ( Business_Error $error ) {
			return 429 === $error->status() ? self::rate_limited( $error ) : self::error( $error );
		}
	}

	/**
	 * Response of a created resource, with its `Location`.
	 *
	 * @param array<string, mixed> $data  Created resource.
	 * @param string               $route Route of the resource, without the namespace.
	 * @return WP_REST_Response
	 */
	protected static function created( array $data, string $route ): WP_REST_Response {
		$response = self::resource( $data, 201 );
		$response->header( 'Location', rest_url( self::NAMESPACE . $route ) );

		return $response;
	}

	/**
	 * Runs a PATCH or DELETE after checking the `If-Match` precondition against the current representation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param callable        $current Returns the current representation.
	 * @param callable        $change  Applies the change and returns the response.
	 * @return WP_REST_Response|WP_Error
	 */
	protected static function guarded( WP_REST_Request $request, callable $current, callable $change ) {
		return self::handle(
			static function () use ( $request, $current, $change ) {
				$precondition = self::precondition( $request, $current() );

				return $precondition ?? $change();
			}
		);
	}

	/**
	 * Reads optional list filters with fixed allowed values.
	 *
	 * @param WP_REST_Request         $request Request.
	 * @param array<string, string[]> $allowed Filter name => allowed values.
	 * @param array<string, string[]> $errors  Errors, completed by reference.
	 * @return array<string, string>
	 */
	protected static function enum_filters( WP_REST_Request $request, array $allowed, array &$errors ): array {
		$filters = array();

		foreach ( $allowed as $name => $values ) {
			$value = $request->get_param( $name );
			if ( null === $value || '' === $value ) {
				continue;
			}

			if ( in_array( $value, $values, true ) ) {
				$filters[ $name ] = $value;
			} else {
				/* translators: %s: allowed values, separated by commas. */
				$errors[ $name ][] = sprintf( __( 'Allowed values: %s.', 'mada-commerce' ), implode( ', ', $values ) );
			}
		}

		return $filters;
	}

	/**
	 * Reads the `search` list parameter.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{search?: string}
	 */
	protected static function search( WP_REST_Request $request ): array {
		$search = $request->get_param( 'search' );

		return is_string( $search ) && '' !== trim( $search ) ? array( 'search' => sanitize_text_field( $search ) ) : array();
	}

	/**
	 * Response of a rate-limited request, with its `Retry-After` header.
	 *
	 * @param Business_Error $error `rate_limited` error.
	 * @return WP_REST_Response
	 */
	protected static function rate_limited( Business_Error $error ): WP_REST_Response {
		$data     = $error->data();
		$response = new WP_REST_Response(
			array(
				'code'    => $error->error_code(),
				'message' => $error->getMessage(),
				'data'    => array( 'status' => 429 ) + $data,
			),
			429
		);
		$response->header( 'Retry-After', (string) ( $data['retry_after'] ?? 1 ) );

		return $response;
	}

	/**
	 * Address of the client. Only the connection address is trusted; sites behind a proxy or a CDN can use the
	 * `madacommerce_client_ip` filter.
	 *
	 * @return string
	 */
	protected static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the client address used for rate limiting.
		 *
		 * @since 0.1.0
		 *
		 * @param string $ip Address of the connection.
		 */
		$ip = (string) apply_filters( 'madacommerce_client_ip', $ip );

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'unknown';
	}

	/**
	 * Error response of an invalid request.
	 *
	 * @param array<string, string[]> $errors Parameter => messages.
	 * @return WP_Error
	 */
	protected static function invalid_request( array $errors ): WP_Error {
		return new WP_Error(
			'invalid_request',
			__( 'The request is invalid.', 'mada-commerce' ),
			array(
				'status' => 400,
				'errors' => $errors,
			)
		);
	}

	/**
	 * JSON body of a request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>|WP_Error The fields, or an error when the body is not a JSON object.
	 */
	protected static function body( WP_REST_Request $request ) {
		$fields = $request->get_json_params();

		if ( is_array( $fields ) && ( array() === $fields || ! array_is_list( $fields ) ) ) {
			return $fields;
		}

		if ( null === $fields && '' === trim( (string) $request->get_body() ) ) {
			return array();
		}

		return self::invalid_request( array( 'body' => array( __( 'The body must be a JSON object.', 'mada-commerce' ) ) ) );
	}

	/**
	 * Page number and size of a collection request.
	 *
	 * @param WP_REST_Request         $request Request.
	 * @param array<string, string[]> $errors  Errors, completed by reference.
	 * @return array{0: int, 1: int} Page number and page size.
	 */
	protected static function pagination( WP_REST_Request $request, array &$errors ): array {
		$page     = self::positive_int( $request->get_param( 'page' ), 1 );
		$per_page = self::positive_int( $request->get_param( 'per_page' ), self::PER_PAGE );

		if ( null === $page ) {
			$errors['page'][] = __( 'The page must be a whole number from 1.', 'mada-commerce' );
		}

		if ( null === $per_page || $per_page > self::MAX_PER_PAGE ) {
			/* translators: %d: maximum page size. */
			$errors['per_page'][] = sprintf( __( 'The page size must be a whole number from 1 to %d.', 'mada-commerce' ), self::MAX_PER_PAGE );
		}

		return array( $page ?? 1, min( $per_page ?? self::PER_PAGE, self::MAX_PER_PAGE ) );
	}

	/**
	 * Checks the `If-Match` precondition of a PATCH or DELETE request.
	 *
	 * @param WP_REST_Request      $request        Request.
	 * @param array<string, mixed> $representation Current representation of the resource.
	 * @return WP_Error|null Null when the request may proceed.
	 */
	protected static function precondition( WP_REST_Request $request, array $representation ): ?WP_Error {
		$if_match = $request->get_header( 'If-Match' );

		if ( null === $if_match || '' === trim( $if_match ) ) {
			return new WP_Error(
				'precondition_required',
				__( 'Send the ETag of the resource in the If-Match header.', 'mada-commerce' ),
				array( 'status' => 428 )
			);
		}

		if ( ! Etag::matches( $if_match, Etag::of( $representation ) ) ) {
			return new WP_Error(
				'precondition_failed',
				__( 'The resource was changed in the meantime. Reload it and try again.', 'mada-commerce' ),
				array( 'status' => 412 )
			);
		}

		return null;
	}

	/**
	 * Reads an optional positive integer parameter.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $fallback Value when absent.
	 * @return int|null Null when present but invalid.
	 */
	private static function positive_int( $value, int $fallback ): ?int {
		if ( null === $value || '' === $value ) {
			return $fallback;
		}

		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}

		return is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]{0,8}\z/', $value ) ? (int) $value : null;
	}
}
