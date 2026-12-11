<?php
/**
 * Mobile sessions.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Auth;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Users\Member_Repository;
use MadaCommerce\Users\Member_Service;
use WP_User;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Logs the mobile app in with opaque tokens, rotates them, and revokes sessions.
 *
 * Tokens have the format `{session_id}.{secret}`: the session is found by its ID, then the hash of the secret is
 * compared in constant time. Access tokens last 15 minutes, refresh tokens 30 days from their last use, and each
 * refresh replaces both.
 *
 * A refresh token that was already replaced revokes its session, except during 30 seconds after the rotation, when
 * the same new pair is returned again: a response lost on the network must not log the merchant out. To return it
 * without storing tokens in clear, the pair is encrypted with a key derived from the old refresh token, which only
 * its holder has.
 *
 * @since 0.1.0
 */
final class Session_Service {

	public const ACCESS_LIFETIME   = 15 * MINUTE_IN_SECONDS;
	public const REFRESH_LIFETIME  = 30 * DAY_IN_SECONDS;
	public const RECOVERY_WINDOW   = 30;
	public const ACTIVITY_INTERVAL = 5 * MINUTE_IN_SECONDS;

	/**
	 * How long revoked sessions are kept, to explain why their tokens are refused.
	 */
	public const REVOKED_RETENTION = 7 * DAY_IN_SECONDS;

	/**
	 * Replaced refresh tokens remembered per session to detect their reuse.
	 */
	private const REMEMBERED_TOKENS = 5;

	public const DEVICE_TYPES = array( 'android', 'ios', 'other' );

	public const REASON_LOGOUT           = 'logout';
	public const REASON_USER             = 'user';
	public const REASON_REPLAY           = 'replay';
	public const REASON_DEACTIVATED      = 'deactivated';
	public const REASON_REVOKED          = 'revoked';
	public const REASON_PASSWORD_CHANGED = 'password_changed';

	/**
	 * Session repository.
	 *
	 * @var Session_Repository
	 */
	private Session_Repository $sessions;

	/**
	 * Member repository.
	 *
	 * @var Member_Repository
	 */
	private Member_Repository $members;

	/**
	 * Member service, which describes the user in token responses.
	 *
	 * @var Member_Service
	 */
	private Member_Service $member_service;

	/**
	 * Rate limiter.
	 *
	 * @var Rate_Limiter
	 */
	private Rate_Limiter $limiter;

	/**
	 * Constructor.
	 *
	 * @param Session_Repository $sessions       Session repository.
	 * @param Member_Repository  $members        Member repository.
	 * @param Member_Service     $member_service Member service.
	 * @param Rate_Limiter       $limiter        Rate limiter.
	 */
	public function __construct( Session_Repository $sessions, Member_Repository $members, Member_Service $member_service, Rate_Limiter $limiter ) {
		$this->sessions       = $sessions;
		$this->members        = $members;
		$this->member_service = $member_service;
		$this->limiter        = $limiter;
	}

	/*
	|--------------------------------------------------------------------------
	| Login and refresh
	|--------------------------------------------------------------------------
	*/

