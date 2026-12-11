<?php
/**
 * Rate limiting.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Auth;

defined( 'ABSPATH' ) || exit;

/**
 * Counts attempts per scope and key, and locks the key for a while when its limit is reached.
 *
 * Light protection against abuse, stored in transients. A progressive scope locks longer after each lockout
 * (1, 2, 4… minutes, up to its maximum); the others stay locked until their window ends. Accounts are never disabled.
 *
 * Limits can be changed with the `madacommerce_rate_limits` filter.
 *
 * @since 0.1.0
 */
class Rate_Limiter {

	public const LOGIN_ACCOUNT_IP = 'login_account_ip';
	public const LOGIN_ACCOUNT    = 'login_account';
	public const LOGIN_IP         = 'login_ip';
	public const REFRESH_IP       = 'refresh_ip';
	public const MEDIA_USER       = 'media_user';

	/**
	 * Default limits: attempts per window (seconds), and for progressive scopes the first and the longest lock.
	 *
	 * The per-IP limits are high on purpose: Malagasy mobile carriers put many customers behind one address.
	 */
	private const DEFAULTS = array(
		self::LOGIN_ACCOUNT_IP => array(
			'limit'       => 5,
			'window'      => 15 * MINUTE_IN_SECONDS,
			'progressive' => true,
			'first_lock'  => MINUTE_IN_SECONDS,
			'max_lock'    => 30 * MINUTE_IN_SECONDS,
		),
		self::LOGIN_ACCOUNT    => array(
			'limit'       => 20,
			'window'      => HOUR_IN_SECONDS,
			'progressive' => true,
			'first_lock'  => 5 * MINUTE_IN_SECONDS,
			'max_lock'    => HOUR_IN_SECONDS,
		),
		self::LOGIN_IP         => array(
			'limit'       => 60,
			'window'      => 15 * MINUTE_IN_SECONDS,
			'progressive' => false,
		),
		self::REFRESH_IP       => array(
			'limit'       => 30,
			'window'      => 15 * MINUTE_IN_SECONDS,
			'progressive' => false,
		),
		self::MEDIA_USER       => array(
			'limit'       => 60,
			'window'      => 10 * MINUTE_IN_SECONDS,
			'progressive' => false,
		),
	);

	/**
	 * Seconds to wait before the key may try again, 0 when it may.
	 *
	 * @param string $scope Scope.
	 * @param string $key   Key, for example an address or a user ID.
	 * @return int
	 */
	public function retry_after( string $scope, string $key ): int {
		$state = $this->state( $scope, $key );

		return max( 0, $state['locked_until'] - time() );
	}

	/**
	 * Records an attempt, and locks the key when it reaches the limit.
	 *
	 * @param string $scope Scope.
	 * @param string $key   Key.
	 * @return void
	 */
	public function hit( string $scope, string $key ): void {
		$limits = $this->limits( $scope );
		$state  = $this->state( $scope, $key );
		$now    = time();

		if ( $now >= $state['window_start'] + $limits['window'] ) {
			$state['window_start'] = $now;
			$state['count']        = 0;
		}

		++$state['count'];

		if ( $state['count'] >= $limits['limit'] ) {
			++$state['lockouts'];
			$state['count']        = 0;
			$state['locked_until'] = $limits['progressive']
				? $now + (int) min( $limits['first_lock'] * 2 ** ( $state['lockouts'] - 1 ), $limits['max_lock'] )
				: $state['window_start'] + $limits['window'];
		}

		// Lockouts are remembered for a day, so that the next lock is longer.
		set_transient( self::transient( $scope, $key ), $state, DAY_IN_SECONDS );
	}

	/**
	 * Forgets the attempts of a key.
	 *
	 * @param string $scope Scope.
	 * @param string $key   Key.
	 * @return void
	 */
	public function reset( string $scope, string $key ): void {
		delete_transient( self::transient( $scope, $key ) );
	}

	/**
	 * Limits of a scope.
	 *
	 * @param string $scope Scope.
	 * @return array{limit: int, window: int, progressive: bool, first_lock?: int, max_lock?: int}
	 */
	private function limits( string $scope ): array {
		/**
		 * Filters the rate limits.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, array<string, int|bool>> $limits Scope => `limit` (attempts), `window` (seconds),
		 *                                                       `progressive`, and for progressive scopes
		 *                                                       `first_lock` and `max_lock` (seconds).
		 */
		$all = apply_filters( 'madacommerce_rate_limits', self::DEFAULTS );

		return array_replace( self::DEFAULTS[ $scope ], is_array( $all[ $scope ] ?? null ) ? $all[ $scope ] : array() );
	}

	/**
	 * Current state of a key.
	 *
	 * @param string $scope Scope.
	 * @param string $key   Key.
	 * @return array{count: int, window_start: int, locked_until: int, lockouts: int}
	 */
	private function state( string $scope, string $key ): array {
		$state = get_transient( self::transient( $scope, $key ) );

		return array_replace(
			array(
				'count'        => 0,
				'window_start' => 0,
				'locked_until' => 0,
				'lockouts'     => 0,
			),
			is_array( $state ) ? $state : array()
		);
	}

	/**
	 * Transient name of a key. The key is hashed: addresses and IPs are not stored in clear.
	 *
	 * @param string $scope Scope.
	 * @param string $key   Key.
	 * @return string
	 */
	private static function transient( string $scope, string $key ): string {
		return 'madacommerce_rl_' . substr( hash_hmac( 'sha256', $scope . '|' . $key, wp_salt( 'nonce' ) ), 0, 32 );
	}
}
