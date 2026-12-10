<?php
/**
 * Access to every route of the API, for every kind of caller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Permissions\Roles;
use WP_UnitTestCase;

/**
 * Calls each route of `madacommerce/v1` as a visitor, a WordPress administrator without a shop role, a deactivated
 * Owner, a Collaborator and an Owner, and checks that the permission is decided by the server, whatever the request.
 *
 * A new route must be classified in ROUTES: an unclassified route fails the inventory test.
 */
final class RouteAccessTest extends WP_UnitTestCase {

	use ApiRequests;

	/**
	 * Who may call each route, by method: `open` for anyone, `session` for the holder of a mobile session, `signed_in`
	 * for any logged-in account, and otherwise the capability level (`access`, `catalog`, `media`, `members`, `settings`).
	 */
	private const ROUTES = array(
		'/products'                                      => array(
			'GET'  => 'catalog',
			'POST' => 'catalog',
		),
		'/products/(?P<id>\d+)'                          => array(
			'GET'    => 'catalog',
			'PATCH'  => 'catalog',
			'DELETE' => 'catalog',
		),
		'/products/(?P<id>\d+)/variations'               => array(
			'GET'  => 'catalog',
			'POST' => 'catalog',
		),
		'/products/(?P<id>\d+)/variations/(?P<variation_id>\d+)' => array(
			'GET'    => 'catalog',
			'PATCH'  => 'catalog',
			'DELETE' => 'catalog',
		),
		'/categories'                                    => array(
			'GET'  => 'catalog',
			'POST' => 'catalog',
		),
		'/categories/(?P<id>\d+)'                        => array(
			'GET'    => 'catalog',
			'PATCH'  => 'catalog',
			'DELETE' => 'catalog',
		),
		'/attributes'                                    => array(
			'GET'  => 'catalog',
			'POST' => 'catalog',
		),
		'/attributes/(?P<id>\d+)'                        => array(
			'GET'    => 'catalog',
			'PATCH'  => 'catalog',
			'DELETE' => 'catalog',
		),
		'/attributes/(?P<id>\d+)/terms'                  => array(
			'GET'  => 'catalog',
			'POST' => 'catalog',
		),
		'/attributes/(?P<id>\d+)/terms/(?P<term_id>\d+)' => array(
			'GET'    => 'catalog',
			'PATCH'  => 'catalog',
			'DELETE' => 'catalog',
		),
		'/media'                                         => array(
			'GET'  => 'media',
			'POST' => 'media',
		),
		'/media/(?P<id>\d+)'                             => array(
			'GET'    => 'media',
			'DELETE' => 'media',
		),
		'/auth/login'                                    => array( 'POST' => 'open' ),
		'/auth/refresh'                                  => array( 'POST' => 'open' ),
		'/auth/logout'                                   => array( 'POST' => 'session' ),
		'/auth/sessions'                                 => array( 'GET' => 'access' ),
		'/auth/sessions/(?P<id>[a-f0-9]{32})'            => array( 'DELETE' => 'access' ),
		'/auth/sessions/revoke-others'                   => array( 'POST' => 'access' ),
		'/users'                                         => array( 'GET' => 'members' ),
		'/users/me'                                      => array(
			'GET'   => 'access',
			'PATCH' => 'access',
		),
		'/users/(?P<id>\d+)'                             => array(
			'GET'    => 'members',
			'DELETE' => 'members',
		),
		'/users/(?P<id>\d+)/role'                        => array( 'PATCH' => 'members' ),
		'/users/(?P<id>\d+)/status'                      => array( 'PATCH' => 'members' ),
		'/invitations'                                   => array(
			'GET'  => 'members',
			'POST' => 'members',
		),
		'/invitations/(?P<id>\d+)'                       => array(
			'GET'    => 'members',
			'DELETE' => 'members',
		),
		'/invitations/(?P<id>\d+)/resend'                => array( 'POST' => 'members' ),
		'/invitations/(?P<id>\d+)/accept'                => array( 'POST' => 'signed_in' ),
		'/settings'                                      => array(
			'GET'   => 'settings',
			'PATCH' => 'settings',
		),
		'/system/status'                                 => array( 'GET' => 'access' ),
	);

	/** Levels a Collaborator holds. */
	private const COLLABORATOR_LEVELS = array( 'access', 'catalog', 'media' );

	/**
	 * Every route registered in the namespace, and only those, is classified.
	 */
	public function test_every_route_is_classified(): void {
		$registered = array();
		foreach ( rest_get_server()->get_routes( 'madacommerce/v1' ) as $route => $handlers ) {
			$path = substr( $route, strlen( '/madacommerce/v1' ) );
			if ( '' === $path ) {
				continue; // The namespace index, public in every WordPress namespace.
			}
			foreach ( $handlers as $handler ) {
				foreach ( array_keys( $handler['methods'] ) as $method ) {
					$registered[ $path ][ $method ] = true;
				}
			}
		}

		$classified = array_map( fn( array $methods ) => array_fill_keys( array_keys( $methods ), true ), self::ROUTES );
		ksort( $registered );
		ksort( $classified );

		$this->assertSame( $classified, $registered );
	}

