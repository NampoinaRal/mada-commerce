<?php
/**
 * Mobile session storage.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Auth;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Sessions are read from the database on purpose: a cached copy could accept a revoked or rotated token.

/**
 * Stores mobile sessions in user meta, one entry per session (`_madacommerce_session_{id}`).
 *
 * A session record is an array with `id`, `created`, `expires`, `last_activity`, `device_type`, `device_name`,
 * `refresh_hash`, `access_hash`, `access_expires`, `previous_refresh_hashes`, `rotated_at`, `recovery`, `revoked_at`
 * and `revoked_reason`. Times are Unix timestamps. Only hashes of the token secrets are stored.
 *
 * @since 0.2.0
 */
final class Session_Repository {

	public const META_PREFIX = '_madacommerce_session_';

	/**
	 * Returns a session and its owner, read from the database.
	 *
	 * @param string $id Session ID (32 hexadecimal characters).
	 * @return array{0: int, 1: array<string, mixed>}|null User ID and session, or null.
	 */
	public function find( string $id ): ?array {
		global $wpdb;

		if ( ! self::is_id( $id ) ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s LIMIT 1", self::META_PREFIX . $id )
		);

		if ( null === $row ) {
			return null;
		}

		$session = maybe_unserialize( $row->meta_value );

		return is_array( $session ) ? array( (int) $row->user_id, $session ) : null;
	}

	/**
	 * Returns every session of a user, read from the database.
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function for_user( int $user_id ): array {
		global $wpdb;

		$values = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s ORDER BY umeta_id ASC",
				$user_id,
				$wpdb->esc_like( self::META_PREFIX ) . '%'
			)
		);

		return array_values( array_filter( array_map( 'maybe_unserialize', $values ), 'is_array' ) );
	}

	/**
	 * Saves a session.
	 *
	 * @param int                  $user_id User ID.
	 * @param array<string, mixed> $session Session.
	 * @return void
	 */
	public function save( int $user_id, array $session ): void {
		update_user_meta( $user_id, self::META_PREFIX . $session['id'], $session );
	}

	/**
	 * Deletes a session.
	 *
	 * @param int    $user_id User ID.
	 * @param string $id      Session ID.
	 * @return void
	 */
	public function delete( int $user_id, string $id ): void {
		delete_user_meta( $user_id, self::META_PREFIX . $id );
	}

	/**
	 * Every session of the site, for the periodic cleanup.
	 *
	 * @return \Generator<int, array{0: int, 1: array<string, mixed>}>
	 */
	public function all(): \Generator {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( self::META_PREFIX ) . '%' )
		);

		foreach ( $rows as $row ) {
			$session = maybe_unserialize( $row->meta_value );
			if ( is_array( $session ) ) {
				yield array( (int) $row->user_id, $session );
			}
		}
	}

	/**
	 * Takes the lock of a session, so that only one refresh runs at a time. Waits for it when another request holds it.
	 *
	 * Uses a database named lock: unlike options or transients, taking it is atomic, and it is released when the
	 * connection ends, even after a crash.
	 *
	 * @param string $id      Session ID.
	 * @param int    $timeout Seconds to wait.
	 * @return bool Whether the lock was taken.
	 */
	public function lock( string $id, int $timeout = 5 ): bool {
		global $wpdb;

		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name( $id ), $timeout ) );
	}

	/**
	 * Releases the lock of a session.
	 *
	 * @param string $id Session ID.
	 * @return void
	 */
	public function unlock( string $id ): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $id ) ) );
	}

	/**
	 * Whether a value has the format of a session ID.
	 *
	 * @param string $id Value.
	 * @return bool
	 */
	public static function is_id( string $id ): bool {
		return 1 === preg_match( '/^[a-f0-9]{32}\z/', $id );
	}

	/**
	 * Name of the database lock of a session: unique to the site, at most 64 characters.
	 *
	 * @param string $id Session ID.
	 * @return string
	 */
	private static function lock_name( string $id ): string {
		global $wpdb;

		return 'mc_' . substr( md5( $wpdb->prefix ), 0, 8 ) . '_' . $id;
	}
}
