<?php
/**
 * Permission enforcement.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Permissions;

use MadaCommerce\Users\Member_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for business permissions.
 *
 * WordPress Admin, the REST API and Flutter all rely on the capabilities granted here.
 *
 * @since 0.1.0
 */
final class Permission_Service {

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
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'user_has_cap', array( $this, 'filter_user_capabilities' ), 10, 4 );
		add_filter( 'map_meta_cap', array( $this, 'protect_last_owner' ), 10, 4 );
	}

	/**
	 * Grants MadaCommerce capabilities from the business role, and only from it.
	 *
	 * Any MadaCommerce capability coming from a WordPress role (for example added by a role editor) is removed first,
	 * so that WordPress roles can never grant business permissions.
	 *
	 * @param array<string, bool> $allcaps All capabilities of the user.
	 * @param string[]            $caps    Required primitive capabilities.
	 * @param array<int, mixed>   $args    Capability check arguments.
	 * @param \WP_User            $user    User being checked.
	 * @return array<string, bool>
	 */
	public function filter_user_capabilities( $allcaps, $caps, $args, $user ) {
		foreach ( Capabilities::all() as $capability ) {
			unset( $allcaps[ $capability ] );
		}

		if ( ! $user instanceof \WP_User || 0 === $user->ID ) {
			return $allcaps;
		}

		$granted = Capabilities::for_member( $this->members->role( $user->ID ), $this->members->status( $user->ID ) );
		foreach ( $granted as $capability ) {
			$allcaps[ $capability ] = true;
		}

		return $allcaps;
	}

	/**
	 * Prevents deleting the WordPress account of the last active Owner.
	 *
	 * The shop must always keep at least one active Owner. A WordPress administrator can still bypass this protection
	 * by acting directly on the database; MadaCommerce only guarantees it through WordPress and its own interfaces.
	 *
	 * @param string[]          $caps    Primitive capabilities required.
	 * @param string            $cap     Meta capability being checked.
	 * @param int               $user_id User performing the check.
	 * @param array<int, mixed> $args    Arguments; the first one is the target user ID for `delete_user`.
	 * @return string[]
	 */
	public function protect_last_owner( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'delete_user', 'remove_user' ), true ) || ! isset( $args[0] ) ) {
			return $caps;
		}

		$target = (int) $args[0];

		if ( $this->is_last_active_owner( $target ) ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}

	/**
	 * Whether a user is the only active Owner of the shop.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function is_last_active_owner( int $user_id ): bool {
		if ( Roles::OWNER !== $this->members->role( $user_id ) || ! $this->members->is_active_member( $user_id ) ) {
			return false;
		}

		return array( $user_id ) === $this->members->active_owner_ids();
	}
}