	/**
	 * Checks the credentials of an active member and opens a session.
	 *
	 * The answer to wrong credentials never tells whether the address exists. Failures are limited per account and
	 * address, per account and per address; a successful login clears the account counters.
	 *
	 * @param array<string, mixed> $input Request fields: `email`, `password`, optional `device_type` and `device_name`.
	 * @param string               $ip    Client address.
	 * @return array<string, mixed> Tokens and user.
	 * @throws Business_Error When the login is refused.
	 */
	public function login( array $input, string $ip ): array {
		$errors = array();
		foreach ( array( 'email', 'password' ) as $field ) {
			if ( ! is_string( $input[ $field ] ?? null ) || '' === trim( $input[ $field ] ) ) {
				$errors[ $field ][] = __( 'This field is required.', 'mada-commerce' );
			}
		}
		$device = $this->device( $input, $errors );

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		$account = strtolower( trim( $input['email'] ) );
		$keys    = array(
			Rate_Limiter::LOGIN_ACCOUNT_IP => $account . '|' . $ip,
			Rate_Limiter::LOGIN_ACCOUNT    => $account,
			Rate_Limiter::LOGIN_IP         => $ip,
		);

		$wait = 0;
		foreach ( $keys as $scope => $key ) {
			$wait = max( $wait, $this->limiter->retry_after( $scope, $key ) );
		}
		if ( $wait > 0 ) {
			throw Business_Error::rate_limited( $wait );
		}

		$user = wp_authenticate( trim( $input['email'] ), $input['password'] );

		if ( ! $user instanceof WP_User ) {
			foreach ( $keys as $scope => $key ) {
				$this->limiter->hit( $scope, $key );
			}

			throw Business_Error::authentication_failed( __( 'Incorrect email or password.', 'mada-commerce' ) );
		}

		$this->limiter->reset( Rate_Limiter::LOGIN_ACCOUNT_IP, $keys[ Rate_Limiter::LOGIN_ACCOUNT_IP ] );
		$this->limiter->reset( Rate_Limiter::LOGIN_ACCOUNT, $account );

		if ( null === $this->members->role( (int) $user->ID ) ) {
			throw Business_Error::forbidden( __( 'This account has no access to the shop.', 'mada-commerce' ) );
		}
		$this->assert_active_member( (int) $user->ID );

		$now     = time();
		$session = array(
			'id'                      => bin2hex( random_bytes( 16 ) ),
			'created'                 => $now,
			'last_activity'           => $now,
			'device_type'             => $device['device_type'],
			'device_name'             => $device['device_name'],
			'previous_refresh_hashes' => array(),
			'rotated_at'              => 0,
			'recovery'                => null,
			'revoked_at'              => null,
			'revoked_reason'          => null,
		);

		list( $session, $tokens ) = self::issue( $session );
		$this->sessions->save( (int) $user->ID, $session );

		/**
		 * Fires after a member logs in from the mobile app.
		 *
		 * @since 0.1.0
		 *
		 * @param WP_User $user       User.
		 * @param string  $session_id Session ID.
		 */
		do_action( 'madacommerce_mobile_login', $user, $session['id'] );

		return $this->token_response( (int) $user->ID, $tokens );
	}

