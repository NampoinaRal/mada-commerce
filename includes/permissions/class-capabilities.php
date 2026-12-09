<?php
/**
 * Business capabilities.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * MadaCommerce capabilities and the role-to-capability mapping.
 *
 * Capabilities are granted dynamically from the member's business role and status. They are never stored in WordPress
 * roles, and members never receive WooCommerce capabilities.
 *
 * @since 0.1.0
 */
final class Capabilities {

	public const ACCESS          = 'madacommerce_access';
	public const MANAGE_CATALOG  = 'madacommerce_manage_catalog';
	public const MANAGE_MEDIA    = 'madacommerce_manage_media';
	public const MANAGE_SETTINGS = 'madacommerce_manage_settings';
	public const MANAGE_MEMBERS  = 'madacommerce_manage_members';

	/**
	 * Every MadaCommerce capability.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array(
			self::ACCESS,
			self::MANAGE_CATALOG,
			self::MANAGE_MEDIA,
			self::MANAGE_SETTINGS,
			self::MANAGE_MEMBERS,
		);
	}

	/**
	 * Capabilities granted to a member.
	 *
	 * @param string|null $role   Business role, or null for a non-member.
	 * @param string|null $status Member status, or null for a non-member.
	 * @return string[] Granted capabilities. Empty for non-members and inactive members.
	 */
	public static function for_member( ?string $role, ?string $status ): array {
		if ( Roles::STATUS_ACTIVE !== $status ) {
			return array();
		}

		switch ( $role ) {
			case Roles::OWNER:
				return self::all();
			case Roles::COLLABORATOR:
				return array( self::ACCESS, self::MANAGE_CATALOG, self::MANAGE_MEDIA );
			default:
				return array();
		}
	}
}
