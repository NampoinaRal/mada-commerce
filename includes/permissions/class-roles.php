<?php
/**
 * Business roles and statuses.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Business roles of a shop member, and member statuses.
 *
 * Business roles are distinct from WordPress roles: a WordPress administrator never becomes Owner or Collaborator
 * automatically.
 *
 * @since 0.1.0
 */
final class Roles {

	public const OWNER        = 'owner';
	public const COLLABORATOR = 'collaborator';

	public const STATUS_ACTIVE   = 'active';
	public const STATUS_INACTIVE = 'inactive';

	/**
	 * Whether a value is a known business role.
	 *
	 * @param mixed $role Value to check.
	 * @return bool
	 */
	public static function is_role( $role ): bool {
		return in_array( $role, array( self::OWNER, self::COLLABORATOR ), true );
	}

	/**
	 * Whether a value is a known member status.
	 *
	 * @param mixed $status Value to check.
	 * @return bool
	 */
	public static function is_status( $status ): bool {
		return in_array( $status, array( self::STATUS_ACTIVE, self::STATUS_INACTIVE ), true );
	}

	/**
	 * Translated label of a business role.
	 *
	 * @param string $role Business role.
	 * @return string
	 */
	public static function label( string $role ): string {
		switch ( $role ) {
			case self::OWNER:
				return __( 'Owner', 'mada-commerce' );
			case self::COLLABORATOR:
				return __( 'Collaborator', 'mada-commerce' );
			default:
				return $role;
		}
	}
}