	/**
	 * Protected routes, with their level.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function protected_routes(): array {
		$cases = array();
		foreach ( self::ROUTES as $route => $methods ) {
			foreach ( $methods as $method => $level ) {
				if ( 'open' !== $level ) {
					$cases[ "$method $route" ] = array( $method, $route, $level );
				}
			}
		}

		return $cases;
	}

	/**
	 * A visitor is asked to authenticate, on every protected route.
	 *
	 * @dataProvider protected_routes
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route pattern.
	 */
	public function test_visitors_must_authenticate( string $method, string $route ): void {
		wp_set_current_user( 0 );

		$this->assertDenied( 401, 'authentication_failed', $method, $route );
	}

	/**
	 * A WordPress administrator without a shop role is refused: being administrator gives no MadaCommerce access.
	 *
	 * @dataProvider protected_routes
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route pattern.
	 * @param string $level  Level of the route.
	 */
	public function test_administrators_without_a_role_are_refused( string $method, string $route, string $level ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertRefused( $method, $route, $level, 'forbidden' );
	}

	/**
	 * A deactivated Owner keeps no access.
	 *
	 * @dataProvider protected_routes
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route pattern.
	 * @param string $level  Level of the route.
	 */
	public function test_deactivated_members_are_refused( string $method, string $route, string $level ): void {
		$this->act_as_member( Roles::OWNER, Roles::STATUS_INACTIVE );

		$this->assertRefused( $method, $route, $level, 'account_disabled' );
	}

	/**
	 * A Collaborator reaches the catalogue, the images and their own account, never the settings or the members.
	 *
	 * @dataProvider protected_routes
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route pattern.
	 * @param string $level  Level of the route.
	 */
	public function test_collaborators_reach_their_routes_only( string $method, string $route, string $level ): void {
		$this->act_as_member( Roles::COLLABORATOR );

		if ( in_array( $level, self::COLLABORATOR_LEVELS, true ) || 'signed_in' === $level ) {
			$this->assertAllowed( $method, $route );
		} elseif ( 'session' === $level ) {
			$this->assertDenied( 401, 'authentication_failed', $method, $route );
		} else {
			$this->assertDenied( 403, 'forbidden', $method, $route );
		}
	}

	/**
	 * An Owner reaches every route that does not need a mobile session.
	 *
	 * @dataProvider protected_routes
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route pattern.
	 * @param string $level  Level of the route.
	 */
	public function test_owners_reach_every_route( string $method, string $route, string $level ): void {
		$this->act_as_member( Roles::OWNER );

		if ( 'session' === $level ) {
			$this->assertDenied( 401, 'authentication_failed', $method, $route );
		} else {
			$this->assertAllowed( $method, $route );
		}
	}

	/**
	 * A caller refused for their account is refused on every route, except those any logged-in account may call.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route pattern.
	 * @param string $level  Level of the route.
	 * @param string $code   Expected error code.
	 */
	private function assertRefused( string $method, string $route, string $level, string $code ): void {
		if ( 'signed_in' === $level ) {
			$this->assertAllowed( $method, $route );
		} elseif ( 'session' === $level ) {
			$this->assertDenied( 401, 'authentication_failed', $method, $route );
		} else {
			$this->assertDenied( 403, $code, $method, $route );
		}
	}

	/**
	 * The permission refuses the request.
	 *
	 * @param int    $status HTTP status.
	 * @param string $code   Error code.
	 * @param string $method HTTP method.
	 * @param string $route  Route pattern.
	 */
	private function assertDenied( int $status, string $code, string $method, string $route ): void {
		$this->assertApiError( $status, $code, $this->call( $method, $route ) );
	}

	/**
	 * The permission lets the request through: whatever the handler answers next (a missing resource, an invalid body,
	 * a missing ETag), it is not a refusal of the caller.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route pattern.
	 */
	private function assertAllowed( string $method, string $route ): void {
		$response = $this->call( $method, $route );
		$code     = $response->get_data()['code'] ?? '';

		$this->assertNotContains(
			$code,
			array( 'authentication_failed', 'forbidden', 'account_disabled', 'rest_forbidden' ),
			"$method $route: " . wp_json_encode( $response->get_data() )
		);
	}

	/**
	 * Calls a route with made-up IDs and an empty body.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route pattern.
	 * @return \WP_REST_Response
	 */
	private function call( string $method, string $route ): \WP_REST_Response {
		$path = preg_replace(
			array( '/\(\?P<id>\[a-f0-9\]\{32\}\)/', '/\(\?P<[a-z_]+>\\\\d\+\)/' ),
			array( str_repeat( 'a', 32 ), '999999' ),
			$route
		);

		return $this->api( $method, $path, 'GET' === $method ? null : array() );
	}
}
