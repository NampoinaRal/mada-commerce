<?php
/**
 * Mobile session lifecycle.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Auth;

use MadaCommerce\Users\Member_Service;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Ends mobile sessions when access or password changes, and cleans old sessions every day.
 *
 * @since 0.1.0
 */
final class Session_Lifecycle {

	public const CLEANUP_HOOK = 'madacommerce_cleanup_sessions';

	/**
	 * Session service.
	 *
	 * @var Session_Service
	 */
	private Session_Service $sessions;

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
	 * The password is watched through the reset and profile hooks, not `wp_set_password`: WordPress also calls it to
	 * upgrade the stored hash at login, which would end every session at each login.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( Member_Service::ACCESS_REVOKED_ACTION, array( $this, 'on_access_revoked' ), 10, 2 );
		add_action( 'after_password_reset', array( $this, 'on_password_reset' ) );
		add_action( 'profile_update', array( $this, 'on_profile_update' ), 10, 2 );
		add_action( self::CLEANUP_HOOK, array( $this->sessions, 'cleanup' ) );
		add_action( 'init', array( $this, 'schedule_cleanup' ) );
	}

	/**
	 * Ends the sessions of a member who lost access.
	 *
	 * @param int    $user_id User ID.
	 * @param string $reason  `deactivated` or `revoked`.
	 * @return void
	 */
	public function on_access_revoked( $user_id, $reason ): void {
		$this->sessions->revoke_all(
			(int) $user_id,
			'deactivated' === $reason ? Session_Service::REASON_DEACTIVATED : Session_Service::REASON_REVOKED
		);
	}

	/**
	 * Ends the sessions after a password reset.
	 *
	 * @param WP_User $user User.
	 * @return void
	 */
	public function on_password_reset( $user ): void {
		if ( $user instanceof WP_User ) {
			$this->sessions->revoke_all( (int) $user->ID, Session_Service::REASON_PASSWORD_CHANGED );
		}
	}

	/**
	 * Ends the sessions when a profile update changed the password.
	 *
	 * @param int     $user_id       User ID.
	 * @param WP_User $old_user_data User before the update.
	 * @return void
	 */
	public function on_profile_update( $user_id, $old_user_data ): void {
		$user = get_userdata( (int) $user_id );

		if ( $user instanceof WP_User && $old_user_data instanceof WP_User && $user->user_pass !== $old_user_data->user_pass ) {
			$this->sessions->revoke_all( (int) $user_id, Session_Service::REASON_PASSWORD_CHANGED );
		}
	}

	/**
	 * Schedules the daily cleanup.
	 *
	 * @return void
	 */
	public function schedule_cleanup(): void {
		if ( false === wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}
	}
}
