<?php
/**
 * Bearer token authentication.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Auth;

use MadaCommerce\Api\Controller;
use MadaCommerce\Core\Business_Error;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Authenticates `Authorization: Bearer <access_token>` on the MadaCommerce REST routes, and only there: a token never
 * opens the rest of WordPress.
 *
 * Some Apache setups drop the Authorization header; they need the rule documented in the README.
 *
 * @since 0.2.0
 */
final class Bearer_Authentication {

	/**
	 * Session service.
	 *
	 * @var Session_Service
	 */
	private Session_Service $sessions;

	/**
	 * Session of the current request, once authenticated.
	 *
	 * @var string|null
	 */
	private ?string $session_id = null;

	/**
	 * Error of the presented token, returned before the route runs.
	 *
	 * @var Business_Error|null
	 */
	private ?Business_Error $error = null;

	/**
	 * Constructor.
	 *
	 * @param Session_Service $sessions Session service.
	 */
	public function __construct( Session_Service $sessions ) {
		$this->sessions = $sessions;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'determine_current_user', array( $this, 'determine_current_user' ), 30 );
		add_filter( 'rest_authentication_errors', array( $this, 'authentication_errors' ), 5 );
	}

	/**
	 * Authenticates the request from its bearer token.
	 *
	 * @param int|false $user_id User found by earlier methods.
	 * @return int|false
	 */
	public function determine_current_user( $user_id ) {
		$token = self::bearer_token();

		if ( null === $token || ! self::is_madacommerce_request() ) {
			return $user_id;
		}

		$this->session_id = null;
		$this->error      = null;

		try {
			list( $owner, $this->session_id ) = $this->sessions->authenticate( $token );

			return $owner;
		} catch ( Business_Error $error ) {
			// An explicit token wins over a cookie: a refused token never falls back to another identity.
			$this->error = $error;

			return false;
		}
	}

	/**
	 * Reports a refused token before the route runs.
	 *
	 * @param WP_Error|null|true $result Result of earlier checks.
	 * @return WP_Error|null|true
	 */
	public function authentication_errors( $result ) {
		if ( null !== $this->error && empty( $result ) ) {
			return new WP_Error( $this->error->error_code(), $this->error->getMessage(), array( 'status' => $this->error->status() ) );
		}

		return $result;
	}

	/**
	 * Session of the current request, or null when it is not authenticated by a token.
	 *
	 * @return string|null
	 */
	public function current_session_id(): ?string {
		return $this->session_id;
	}

	/**
	 * Forgets the state of the previous request. For long-running processes and tests.
	 *
	 * @return void
	 */
	public function reset(): void {
		$this->session_id = null;
		$this->error      = null;
	}

	/**
	 * Bearer token of the request, or null.
	 *
	 * @return string|null
	 */
	private static function bearer_token(): ?string {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			$header = isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';

			if ( 1 === preg_match( '/^Bearer\s+(\S+)$/i', trim( $header ), $matches ) ) {
				return $matches[1];
			}
		}

		return null;
	}

	/**
	 * Whether the request targets the MadaCommerce REST routes, with pretty or plain permalinks.
	 *
	 * @return bool
	 */
	private static function is_madacommerce_request(): bool {
		$uri       = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path      = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$namespace = '/' . Controller::NAMESPACE . '/';

		if ( str_contains( $path, '/' . rest_get_url_prefix() . $namespace ) ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only.
		$route = isset( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : '';

		return str_starts_with( $route, $namespace );
	}
}