	/**
	 * Replaces a refresh token with a new pair of tokens. One refresh runs at a time per session.
	 *
	 * @param array<string, mixed> $input Request fields: `refresh_token`.
	 * @param string               $ip    Client address.
	 * @return array<string, mixed> Tokens and user.
	 * @throws Business_Error When the token is refused.
	 */
	public function refresh( array $input, string $ip ): array {
		$wait = $this->limiter->retry_after( Rate_Limiter::REFRESH_IP, $ip );
		if ( $wait > 0 ) {
			throw Business_Error::rate_limited( $wait );
		}

		list( $id, $secret ) = self::parse( is_string( $input['refresh_token'] ?? null ) ? $input['refresh_token'] : '' );

		if ( '' === $id ) {
			$this->limiter->hit( Rate_Limiter::REFRESH_IP, $ip );
			throw Business_Error::authentication_failed();
		}

		if ( ! $this->sessions->lock( $id ) ) {
			throw Business_Error::rate_limited( 1 );
		}

		try {
			return $this->refresh_locked( $id, $secret, $ip );
		} finally {
			$this->sessions->unlock( $id );
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Access tokens
	|--------------------------------------------------------------------------
	*/

	/**
	 * Checks an access token.
	 *
	 * An expired access token answers `authentication_failed`: the app refreshes it. A revoked or expired session
	 * answers why, so that the app asks to log in again.
	 *
	 * @param string $token Access token.
	 * @return array{0: int, 1: string} User ID and session ID.
	 * @throws Business_Error When the token is refused.
	 */
	public function authenticate( string $token ): array {
		list( $id, $secret ) = self::parse( $token );
		$found               = '' === $id ? null : $this->sessions->find( $id );

		if ( null === $found ) {
			throw Business_Error::authentication_failed();
		}

		list( $user_id, $session ) = $found;
		$this->assert_usable( $session );

		if ( ! hash_equals( (string) $session['access_hash'], self::hash( $secret ) ) || $session['access_expires'] <= time() ) {
			throw Business_Error::authentication_failed();
		}

		$this->assert_member_or_revoke( $user_id, $id );
		$this->touch( $user_id, $id, (int) $session['last_activity'] );

		return array( $user_id, $id );
	}

	/*
	|--------------------------------------------------------------------------
	| Sessions
	|--------------------------------------------------------------------------
	*/

	/**
	 * Lists the active sessions of a user, most recently used first.
	 *
	 * @param int         $user_id    User ID.
	 * @param string|null $current_id Session of the request, if any.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_sessions( int $user_id, ?string $current_id ): array {
		$sessions = array_filter( $this->sessions->for_user( $user_id ), array( self::class, 'is_active' ) );
		usort( $sessions, static fn( array $a, array $b ): int => $b['last_activity'] <=> $a['last_activity'] );

		return array_map(
			static fn( array $session ): array => array(
				'id'               => $session['id'],
				'device_type'      => $session['device_type'],
				'device_name'      => $session['device_name'],
				'created_at'       => self::date( $session['created'] ),
				'last_activity_at' => self::date( $session['last_activity'] ),
				'expires_at'       => self::date( $session['expires'] ),
				'is_current'       => $session['id'] === $current_id,
			),
			$sessions
		);
	}

	/**
	 * Revokes one active session of a user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $id      Session ID.
	 * @param string $reason  Reason.
	 * @return void
	 * @throws Business_Error When the user has no such active session. Sessions of others are never found.
	 */
	public function revoke( int $user_id, string $id, string $reason = self::REASON_USER ): void {
		$found = $this->sessions->find( $id );

		if ( null === $found || $found[0] !== $user_id || ! self::is_active( $found[1] ) ) {
			throw Business_Error::not_found( 'session' );
		}

		$this->mark_revoked( $user_id, $id, $reason );
	}

	/**
	 * Revokes every active session of a user, except one.
	 *
	 * @param int         $user_id User ID.
	 * @param string      $reason  Reason.
	 * @param string|null $keep_id Session to keep.
	 * @return void
	 */
	public function revoke_all( int $user_id, string $reason, ?string $keep_id = null ): void {
		foreach ( $this->sessions->for_user( $user_id ) as $session ) {
			if ( $session['id'] !== $keep_id && null === $session['revoked_at'] ) {
				$this->mark_revoked( $user_id, $session['id'], $reason );
			}
		}
	}

	/**
	 * Deletes expired sessions, and revoked ones once they no longer need to explain a refusal.
	 *
	 * @return int Number of deleted sessions.
	 */
	public function cleanup(): int {
		$now     = time();
		$deleted = 0;

		foreach ( $this->sessions->all() as list( $user_id, $session ) ) {
			$expired = ( $session['expires'] ?? 0 ) <= $now;
			$old     = null !== ( $session['revoked_at'] ?? null ) && $session['revoked_at'] <= $now - self::REVOKED_RETENTION;

			if ( $expired || $old ) {
				$this->sessions->delete( $user_id, (string) $session['id'] );
				++$deleted;
			}
		}

		return $deleted;
	}

	/*
	|--------------------------------------------------------------------------
	| Internals
	|--------------------------------------------------------------------------
	*/

	/**
	 * Refresh, once the session lock is held.
	 *
	 * @param string $id     Session ID.
	 * @param string $secret Secret of the presented refresh token.
	 * @param string $ip     Client address.
	 * @return array<string, mixed>
	 * @throws Business_Error When the token is refused.
	 */
	private function refresh_locked( string $id, string $secret, string $ip ): array {
		$found = $this->sessions->find( $id );

		if ( null === $found ) {
			$this->limiter->hit( Rate_Limiter::REFRESH_IP, $ip );
			throw Business_Error::authentication_failed();
		}

		list( $user_id, $session ) = $found;
		$this->assert_usable( $session );

		$hash = self::hash( $secret );

		if ( hash_equals( (string) $session['refresh_hash'], $hash ) ) {
			$this->assert_member_or_revoke( $user_id, $id );

			$retired                  = (string) $session['refresh_hash'];
			list( $session, $tokens ) = self::issue( $session );

			$session['previous_refresh_hashes'] = array_slice( array_merge( array( $retired ), $session['previous_refresh_hashes'] ), 0, self::REMEMBERED_TOKENS );
			$session['rotated_at']              = time();
			$session['recovery']                = self::seal( $tokens, $secret );
			$session['last_activity']           = time();
			$this->sessions->save( $user_id, $session );

			return $this->token_response( $user_id, $tokens );
		}

		$previous = $session['previous_refresh_hashes'];

		// The same refresh repeated shortly after its rotation: the app did not receive the answer.
		if ( isset( $previous[0] ) && hash_equals( (string) $previous[0], $hash ) && time() - $session['rotated_at'] <= self::RECOVERY_WINDOW ) {
			$tokens = self::unseal( (string) $session['recovery'], $secret );
			if ( null !== $tokens ) {
				$this->assert_member_or_revoke( $user_id, $id );

				return $this->token_response( $user_id, $tokens );
			}
		}

		foreach ( $previous as $old ) {
			if ( hash_equals( (string) $old, $hash ) ) {
				$this->mark_revoked( $user_id, $id, self::REASON_REPLAY );

				throw Business_Error::refresh_token_reused();
			}
		}

		$this->limiter->hit( Rate_Limiter::REFRESH_IP, $ip );
		throw Business_Error::authentication_failed();
	}

	/**
	 * Gives a session a new pair of tokens.
	 *
	 * @param array<string, mixed> $session Session.
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} Updated session, and the tokens with their expiries.
	 */
	private static function issue( array $session ): array {
		$now            = time();
		$access_secret  = bin2hex( random_bytes( 32 ) );
		$refresh_secret = bin2hex( random_bytes( 32 ) );

		$session['access_hash']    = self::hash( $access_secret );
		$session['access_expires'] = $now + self::ACCESS_LIFETIME;
		$session['refresh_hash']   = self::hash( $refresh_secret );
		$session['expires']        = $now + self::REFRESH_LIFETIME;

		return array(
			$session,
			array(
				'access_token'   => $session['id'] . '.' . $access_secret,
				'access_expires' => $session['access_expires'],
				'refresh_token'  => $session['id'] . '.' . $refresh_secret,
				'expires'        => $session['expires'],
			),
		);
	}

	/**
	 * Token response, with the current role of the user.
	 *
	 * @param int                  $user_id User ID.
	 * @param array<string, mixed> $tokens  Tokens and expiries.
	 * @return array<string, mixed>
	 */
	private function token_response( int $user_id, array $tokens ): array {
		$profile = $this->member_service->get_profile( $user_id );

		return array(
			'access_token'       => $tokens['access_token'],
			'token_type'         => 'Bearer',
			'expires_in'         => max( 0, $tokens['access_expires'] - time() ),
			'refresh_token'      => $tokens['refresh_token'],
			'refresh_expires_in' => max( 0, $tokens['expires'] - time() ),
			'user'               => array(
				'id'           => $profile['id'],
				'name'         => $profile['display_name'],
				'email'        => $profile['email'],
				'role'         => $profile['role'],
				'locale'       => '' !== $profile['locale'] ? $profile['locale'] : get_locale(),
				'capabilities' => $profile['capabilities'],
			),
		);
	}

	/**
	 * Refuses a session that is revoked or expired, explaining why.
	 *
	 * @param array<string, mixed> $session Session.
	 * @return void
	 * @throws Business_Error When the session cannot be used.
	 */
	private function assert_usable( array $session ): void {
		if ( null !== $session['revoked_at'] ) {
			switch ( $session['revoked_reason'] ) {
				case self::REASON_DEACTIVATED:
					throw Business_Error::account_disabled();
				case self::REASON_REVOKED:
					throw Business_Error::access_revoked();
			}
			throw Business_Error::session_expired();
		}

		if ( $session['expires'] <= time() ) {
			throw Business_Error::session_expired();
		}
	}

	/**
	 * Refuses a user who is not, or no longer, an active member, and closes the session.
	 *
	 * @param int    $user_id User ID.
	 * @param string $id      Session ID.
	 * @return void
	 * @throws Business_Error When the user is not an active member.
	 */
	private function assert_member_or_revoke( int $user_id, string $id ): void {
		try {
			$this->assert_active_member( $user_id );
		} catch ( Business_Error $error ) {
			$this->mark_revoked( $user_id, $id, 'account_disabled' === $error->error_code() ? self::REASON_DEACTIVATED : self::REASON_REVOKED );
			throw $error;
		}
	}

	/**
	 * Refuses a user who is not an active member.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 * @throws Business_Error When the user is not an active member.
	 */
	private function assert_active_member( int $user_id ): void {
		if ( null === $this->members->role( $user_id ) ) {
			throw Business_Error::access_revoked();
		}

		if ( ! $this->members->is_active_member( $user_id ) ) {
			throw Business_Error::account_disabled();
		}
	}

	/**
	 * Marks a session revoked. Its tokens stop working at once.
	 *
	 * @param int    $user_id User ID.
	 * @param string $id      Session ID.
	 * @param string $reason  Reason.
	 * @return void
	 */
	private function mark_revoked( int $user_id, string $id, string $reason ): void {
		$locked = $this->sessions->lock( $id );

		try {
			$found = $this->sessions->find( $id );
			if ( null === $found || null !== $found[1]['revoked_at'] ) {
				return;
			}

			$session                   = $found[1];
			$session['revoked_at']     = time();
			$session['revoked_reason'] = $reason;
			$session['recovery']       = null;
			$this->sessions->save( $user_id, $session );
		} finally {
			if ( $locked ) {
				$this->sessions->unlock( $id );
			}
		}
	}

	/**
	 * Records the activity of a session, at most every five minutes. Skipped when a refresh holds the session: the
	 * activity is then recorded by the refresh itself.
	 *
	 * @param int    $user_id       User ID.
	 * @param string $id            Session ID.
	 * @param int    $last_activity Last activity of the session just read: most requests stop here, without a query.
	 * @return void
	 */
	private function touch( int $user_id, string $id, int $last_activity ): void {
		if ( time() - $last_activity < self::ACTIVITY_INTERVAL || ! $this->sessions->lock( $id, 0 ) ) {
			return;
		}

		// Read again under the lock: a refresh may have changed the session since.

		try {
			$found = $this->sessions->find( $id );
			if ( null !== $found ) {
				$found[1]['last_activity'] = time();
				$this->sessions->save( $user_id, $found[1] );
			}
		} finally {
			$this->sessions->unlock( $id );
		}
	}

	/**
	 * Validates the device fields of a login.
	 *
	 * @param array<string, mixed>    $input  Request fields.
	 * @param array<string, string[]> $errors Errors, completed by reference.
	 * @return array{device_type: string, device_name: string}
	 */
	private function device( array $input, array &$errors ): array {
		$type = $input['device_type'] ?? 'other';
		if ( ! in_array( $type, self::DEVICE_TYPES, true ) ) {
			/* translators: %s: allowed values, separated by commas. */
			$errors['device_type'][] = sprintf( __( 'Allowed values: %s.', 'mada-commerce' ), implode( ', ', self::DEVICE_TYPES ) );
			$type                    = 'other';
		}

		$name = $input['device_name'] ?? '';
		if ( null !== $name && ! is_string( $name ) ) {
			$errors['device_name'][] = __( 'This field must be text.', 'mada-commerce' );
			$name                    = '';
		}

		return array(
			'device_type' => $type,
			'device_name' => mb_substr( sanitize_text_field( (string) $name ), 0, 100 ),
		);
	}

	/**
	 * Whether a session can still be used.
	 *
	 * @param array<string, mixed> $session Session.
	 * @return bool
	 */
	private static function is_active( array $session ): bool {
		return null === $session['revoked_at'] && $session['expires'] > time();
	}

	/**
	 * Splits a token into session ID and secret.
	 *
	 * @param string $token Token.
	 * @return array{0: string, 1: string} Empty strings when the format is wrong.
	 */
	private static function parse( string $token ): array {
		if ( 1 !== preg_match( '/^([a-f0-9]{32})\.([a-f0-9]{64})\z/', $token, $matches ) ) {
			return array( '', '' );
		}

		return array( $matches[1], $matches[2] );
	}

	/**
	 * Hash of a token secret. Secrets are random and long, so a keyed fast hash is enough.
	 *
	 * @param string $secret Secret.
	 * @return string
	 */
	private static function hash( string $secret ): string {
		return hash_hmac( 'sha256', $secret, wp_salt( 'auth' ) );
	}

	/**
	 * Encrypts the new tokens with a key derived from the old refresh secret.
	 *
	 * @param array<string, mixed> $tokens     Tokens and expiries.
	 * @param string               $old_secret Secret of the replaced refresh token.
	 * @return string
	 */
	private static function seal( array $tokens, string $old_secret ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return base64_encode( $nonce . sodium_crypto_secretbox( (string) wp_json_encode( $tokens ), $nonce, self::recovery_key( $old_secret ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Stores binary ciphertext.
	}

	/**
	 * Decrypts the tokens sealed at the last rotation.
	 *
	 * @param string $sealed     Sealed tokens.
	 * @param string $old_secret Secret of the replaced refresh token.
	 * @return array<string, mixed>|null
	 */
	private static function unseal( string $sealed, string $old_secret ): ?array {
		$raw = base64_decode( $sealed, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads binary ciphertext.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::recovery_key( $old_secret )
		);

		$tokens = false === $plain ? null : json_decode( $plain, true );

		return is_array( $tokens ) ? $tokens : null;
	}

	/**
	 * Encryption key derived from a refresh secret.
	 *
	 * @param string $secret Refresh secret.
	 * @return string 32 bytes.
	 */
	private static function recovery_key( string $secret ): string {
		return hash_hmac( 'sha256', 'madacommerce-refresh-recovery', $secret, true );
	}

	/**
	 * ISO 8601 date in UTC.
	 *
	 * @param int $timestamp Timestamp.
	 * @return string
	 */
	private static function date( int $timestamp ): string {
		return gmdate( 'Y-m-d\TH:i:s\Z', $timestamp );
	}
}
