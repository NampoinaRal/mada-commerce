<?php
/**
 * Shop ownership.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Users;

use MadaCommerce\Permissions\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Designation of Owners by the WordPress administrator: first Owner at setup, and ownership recovery.
 *
 * The administrator performing the operation never becomes Owner implicitly: the target user is always chosen
 * explicitly, and may be the administrator only if they select themselves.
 *
 * @since 0.1.0
 */
final class Ownership_Service {

	/**
	 * Member repository.
	 *
	 * @var Member_Repository
	 */
	private Member_Repository $members;

	/**
	 * Constructor.
	 *
	 * @param Member_Repository $members Member repository.
	 */
	public function __construct( Member_Repository $members ) {
		$this->members = $members;
	}

	/**
	 * Whether the first Owner still has to be designated.
	 *
	 * @return bool
	 */
	public function needs_first_owner(): bool {
		return ! $this->members->has_any_owner();
	}

	/**
	 * Designates the first Owner of the shop.
	 *
	 * @param int $user_id Existing WordPress user ID.
	 * @return true|\WP_Error
	 */
	public function designate_first_owner( int $user_id ) {
		if ( ! $this->needs_first_owner() ) {
			return new \WP_Error( 'owner_already_initialized', __( 'The first Owner has already been designated.', 'mada-commerce' ) );
		}

		return $this->make_owner( $user_id, 'setup' );
	}

	/**
	 * Recovers ownership: makes an existing user an active Owner.
	 *
	 * Used when the Owners lost access or are unavailable. The user keeps their WordPress role and receives no
	 * additional WordPress privilege.
	 *
	 * @param int $user_id Existing WordPress user ID.
	 * @return true|\WP_Error
	 */
	public function recover_ownership( int $user_id ) {
		if ( Roles::OWNER === $this->members->role( $user_id ) && $this->members->is_active_member( $user_id ) ) {
			return new \WP_Error( 'already_owner', __( 'This user is already an active Owner.', 'mada-commerce' ) );
		}

		return $this->make_owner( $user_id, 'recovery' );
	}

	/**
	 * Gives the Owner role to a user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $context `setup` or `recovery`.
	 * @return true|\WP_Error
	 */
	private function make_owner( int $user_id, string $context ) {
		$user = get_userdata( $user_id );

		if ( ! $user instanceof \WP_User ) {
			return new \WP_Error( 'user_not_found', __( 'The selected user does not exist.', 'mada-commerce' ) );
		}

		$this->members->save( $user->ID, Roles::OWNER, Roles::STATUS_ACTIVE );

		/**
		 * Fires after a WordPress administrator designated an Owner.
		 *
		 * @since 0.1.0
		 *
		 * @param int    $user_id  New Owner.
		 * @param string $context  `setup` for the first Owner, `recovery` for ownership recovery.
		 * @param int    $actor_id Administrator who performed the operation.
		 */
		do_action( 'madacommerce_owner_designated', $user->ID, $context, get_current_user_id() );

		return true;
	}
}
