<?php
/**
 * Shop members storage.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Users;

use MadaCommerce\Permissions\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the business membership stored in user metadata.
 *
 * WordPress roles are never modified. A user is a member when it has a valid business role.
 *
 * @since 0.1.0
 */
final class Member_Repository {

	public const META_ROLE   = '_madacommerce_role';
	public const META_STATUS = '_madacommerce_status';

	/**
	 * Business role of a user, or null when the user is not a member.
	 *
	 * @param int $user_id User ID.
	 * @return string|null
	 */
	public function role( int $user_id ): ?string {
		$role = get_user_meta( $user_id, self::META_ROLE, true );

		return Roles::is_role( $role ) ? $role : null;
	}

	/**
	 * Member status of a user, or null when the user is not a member.
	 *
	 * @param int $user_id User ID.
	 * @return string|null
	 */
	public function status( int $user_id ): ?string {
		if ( null === $this->role( $user_id ) ) {
			return null;
		}

		$status = get_user_meta( $user_id, self::META_STATUS, true );

		// A member without a valid status is treated as inactive: access is never granted by default.
		return Roles::is_status( $status ) ? $status : Roles::STATUS_INACTIVE;
	}

	/**
	 * Whether a user is an active member.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function is_active_member( int $user_id ): bool {
		return Roles::STATUS_ACTIVE === $this->status( $user_id );
	}

	/**
	 * Stores the membership of a user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $role    Business role.
	 * @param string $status  Member status.
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the role or status is unknown.
	 */
	public function save( int $user_id, string $role, string $status ): void {
		if ( ! Roles::is_role( $role ) || ! Roles::is_status( $status ) ) {
			throw new \InvalidArgumentException( 'Unknown business role or member status.' );
		}

		update_user_meta( $user_id, self::META_ROLE, $role );
		update_user_meta( $user_id, self::META_STATUS, $status );
	}

	/**
	 * Removes the membership of a user. The WordPress account is kept.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public function remove( int $user_id ): void {
		delete_user_meta( $user_id, self::META_ROLE );
		delete_user_meta( $user_id, self::META_STATUS );
	}

	/**
	 * IDs of the active Owners.
	 *
	 * @return int[]
	 */
	public function active_owner_ids(): array {
		return $this->ids_matching(
			array(
				'relation' => 'AND',
				array(
					'key'   => self::META_ROLE,
					'value' => Roles::OWNER,
				),
				array(
					'key'   => self::META_STATUS,
					'value' => Roles::STATUS_ACTIVE,
				),
			)
		);
	}

	/**
	 * Whether at least one Owner exists, active or not.
	 *
	 * @return bool
	 */
	public function has_any_owner(): bool {
		return array() !== $this->ids_matching(
			array(
				array(
					'key'   => self::META_ROLE,
					'value' => Roles::OWNER,
				),
			),
			1
		);
	}

	/**
	 * User IDs matching a metadata query.
	 *
	 * @param array<int|string, mixed> $meta_query Metadata query.
	 * @param int                      $limit      Maximum number of IDs, -1 for all.
	 * @return int[]
	 */
	private function ids_matching( array $meta_query, int $limit = -1 ): array {
		$ids = get_users(
			array(
				'fields'      => 'ID',
				'number'      => $limit,
				'count_total' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Membership is stored in user meta by design (no custom table); the number of shop members is small.
				'meta_query'  => $meta_query,
			)
		);

		return array_map( 'intval', $ids );
	}
}
