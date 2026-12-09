<?php
/**
 * Ownership service integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use WP_UnitTestCase;

final class OwnershipServiceTest extends WP_UnitTestCase {

	public function test_first_owner_is_designated_explicitly(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user_id  = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $admin_id );

		$ownership = Plugin::instance()->ownership();
		$this->assertTrue( $ownership->needs_first_owner() );

		$this->assertTrue( $ownership->designate_first_owner( $user_id ) );

		$members = Plugin::instance()->members();
		$this->assertSame( Roles::OWNER, $members->role( $user_id ) );
		$this->assertTrue( $members->is_active_member( $user_id ) );
		$this->assertNull( $members->role( $admin_id ), 'The administrator must not become Owner implicitly.' );
		$this->assertSame( 'subscriber', get_userdata( $user_id )->roles[0], 'The WordPress role must not change.' );
	}

	public function test_first_owner_cannot_be_designated_twice(): void {
		$ownership = Plugin::instance()->ownership();
		$ownership->designate_first_owner( self::factory()->user->create() );

		$result = $ownership->designate_first_owner( self::factory()->user->create() );

		$this->assertWPError( $result );
		$this->assertSame( 'owner_already_initialized', $result->get_error_code() );
	}

	public function test_unknown_user_is_rejected(): void {
		$result = Plugin::instance()->ownership()->designate_first_owner( 999999 );

		$this->assertWPError( $result );
		$this->assertSame( 'user_not_found', $result->get_error_code() );
	}

	public function test_recovery_turns_a_collaborator_into_an_active_owner(): void {
		$ownership = Plugin::instance()->ownership();
		$members   = Plugin::instance()->members();

		$ownership->designate_first_owner( self::factory()->user->create() );

		$collaborator_id = self::factory()->user->create();
		$members->save( $collaborator_id, Roles::COLLABORATOR, Roles::STATUS_ACTIVE );

		$this->assertTrue( $ownership->recover_ownership( $collaborator_id ) );
		$this->assertSame( Roles::OWNER, $members->role( $collaborator_id ) );
	}

	public function test_recovery_rejects_an_active_owner(): void {
		$ownership = Plugin::instance()->ownership();
		$owner_id  = self::factory()->user->create();
		$ownership->designate_first_owner( $owner_id );

		$result = $ownership->recover_ownership( $owner_id );

		$this->assertWPError( $result );
		$this->assertSame( 'already_owner', $result->get_error_code() );
	}
}
