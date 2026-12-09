<?php
/**
 * Members API integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Permissions\Capabilities;
use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use MadaCommerce\Users\Member_Service;
use WP_UnitTestCase;

final class UsersApiTest extends WP_UnitTestCase {

	use ApiRequests;

	private int $owner;

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		$this->owner = $this->act_as_member( Roles::OWNER );
	}

	private function member( string $role = Roles::COLLABORATOR, string $status = Roles::STATUS_ACTIVE, array $user = array() ): int {
		$id = self::factory()->user->create( $user + array( 'role' => 'subscriber' ) );
		Plugin::instance()->members()->save( $id, $role, $status );

		return $id;
	}

	public function test_owners_list_members_only(): void {
		$alice = $this->member(
			Roles::COLLABORATOR,
			Roles::STATUS_ACTIVE,
			array(
				'display_name' => 'Alice Rakoto',
				'user_email'   => 'alice@example.mg',
			)
		);
		$this->member( Roles::COLLABORATOR, Roles::STATUS_INACTIVE, array( 'display_name' => 'Bruno' ) );
		self::factory()->user->create( array( 'display_name' => 'Not a member' ) );

		$list = $this->api( 'GET', '/users' );
		$this->assertSame( 3, $list->get_data()['meta']['total'] );
		$this->assertNotContains( 'Not a member', array_column( $this->data( $list ), 'display_name' ) );
		$this->assertSame(
			array( 'id', 'email', 'display_name', 'first_name', 'last_name', 'role', 'status' ),
			array_keys( $this->data( $list )[0] ),
			'No sensitive account data.'
		);

		$ids = fn( array $query ): array => array_column( $this->data( $this->api( 'GET', '/users', $query ) ), 'id' );
		$this->assertSame( array( $alice ), $ids( array( 'search' => 'rakoto' ) ) );
		$this->assertSame( array( $alice ), $ids( array( 'search' => 'alice@example' ) ) );
		$this->assertSame( array( $this->owner ), $ids( array( 'role' => 'owner' ) ) );
		$this->assertCount( 1, $ids( array( 'status' => 'inactive' ) ) );
		$this->assertApiError( 400, 'invalid_request', $this->api( 'GET', '/users', array( 'role' => 'admin' ) ) );
	}

	public function test_collaborators_cannot_manage_members(): void {
		$this->act_as_member( Roles::COLLABORATOR );

		$this->assertApiError( 403, 'forbidden', $this->api( 'GET', '/users' ) );
		$this->assertApiError( 403, 'forbidden', $this->api( 'GET', '/invitations' ) );
		$this->assertApiError( 403, 'forbidden', $this->api( 'GET', '/settings' ) );
	}

	public function test_members_routes_work_while_the_catalogue_is_blocked(): void {
		update_option( 'woocommerce_currency', 'EUR' );

		$this->assertSame( 200, $this->api( 'GET', '/users' )->get_status() );
		$this->assertSame( 200, $this->api( 'GET', '/users/me' )->get_status() );
		$this->assertSame( 200, $this->api( 'GET', '/settings' )->get_status() );
	}

	public function test_non_members_are_not_exposed(): void {
		$stranger = self::factory()->user->create();

		$this->assertApiError( 404, 'user_not_found', $this->api( 'GET', '/users/' . $stranger ) );
		$this->assertApiError( 404, 'user_not_found', $this->api( 'GET', '/users/999999' ) );
	}

	public function test_role_change(): void {
		$member = $this->member();
		$route  = '/users/' . $member . '/role';

		$this->assertApiError( 428, 'precondition_required', $this->api( 'PATCH', $route, array( 'role' => 'owner' ) ) );

		$etag     = $this->api( 'GET', '/users/' . $member )->get_headers()['ETag'];
		$response = $this->api( 'PATCH', $route, array( 'role' => 'owner' ), array( 'If-Match' => $etag ) );

		$this->assertSame( 'owner', $this->data( $response )['role'] );
		$this->assertTrue( user_can( $member, Capabilities::MANAGE_MEMBERS ), 'Permissions follow at once.' );
		$this->assertApiError( 412, 'precondition_failed', $this->api( 'PATCH', $route, array( 'role' => 'collaborator' ), array( 'If-Match' => $etag ) ) );

		$etag = $this->api( 'GET', '/users/' . $member )->get_headers()['ETag'];
		$this->assertApiError( 422, 'validation_error', $this->api( 'PATCH', $route, array( 'role' => 'admin' ), array( 'If-Match' => $etag ) ) );
	}

	public function test_owners_cannot_change_their_own_role_status_or_access(): void {
		$route = '/users/' . $this->owner;
		$etag  = $this->api( 'GET', $route )->get_headers()['ETag'];

		$this->assertApiError( 422, 'self_role_change_forbidden', $this->api( 'PATCH', $route . '/role', array( 'role' => 'collaborator' ), array( 'If-Match' => $etag ) ) );
		$this->assertApiError( 422, 'self_role_change_forbidden', $this->api( 'PATCH', $route . '/status', array( 'status' => 'inactive' ), array( 'If-Match' => $etag ) ) );
		$this->assertApiError( 422, 'self_role_change_forbidden', $this->api( 'DELETE', $route, null, array( 'If-Match' => $etag ) ) );
		$this->assertSame( Roles::OWNER, Plugin::instance()->members()->role( $this->owner ) );
	}

	/**
	 * Through the API, the caller is an active Owner who cannot target themself, so another active Owner always
	 * remains. The service still guards the rule for any other caller.
	 */
	public function test_last_active_owner_is_protected(): void {
		$service = Plugin::instance()->member_service();
		$actor   = $this->member();

		foreach (
			array(
				fn() => $service->change_role( $actor, $this->owner, Roles::COLLABORATOR ),
				fn() => $service->change_status( $actor, $this->owner, Roles::STATUS_INACTIVE ),
				fn() => $service->revoke( $actor, $this->owner ),
			) as $change
		) {
			try {
				$change();
				$this->fail( 'The last active Owner must be protected.' );
			} catch ( Business_Error $error ) {
				$this->assertSame( 'last_owner_protected', $error->error_code() );
			}
		}

		$this->assertSame( Roles::STATUS_ACTIVE, Plugin::instance()->members()->status( $this->owner ) );
	}

	public function test_deactivation_and_revocation_end_access(): void {
		$revoked = array();
		add_action(
			Member_Service::ACCESS_REVOKED_ACTION,
			function ( int $user_id, string $reason ) use ( &$revoked ) {
				$revoked[] = array( $user_id, $reason );
			},
			10,
			2
		);

		$member = $this->member();

		$response = $this->api_with_etag( 'PATCH', '/users/' . $member . '/status', array( 'status' => 'inactive' ), '/users/' . $member );
		$this->assertSame( 'inactive', $this->data( $response )['status'] );
		$this->assertFalse( user_can( $member, Capabilities::ACCESS ) );

		$this->api_with_etag( 'PATCH', '/users/' . $member . '/status', array( 'status' => 'active' ), '/users/' . $member );
		$this->assertTrue( user_can( $member, Capabilities::ACCESS ), 'Reactivation restores access without a new account.' );

		$this->assertSame( 204, $this->api_with_etag( 'DELETE', '/users/' . $member )->get_status() );
		$this->assertNull( Plugin::instance()->members()->role( $member ) );
		$this->assertInstanceOf( \WP_User::class, get_userdata( $member ), 'The WordPress account is kept.' );
		$this->assertApiError( 404, 'user_not_found', $this->api( 'GET', '/users/' . $member ) );

		$this->assertSame( array( array( $member, 'deactivated' ), array( $member, 'revoked' ) ), $revoked );
	}

	public function test_profile_is_read_and_updated_by_every_member(): void {
		$member = $this->member( Roles::COLLABORATOR, Roles::STATUS_ACTIVE, array( 'user_email' => 'collab@example.mg' ) );
		wp_set_current_user( $member );

		$profile = $this->data( $this->api( 'GET', '/users/me' ) );
		$this->assertSame( 'collaborator', $profile['role'] );
		$this->assertContains( Capabilities::MANAGE_CATALOG, $profile['capabilities'] );
		$this->assertNotContains( Capabilities::MANAGE_MEMBERS, $profile['capabilities'] );

		$this->assertApiError( 428, 'precondition_required', $this->api( 'PATCH', '/users/me', array( 'first_name' => 'Hery' ) ) );

		$updated = $this->data(
			$this->api_with_etag(
				'PATCH',
				'/users/me',
				array(
					'first_name'   => 'Hery',
					'last_name'    => 'Rabe',
					'display_name' => 'Hery R.',
					'role'         => 'owner',
				)
			)
		);
		$this->assertSame( 'Hery', $updated['first_name'] );
		$this->assertSame( 'Hery R.', $updated['display_name'] );
		$this->assertSame( 'collaborator', $updated['role'], 'The role cannot be changed through the profile.' );

		$invalid = $this->api_with_etag(
			'PATCH',
			'/users/me',
			array(
				'display_name' => '',
				'locale'       => 'xx_XX',
				'email'        => 'not-an-email',
			)
		);
		$this->assertApiError( 422, 'validation_error', $invalid );
		$this->assertEqualsCanonicalizing( array( 'display_name', 'locale', 'email' ), array_keys( $invalid->get_data()['data']['errors'] ) );
	}

	public function test_email_change_waits_for_confirmation(): void {
		$member = $this->member( Roles::COLLABORATOR, Roles::STATUS_ACTIVE, array( 'user_email' => 'old@example.mg' ) );
		self::factory()->user->create( array( 'user_email' => 'taken@example.mg' ) );
		wp_set_current_user( $member );

		$taken = $this->api_with_etag( 'PATCH', '/users/me', array( 'email' => 'taken@example.mg' ) );
		$this->assertApiError( 422, 'validation_error', $taken );

		$profile = $this->data( $this->api_with_etag( 'PATCH', '/users/me', array( 'email' => 'new@example.mg' ) ) );

		$this->assertSame( 'old@example.mg', $profile['email'] );
		$this->assertSame( 'new@example.mg', $profile['pending_email'] );

		$mail    = tests_retrieve_phpmailer_instance()->get_sent();
		$pending = get_user_meta( $member, '_new_email', true );
		$this->assertSame( 'new@example.mg', $mail->to[0][0] );
		$this->assertStringContainsString( 'profile.php?newuseremail=' . $pending['hash'], $mail->body, 'WordPress confirms the change in the profile screen.' );
	}
}
