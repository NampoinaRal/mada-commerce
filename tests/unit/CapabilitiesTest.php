<?php
/**
 * Capabilities unit tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Unit;

use MadaCommerce\Permissions\Capabilities;
use MadaCommerce\Permissions\Roles;
use PHPUnit\Framework\TestCase;

final class CapabilitiesTest extends TestCase {

	public function testActiveOwnerHasEveryCapability(): void {
		$this->assertSame( Capabilities::all(), Capabilities::for_member( Roles::OWNER, Roles::STATUS_ACTIVE ) );
	}

	public function testActiveCollaboratorOnlyManagesTheCatalogue(): void {
		$granted = Capabilities::for_member( Roles::COLLABORATOR, Roles::STATUS_ACTIVE );

		$this->assertEqualsCanonicalizing(
			array( Capabilities::ACCESS, Capabilities::MANAGE_CATALOG, Capabilities::MANAGE_MEDIA ),
			$granted
		);
		$this->assertNotContains( Capabilities::MANAGE_SETTINGS, $granted );
		$this->assertNotContains( Capabilities::MANAGE_MEMBERS, $granted );
	}

	/**
	 * @dataProvider provideMembersWithoutAccess
	 */
	public function testNoCapabilityWithoutActiveMembership( ?string $role, ?string $status ): void {
		$this->assertSame( array(), Capabilities::for_member( $role, $status ) );
	}

	public static function provideMembersWithoutAccess(): array {
		return array(
			'non-member'            => array( null, null ),
			'inactive owner'        => array( Roles::OWNER, Roles::STATUS_INACTIVE ),
			'inactive collaborator' => array( Roles::COLLABORATOR, Roles::STATUS_INACTIVE ),
			'unknown role'          => array( 'administrator', Roles::STATUS_ACTIVE ),
			'owner without status'  => array( Roles::OWNER, null ),
		);
	}

	public function testCapabilitiesAreNamespaced(): void {
		foreach ( Capabilities::all() as $capability ) {
			$this->assertStringStartsWith( 'madacommerce_', $capability );
		}
	}
}
