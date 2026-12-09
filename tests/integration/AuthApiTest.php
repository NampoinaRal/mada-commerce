<?php
/**
 * Mobile authentication integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Auth\Session_Repository;
use MadaCommerce\Auth\Session_Service;
use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

final class AuthApiTest extends WP_UnitTestCase {

	use ApiRequests;

	private const PASSWORD = 'correct horse battery staple';

	private int $member;

	public function set_up(): void {
		parent::set_up();
		$_SERVER['REMOTE_ADDR'] = '197.149.1.10';
		$this->member           = self::factory()->user->create(
			array(
				'user_email' => 'vendeur@example.mg',
				'user_pass'  => self::PASSWORD,
			)
		);
		Plugin::instance()->members()->save( $this->member, Roles::OWNER, Roles::STATUS_ACTIVE );
		wp_set_current_user( 0 );
	}

	public function tear_down(): void {
		unset( $_SERVER['HTTP_AUTHORIZATION'] );
		$_SERVER['REQUEST_URI'] = '/';
		remove_all_filters( 'madacommerce_rate_limits' );
		Plugin::instance()->bearer()->reset();
		parent::tear_down();
	}

	/**
	 * Sends a request through the authentication steps of the REST server.
	 */
	private function request( string $method, string $route, ?array $body = null, ?string $token = null ): WP_REST_Response {
		$path = '/madacommerce/v1' . $route;

		$_SERVER['REQUEST_URI'] = '/wp-json' . $path;
		if ( null === $token ) {
			unset( $_SERVER['HTTP_AUTHORIZATION'] );
		} else {
			$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
		}

		Plugin::instance()->bearer()->reset();
		wp_set_current_user( (int) apply_filters( 'determine_current_user', false ) );

		$error = apply_filters( 'rest_authentication_errors', null );
		if ( is_wp_error( $error ) ) {
			return rest_convert_error_to_response( $error );
		}

		$request = new WP_REST_Request( $method, $path );
		if ( null !== $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}

		return rest_ensure_response( rest_get_server()->dispatch( $request ) );
	}

	private function login( array $extra = array() ): array {
		$response = $this->request(
			'POST',
			'/auth/login',
			$extra + array(
				'email'       => 'vendeur@example.mg',
				'password'    => self::PASSWORD,
				'device_type' => 'android',
				'device_name' => 'Samsung Galaxy',
			)
		);
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $this->data( $response );
	}

	private function refresh( string $refresh_token ): WP_REST_Response {
		return $this->request( 'POST', '/auth/refresh', array( 'refresh_token' => $refresh_token ) );
	}

	private function session_id( string $token ): string {
		return strtok( $token, '.' );
	}

	private function update_session( string $id, array $changes ): void {
		$repository             = new Session_Repository();
		list( $user, $session ) = $repository->find( $id );
		$repository->save( $user, array_replace( $session, $changes ) );
	}

	/*
	 * Login.
	 */

	public function test_login_returns_tokens_and_the_user(): void {
		$response = $this->request(
			'POST',
			'/auth/login',
			array(
				'email'       => 'Vendeur@Example.mg',
				'password'    => self::PASSWORD,
				'device_type' => 'android',
				'device_name' => 'Samsung Galaxy',
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );

		$data = $this->data( $response );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{32}\.[a-f0-9]{64}$/', $data['access_token'] );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{32}\.[a-f0-9]{64}$/', $data['refresh_token'] );
		$this->assertSame( $this->session_id( $data['access_token'] ), $this->session_id( $data['refresh_token'] ) );
		$this->assertSame( 'Bearer', $data['token_type'] );
		// Computed from the clock: a second may pass between issuing and answering.
		$this->assertEqualsWithDelta( 900, $data['expires_in'], 1 );
		$this->assertEqualsWithDelta( 2592000, $data['refresh_expires_in'], 1 );
		$this->assertSame( $this->member, $data['user']['id'] );
		$this->assertSame( 'owner', $data['user']['role'] );
		$this->assertSame( 'vendeur@example.mg', $data['user']['email'] );
		$this->assertContains( 'madacommerce_manage_members', $data['user']['capabilities'] );

		$stored = wp_json_encode( get_user_meta( $this->member ) );
		$this->assertStringNotContainsString( explode( '.', $data['access_token'] )[1], $stored, 'Only hashes are stored.' );
		$this->assertStringNotContainsString( explode( '.', $data['refresh_token'] )[1], $stored, 'Only hashes are stored.' );
	}

	public function test_wrong_credentials_never_reveal_whether_the_address_exists(): void {
		$wrong_password = $this->request(
			'POST',
			'/auth/login',
			array(
				'email'    => 'vendeur@example.mg',
				'password' => 'wrong',
			)
		);
		$unknown        = $this->request(
			'POST',
			'/auth/login',
			array(
				'email'    => 'nobody@example.mg',
				'password' => 'wrong',
			)
		);

		$this->assertApiError( 401, 'authentication_failed', $wrong_password );
		$this->assertApiError( 401, 'authentication_failed', $unknown );
		$this->assertSame( $wrong_password->get_data()['message'], $unknown->get_data()['message'] );
	}

	public function test_only_active_members_can_log_in(): void {
		$customer = self::factory()->user->create(
			array(
				'user_email' => 'client@example.mg',
				'user_pass'  => self::PASSWORD,
			)
		);
		$this->assertApiError(
			403,
			'forbidden',
			$this->request(
				'POST',
				'/auth/login',
				array(
					'email'    => 'client@example.mg',
					'password' => self::PASSWORD,
				)
			)
		);

		Plugin::instance()->members()->save( $customer, Roles::COLLABORATOR, Roles::STATUS_INACTIVE );
		$this->assertApiError(
			403,
			'account_disabled',
			$this->request(
				'POST',
				'/auth/login',
				array(
					'email'    => 'client@example.mg',
					'password' => self::PASSWORD,
				)
			)
		);
		$this->assertSame( array(), ( new Session_Repository() )->for_user( $customer ) );
	}

	public function test_login_fields_are_validated(): void {
		$response = $this->request( 'POST', '/auth/login', array( 'device_type' => 'windows-phone' ) );

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertEqualsCanonicalizing( array( 'email', 'password', 'device_type' ), array_keys( $response->get_data()['data']['errors'] ) );
	}

	public function test_failed_logins_are_limited_per_account_and_address(): void {
		$attempt = fn( string $password ): WP_REST_Response => $this->request(
			'POST',
			'/auth/login',
			array(
				'email'    => 'vendeur@example.mg',
				'password' => $password,
			)
		);

		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertApiError( 401, 'authentication_failed', $attempt( 'wrong' ) );
		}

		$locked = $attempt( self::PASSWORD );
		$this->assertApiError( 429, 'rate_limited', $locked );
		$this->assertSame( '60', $locked->get_headers()['Retry-After'], 'The first lock lasts one minute.' );
		$this->assertSame( 60, $locked->get_data()['data']['retry_after'] );

		$_SERVER['REMOTE_ADDR'] = '197.149.1.11';
		$this->assertSame( 200, $attempt( self::PASSWORD )->get_status(), 'Another address is not locked: an attacker cannot lock the merchant out.' );
	}

	public function test_successful_login_clears_the_failures(): void {
		$attempt = fn( string $password ): int => $this->request(
			'POST',
			'/auth/login',
			array(
				'email'    => 'vendeur@example.mg',
				'password' => $password,
			)
		)->get_status();

		for ( $i = 0; $i < 4; $i++ ) {
			$attempt( 'wrong' );
		}
		$this->assertSame( 200, $attempt( self::PASSWORD ) );

		for ( $i = 0; $i < 4; $i++ ) {
			$this->assertSame( 401, $attempt( 'wrong' ) );
		}
	}

	/*
	 * Access tokens.
	 */

	public function test_access_token_authenticates_madacommerce_routes_only(): void {
		$tokens = $this->login();

		$this->assertSame( 200, $this->request( 'GET', '/products', null, $tokens['access_token'] )->get_status() );
		$this->assertSame( $this->member, get_current_user_id() );

		$_SERVER['REQUEST_URI']        = '/wp-json/wp/v2/users/me';
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $tokens['access_token'];
		$this->assertFalse( apply_filters( 'determine_current_user', false ), 'A token never opens the rest of WordPress.' );
	}

	public function test_invalid_and_expired_access_tokens_are_refused(): void {
		$tokens = $this->login();

		$this->assertApiError( 401, 'authentication_failed', $this->request( 'GET', '/products', null, 'garbage' ) );
		$this->assertApiError( 401, 'authentication_failed', $this->request( 'GET', '/products', null, $tokens['refresh_token'] ), 'A refresh token is not an access token.' );

		$this->update_session( $this->session_id( $tokens['access_token'] ), array( 'access_expires' => time() - 1 ) );
		$this->assertApiError( 401, 'authentication_failed', $this->request( 'GET', '/products', null, $tokens['access_token'] ), 'The app refreshes on authentication_failed.' );
	}

	public function test_last_activity_is_written_at_most_every_five_minutes(): void {
		$tokens = $this->login();
		$id     = $this->session_id( $tokens['access_token'] );

		$this->update_session( $id, array( 'last_activity' => time() - 60 ) );
		$this->request( 'GET', '/products', null, $tokens['access_token'] );
		$this->assertSame( time() - 60, ( new Session_Repository() )->find( $id )[1]['last_activity'] );

		$this->update_session( $id, array( 'last_activity' => time() - 301 ) );
		$this->request( 'GET', '/products', null, $tokens['access_token'] );
		$this->assertEqualsWithDelta( time(), ( new Session_Repository() )->find( $id )[1]['last_activity'], 2 );
	}

	/*
	 * Refresh.
	 */

	public function test_refresh_rotates_both_tokens(): void {
		$first  = $this->login();
		$second = $this->data( $this->refresh( $first['refresh_token'] ) );

		$this->assertNotSame( $first['access_token'], $second['access_token'] );
		$this->assertNotSame( $first['refresh_token'], $second['refresh_token'] );
		$this->assertSame( 'owner', $second['user']['role'] );

		$this->assertApiError( 401, 'authentication_failed', $this->request( 'GET', '/products', null, $first['access_token'] ) );
		$this->assertSame( 200, $this->request( 'GET', '/products', null, $second['access_token'] )->get_status() );
	}

	public function test_repeated_refresh_within_the_recovery_window_returns_the_same_pair(): void {
		$first  = $this->login();
		$second = $this->data( $this->refresh( $first['refresh_token'] ) );

		$again = $this->data( $this->refresh( $first['refresh_token'] ) );

		$this->assertSame( $second['access_token'], $again['access_token'] );
		$this->assertSame( $second['refresh_token'], $again['refresh_token'] );
		$this->assertSame( 200, $this->request( 'GET', '/products', null, $again['access_token'] )->get_status(), 'No new rotation, no revocation.' );
	}

	public function test_replayed_refresh_token_revokes_the_session(): void {
		$first  = $this->login();
		$second = $this->data( $this->refresh( $first['refresh_token'] ) );
		$this->update_session( $this->session_id( $first['refresh_token'] ), array( 'rotated_at' => time() - Session_Service::RECOVERY_WINDOW - 1 ) );

		$this->assertApiError( 401, 'refresh_token_reused', $this->refresh( $first['refresh_token'] ) );

		$this->assertApiError( 401, 'session_expired', $this->request( 'GET', '/products', null, $second['access_token'] ) );
		$this->assertApiError( 401, 'session_expired', $this->refresh( $second['refresh_token'] ) );
	}

	public function test_older_refresh_tokens_are_also_detected(): void {
		$first  = $this->login();
		$second = $this->data( $this->refresh( $first['refresh_token'] ) );
		$this->data( $this->refresh( $second['refresh_token'] ) );

		$this->assertApiError( 401, 'refresh_token_reused', $this->refresh( $first['refresh_token'] ) );
	}

	public function test_a_refresh_waits_for_the_one_in_progress(): void {
		global $wpdb;

		$tokens = $this->login();
		$other  = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$name   = 'mc_' . substr( md5( $wpdb->prefix ), 0, 8 ) . '_' . $this->session_id( $tokens['refresh_token'] );
		$other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) );

		$response = $this->refresh( $tokens['refresh_token'] );

		$other->get_var( $other->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		$this->assertApiError( 429, 'rate_limited', $response, 'A refresh never runs while another one holds the session.' );
		$this->assertSame( 200, $this->refresh( $tokens['refresh_token'] )->get_status(), 'The token is still valid afterwards.' );
	}

	public function test_invalid_refresh_tokens_are_limited_per_address(): void {
		add_filter(
			'madacommerce_rate_limits',
			static fn( array $limits ): array => array_replace( $limits, array( 'refresh_ip' => array( 'limit' => 3 ) ) )
		);

		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertApiError( 401, 'authentication_failed', $this->refresh( str_repeat( 'a', 32 ) . '.' . str_repeat( 'b', 64 ) ) );
		}

		$this->assertApiError( 429, 'rate_limited', $this->refresh( 'anything' ) );
	}

	/*
	 * Logout and sessions.
	 */

	public function test_logout_ends_the_session(): void {
		$tokens = $this->login();

		$this->assertSame( 204, $this->request( 'POST', '/auth/logout', null, $tokens['access_token'] )->get_status() );

		$this->assertApiError( 401, 'session_expired', $this->request( 'GET', '/products', null, $tokens['access_token'] ) );
		$this->assertApiError( 401, 'session_expired', $this->refresh( $tokens['refresh_token'] ) );
	}

	public function test_logout_needs_a_token(): void {
		wp_set_current_user( $this->member );
		$this->assertApiError( 401, 'authentication_failed', $this->api( 'POST', '/auth/logout' ) );
	}

	public function test_sessions_are_listed_and_revoked_by_their_owner(): void {
		$phone  = $this->login();
		$tablet = $this->login(
			array(
				'device_type' => 'ios',
				'device_name' => 'iPad',
			)
		);

		$sessions = $this->data( $this->request( 'GET', '/auth/sessions', null, $phone['access_token'] ) );
		$this->assertCount( 2, $sessions );
		$current = array_values( array_filter( $sessions, static fn( array $s ): bool => $s['is_current'] ) );
		$this->assertSame( $this->session_id( $phone['access_token'] ), $current[0]['id'] );
		$this->assertSame( array( 'id', 'device_type', 'device_name', 'created_at', 'last_activity_at', 'expires_at', 'is_current' ), array_keys( $sessions[0] ) );

		$this->assertSame( 204, $this->request( 'DELETE', '/auth/sessions/' . $this->session_id( $tablet['access_token'] ), null, $phone['access_token'] )->get_status() );
		$this->assertApiError( 401, 'session_expired', $this->request( 'GET', '/products', null, $tablet['access_token'] ) );
		$this->assertCount( 1, $this->data( $this->request( 'GET', '/auth/sessions', null, $phone['access_token'] ) ) );
	}

	public function test_sessions_of_others_are_never_found(): void {
		$mine  = $this->login();
		$other = self::factory()->user->create(
			array(
				'user_email' => 'autre@example.mg',
				'user_pass'  => self::PASSWORD,
			)
		);
		Plugin::instance()->members()->save( $other, Roles::COLLABORATOR, Roles::STATUS_ACTIVE );
		$theirs = $this->login(
			array(
				'email' => 'autre@example.mg',
			)
		);

		$this->assertApiError( 404, 'session_not_found', $this->request( 'DELETE', '/auth/sessions/' . $this->session_id( $theirs['access_token'] ), null, $mine['access_token'] ) );
		$this->assertSame( 200, $this->request( 'GET', '/products', null, $theirs['access_token'] )->get_status() );
	}

	public function test_revoke_others_keeps_the_current_session(): void {
		$phone  = $this->login();
		$tablet = $this->login();
		$laptop = $this->login();

		$this->assertSame( 204, $this->request( 'POST', '/auth/sessions/revoke-others', null, $phone['access_token'] )->get_status() );

		$this->assertSame( 200, $this->request( 'GET', '/products', null, $phone['access_token'] )->get_status() );
		$this->assertApiError( 401, 'session_expired', $this->request( 'GET', '/products', null, $tablet['access_token'] ) );
		$this->assertApiError( 401, 'session_expired', $this->refresh( $laptop['refresh_token'] ) );
	}

	/*
	 * Lifecycle.
	 */

	public function test_deactivation_and_revocation_end_the_sessions_with_their_reason(): void {
		$tokens = $this->login();
		$owner  = self::factory()->user->create();
		Plugin::instance()->members()->save( $owner, Roles::OWNER, Roles::STATUS_ACTIVE );

		Plugin::instance()->member_service()->change_status( $owner, $this->member, Roles::STATUS_INACTIVE );
		$this->assertApiError( 403, 'account_disabled', $this->request( 'GET', '/products', null, $tokens['access_token'] ) );
		$this->assertApiError( 403, 'account_disabled', $this->refresh( $tokens['refresh_token'] ) );

		Plugin::instance()->member_service()->change_status( $owner, $this->member, Roles::STATUS_ACTIVE );
		$tokens = $this->login();
		Plugin::instance()->member_service()->revoke( $owner, $this->member );
		$this->assertApiError( 403, 'access_revoked', $this->request( 'GET', '/products', null, $tokens['access_token'] ) );
	}

	public function test_password_change_ends_every_session(): void {
		$reset = $this->login();
		do_action( 'after_password_reset', get_userdata( $this->member ), 'new password' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$this->assertApiError( 401, 'session_expired', $this->request( 'GET', '/products', null, $reset['access_token'] ) );

		$profile = $this->login();
		wp_update_user(
			array(
				'ID'        => $this->member,
				'user_pass' => 'another new password',
			)
		);
		$this->assertApiError( 401, 'session_expired', $this->request( 'GET', '/products', null, $profile['access_token'] ) );
	}

	public function test_other_profile_changes_and_hash_upgrades_keep_the_sessions(): void {
		$tokens = $this->login();

		wp_update_user(
			array(
				'ID'         => $this->member,
				'first_name' => 'Hery',
			)
		);
		wp_set_password( self::PASSWORD, $this->member );

		$this->assertSame( 200, $this->request( 'GET', '/products', null, $tokens['access_token'] )->get_status() );
	}

	public function test_cleanup_removes_expired_and_old_revoked_sessions(): void {
		$active  = $this->session_id( $this->login()['access_token'] );
		$expired = $this->session_id( $this->login()['access_token'] );
		$old     = $this->session_id( $this->login()['access_token'] );
		$recent  = $this->session_id( $this->login()['access_token'] );

		$this->update_session( $expired, array( 'expires' => time() - 1 ) );
		$this->update_session(
			$old,
			array(
				'revoked_at'     => time() - Session_Service::REVOKED_RETENTION - 1,
				'revoked_reason' => 'logout',
			)
		);
		$this->update_session(
			$recent,
			array(
				'revoked_at'     => time() - 60,
				'revoked_reason' => 'logout',
			)
		);

		do_action( 'madacommerce_cleanup_sessions' );

		$left = array_column( ( new Session_Repository() )->for_user( $this->member ), 'id' );
		$this->assertEqualsCanonicalizing( array( $active, $recent ), $left );
	}

	public function test_media_uploads_are_limited_per_member(): void {
		add_filter(
			'madacommerce_rate_limits',
			static fn( array $limits ): array => array_replace( $limits, array( 'media_user' => array( 'limit' => 2 ) ) )
		);
		wp_set_current_user( $this->member );

		$this->assertApiError( 422, 'validation_error', $this->api( 'POST', '/media' ) );
		$this->assertApiError( 422, 'validation_error', $this->api( 'POST', '/media' ) );

		$limited = $this->api( 'POST', '/media' );
		$this->assertApiError( 429, 'rate_limited', $limited );
		$this->assertArrayHasKey( 'Retry-After', $limited->get_headers() );
	}
}
