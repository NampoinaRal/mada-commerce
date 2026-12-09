<?php
/**
 * Permission service integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Permissions\Capabilities;
use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use WP_UnitTestCase;

final class PermissionServiceTest extends WP_UnitTestCase {

	private function member( string $wp_role, string $role, string $status = Roles::STATUS_ACTIVE ): int {
		$user_id = self::factory()->user->create( array( 'role' => $wp_role ) );
		Plugin::instance()->members()->save( $user_id, $role, $status );

		return $user_id;
	}

	public function test_wordpress_administrator_has_no_business_capability(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		foreach ( Capabilities::all() as $capability ) {
			$this->assertFalse( user_can( $admin_id, $capability ), $capability );
		}
	}

	public function test_owner_has_every_business_capability(): void {
		$owner_id = $this->member( 'subscriber', Roles::OWNER );

		foreach ( Capabilities::all() as $capability ) {
			$this->assertTrue( user_can( $owner_id, $capability ), $capability );
		}
	}

	public function test_collaborator_cannot_manage_settings_or_members(): void {
		$collaborator_id = $this->member( 'subscriber', Roles::COLLABORATOR );

		$this->assertTrue( user_can( $collaborator_id, Capabilities::MANAGE_CATALOG ) );
		$this->assertFalse( user_can( $collaborator_id, Capabilities::MANAGE_SETTINGS ) );
		$this->assertFalse( user_can( $collaborator_id, Capabilities::MANAGE_MEMBERS ) );
	}

	// phpcs:disable WordPress.WP.Capabilities.Unknown -- Verifies that WooCommerce capabilities are NOT granted.
	public function test_members_receive_no_woocommerce_capability(): void {
		$owner_id = $this->member( 'subscriber', Roles::OWNER );

		$this->assertFalse( user_can( $owner_id, 'edit_products' ) );
		$this->assertFalse( user_can( $owner_id, 'manage_woocommerce' ) );
		$this->assertFalse( user_can( $owner_id, 'upload_files' ) );
	}
	// phpcs:enable

	public function test_inactive_member_loses_access_immediately(): void {
		$owner_id = $this->member( 'subscriber', Roles::OWNER );
		$this->member( 'subscriber', Roles::OWNER );

		Plugin::instance()->members()->save( $owner_id, Roles::OWNER, Roles::STATUS_INACTIVE );

		$this->assertFalse( user_can( $owner_id, Capabilities::ACCESS ) );
	}

	public function test_wordpress_role_cannot_grant_business_capability(): void {
		$editor_role = get_role( 'editor' );
		$editor_role->add_cap( Capabilities::MANAGE_SETTINGS );

		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );

		$this->assertFalse( user_can( $editor_id, Capabilities::MANAGE_SETTINGS ) );

		$editor_role->remove_cap( Capabilities::MANAGE_SETTINGS );
	}

	public function test_last_active_owner_cannot_be_deleted(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$owner_id = $this->member( 'subscriber', Roles::OWNER );

		$this->assertFalse( user_can( $admin_id, 'delete_user', $owner_id ) );
	}

	public function test_owner_can_be_deleted_when_another_active_owner_exists(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$owner_id = $this->member( 'subscriber', Roles::OWNER );
		$this->member( 'subscriber', Roles::OWNER );

		$this->assertTrue( user_can( $admin_id, 'delete_user', $owner_id ) );
	}
}
