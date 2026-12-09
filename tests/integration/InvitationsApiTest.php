<?php
/**
 * Invitations API and acceptance page integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use MadaCommerce\Users\Invitation_Page;
use WP_UnitTestCase;

final class InvitationsApiTest extends WP_UnitTestCase {

	use ApiRequests;

	private int $owner;

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		$this->owner = $this->act_as_member( Roles::OWNER );
	}

	/**
	 * Invites an address and returns the invitation and the token read from the email.
	 *
	 * @return array{0: array, 1: string}
	 */
	private function invite( string $email ): array {
		reset_phpmailer_instance();
		$response = $this->api( 'POST', '/invitations', array( 'email' => $email ) );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return array( $this->data( $response ), $this->token_from_last_email() );
	}

	private function token_from_last_email(): string {
		$mailer = tests_retrieve_phpmailer_instance();
		$mail   = $mailer->get_sent( count( $mailer->mock_sent ) - 1 );
		$this->assertNotFalse( $mail, 'An email was sent.' );
		$this->assertSame( 1, preg_match( '/[?&]token=([a-f0-9]{64})/', $mail->body, $matches ) );

		return $matches[1];
	}

	private function page(): Invitation_Page {
		return new Invitation_Page( Plugin::instance()->invitations(), Plugin::instance()->members() );
	}

	private function expire( int $id ): void {
		update_post_meta( $id, '_madacommerce_invite_expires', time() - 1 );
	}

	/*
	 * Creation and listing.
	 */

	public function test_invitation_is_created_and_emailed(): void {
		$response = $this->api( 'POST', '/invitations', array( 'email' => ' Hery@Example.MG ' ) );

		$this->assertSame( 201, $response->get_status() );
		$invitation = $this->data( $response );
		$this->assertSame( 'hery@example.mg', $invitation['email'] );
		$this->assertSame( 'pending', $invitation['status'] );
		$this->assertTrue( $invitation['email_sent'] );
		$this->assertSame( $this->owner, $invitation['invited_by'] );
		$this->assertEqualsWithDelta( 7 * DAY_IN_SECONDS, strtotime( $invitation['date_expires'] ) - strtotime( $invitation['date_created'] ), 2 );
		$this->assertArrayNotHasKey( 'token_hash', $invitation );

		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertSame( 'hery@example.mg', $mail->to[0][0] );
		$this->assertStringContainsString( 'admin-post.php?action=madacommerce_invitation&invite=' . $invitation['id'] . '&token=', $mail->body );

		$token = $this->token_from_last_email();
		$this->assertNotContains( $token, get_post_meta( $invitation['id'] ), 'Only the hash of the token is stored.' );
	}

	public function test_invalid_or_duplicate_addresses_are_refused(): void {
		$this->assertApiError( 422, 'validation_error', $this->api( 'POST', '/invitations', array( 'email' => 'not-an-email' ) ) );

		$this->invite( 'hery@example.mg' );
		$this->assertApiError( 409, 'invitation_already_active', $this->api( 'POST', '/invitations', array( 'email' => 'HERY@example.mg' ) ) );

		$member = self::factory()->user->create( array( 'user_email' => 'member@example.mg' ) );
		Plugin::instance()->members()->save( $member, Roles::COLLABORATOR, Roles::STATUS_INACTIVE );
		$this->assertApiError( 409, 'already_member', $this->api( 'POST', '/invitations', array( 'email' => 'member@example.mg' ) ) );
	}

	public function test_an_expired_invitation_does_not_block_a_new_one(): void {
		list( $first ) = $this->invite( 'hery@example.mg' );
		$this->expire( $first['id'] );

		$this->invite( 'hery@example.mg' );
	}

	public function test_list_filters_by_status(): void {
		list( $pending )   = $this->invite( 'a@example.mg' );
		list( $expired )   = $this->invite( 'b@example.mg' );
		list( $cancelled ) = $this->invite( 'c@example.mg' );
		$this->expire( $expired['id'] );
		$this->api( 'DELETE', '/invitations/' . $cancelled['id'] );

		$ids = fn( ?string $status ): array => array_column( $this->data( $this->api( 'GET', '/invitations', null === $status ? null : array( 'status' => $status ) ) ), 'id' );

		$this->assertSame( array( $pending['id'] ), $ids( 'pending' ) );
		$this->assertSame( array( $expired['id'] ), $ids( 'expired' ) );
		$this->assertSame( array( $cancelled['id'] ), $ids( 'cancelled' ) );
		$this->assertSame( array(), $ids( 'accepted' ) );
		$this->assertCount( 3, $ids( null ) );
		$this->assertApiError( 400, 'invalid_request', $this->api( 'GET', '/invitations', array( 'status' => 'old' ) ) );
	}

	/*
	 * Resend and cancel.
	 */

	public function test_resend_replaces_the_token_and_renews_the_expiry(): void {
		list( $invitation, $old_token ) = $this->invite( 'hery@example.mg' );
		$this->expire( $invitation['id'] );

		$response = $this->api( 'POST', '/invitations/' . $invitation['id'] . '/resend' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'pending', $this->data( $response )['status'], 'An expired invitation can be sent again.' );
		$new_token = $this->token_from_last_email();
		$this->assertNotSame( $old_token, $new_token );

		$user = self::factory()->user->create_and_get( array( 'user_email' => 'hery@example.mg' ) );
		wp_set_current_user( $user->ID );
		$this->assertApiError( 404, 'invitation_not_found', $this->api( 'POST', '/invitations/' . $invitation['id'] . '/accept', array( 'token' => $old_token ) ) );
		$this->assertSame( 200, $this->api( 'POST', '/invitations/' . $invitation['id'] . '/accept', array( 'token' => $new_token ) )->get_status() );
	}

	public function test_cancelled_invitation_cannot_be_resent_or_accepted(): void {
		list( $invitation, $token ) = $this->invite( 'hery@example.mg' );

		$this->assertSame( 204, $this->api( 'DELETE', '/invitations/' . $invitation['id'] )->get_status() );
		$this->assertSame( 'cancelled', $this->data( $this->api( 'GET', '/invitations/' . $invitation['id'] ) )['status'] );
		$this->assertApiError( 409, 'invitation_not_pending', $this->api( 'POST', '/invitations/' . $invitation['id'] . '/resend' ) );
		$this->assertApiError( 409, 'invitation_not_pending', $this->api( 'DELETE', '/invitations/' . $invitation['id'] ) );

		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'hery@example.mg' ) ) );
		$this->assertApiError( 422, 'invitation_cancelled', $this->api( 'POST', '/invitations/' . $invitation['id'] . '/accept', array( 'token' => $token ) ) );
	}

	/*
	 * Acceptance through the API.
	 */

	public function test_acceptance_makes_the_account_an_active_collaborator(): void {
		list( $invitation, $token ) = $this->invite( 'hery@example.mg' );
		$user                       = self::factory()->user->create( array( 'user_email' => 'Hery@example.mg' ) );

		wp_set_current_user( 0 );
		$this->assertApiError( 401, 'authentication_failed', $this->api( 'POST', '/invitations/' . $invitation['id'] . '/accept', array( 'token' => $token ) ) );

		wp_set_current_user( $user );
		$this->assertApiError( 403, 'forbidden', $this->api( 'GET', '/products' ), 'Accepting is the only private route open before membership.' );

		$response = $this->api( 'POST', '/invitations/' . $invitation['id'] . '/accept', array( 'token' => $token ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'collaborator', $this->data( $response )['role'] );
		$this->assertSame( 'active', $this->data( $response )['status'] );
		$this->assertSame( 'subscriber', get_userdata( $user )->roles[0], 'WordPress roles are never changed.' );

		$this->assertApiError( 422, 'invitation_already_accepted', $this->api( 'POST', '/invitations/' . $invitation['id'] . '/accept', array( 'token' => $token ) ) );

		wp_set_current_user( $this->owner );
		$read = $this->data( $this->api( 'GET', '/invitations/' . $invitation['id'] ) );
		$this->assertSame( 'accepted', $read['status'] );
		$this->assertSame( $user, $read['accepted_by'] );
	}

	public function test_acceptance_requires_the_invited_address_and_a_valid_invitation(): void {
		list( $invitation, $token ) = $this->invite( 'hery@example.mg' );
		$route                      = '/invitations/' . $invitation['id'] . '/accept';

		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'someone@example.mg' ) ) );
		$this->assertApiError( 422, 'invitation_email_mismatch', $this->api( 'POST', $route, array( 'token' => $token ) ) );
		$this->assertApiError( 404, 'invitation_not_found', $this->api( 'POST', $route, array( 'token' => str_repeat( 'a', 64 ) ) ) );
		$this->assertApiError( 404, 'invitation_not_found', $this->api( 'POST', $route ) );

		$this->expire( $invitation['id'] );
		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'hery@example.mg' ) ) );
		$this->assertApiError( 422, 'invitation_expired', $this->api( 'POST', $route, array( 'token' => $token ) ) );
	}

	public function test_an_owner_cannot_be_demoted_by_accepting_an_invitation(): void {
		list( $invitation, $token ) = $this->invite( 'hery@example.mg' );
		$user                       = self::factory()->user->create( array( 'user_email' => 'hery@example.mg' ) );
		Plugin::instance()->members()->save( $user, Roles::OWNER, Roles::STATUS_ACTIVE );
		wp_set_current_user( $user );

		$this->assertApiError( 409, 'already_member', $this->api( 'POST', '/invitations/' . $invitation['id'] . '/accept', array( 'token' => $token ) ) );
		$this->assertSame( Roles::OWNER, Plugin::instance()->members()->role( $user ) );
	}

	/*
	 * Acceptance page.
	 */

	public function test_page_moves_the_token_to_a_cookie_and_removes_it_from_the_url(): void {
		list( $invitation, $token ) = $this->invite( 'hery@example.mg' );
		wp_set_current_user( 0 );

		$result = $this->page()->respond(
			'GET',
			array(
				'invite' => (string) $invitation['id'],
				'token'  => $token,
			),
			array(),
			null
		);

		$this->assertSame( $invitation['id'] . '.' . $token, $result['cookie'] );
		$this->assertSame( Invitation_Page::url(), $result['redirect'] );
		$this->assertStringNotContainsString( 'token', $result['redirect'] );

		$wrong = $this->page()->respond(
			'GET',
			array(
				'invite' => (string) $invitation['id'],
				'token'  => 'wrong',
			),
			array(),
			null
		);
		$this->assertSame( 404, $wrong['status'] );
		$this->assertArrayNotHasKey( 'cookie', $wrong );
	}

	public function test_visitor_without_account_creates_it_for_the_invited_address_only(): void {
		list( $invitation, $token ) = $this->invite( 'hery@example.mg' );
		$cookie                     = $invitation['id'] . '.' . $token;
		wp_set_current_user( 0 );

		$page = $this->page()->respond( 'GET', array(), array(), $cookie );
		$this->assertStringContainsString( 'name="step" value="create_account"', $page['html'] );

		$refused = $this->page()->respond( 'POST', array(), array( 'step' => 'create_account' ), $cookie );
		$this->assertSame( 403, $refused['status'], 'A form without nonce is refused.' );
		$this->assertFalse( email_exists( 'hery@example.mg' ) );

		reset_phpmailer_instance();
		$created = $this->page()->respond(
			'POST',
			array(),
			array(
				'step'       => 'create_account',
				'_wpnonce'   => wp_create_nonce( 'madacommerce_invitation' ),
				'first_name' => 'Hery',
				'user_email' => 'attacker@example.mg',
			),
			$cookie
		);

		$this->assertSame( 200, $created['status'] );
		$user = get_user_by( 'email', 'hery@example.mg' );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertSame( array( 'subscriber' ), $user->roles );
		$this->assertSame( 'Hery', $user->first_name );
		$this->assertFalse( email_exists( 'attacker@example.mg' ) );
		$this->assertNull( Plugin::instance()->members()->role( $user->ID ), 'The account is not a member before accepting.' );
		$this->assertStringContainsString( 'wp-login.php?login=', tests_retrieve_phpmailer_instance()->get_sent()->body, 'WordPress sends the link to choose the password.' );
	}

	public function test_visitor_with_an_account_is_asked_to_log_in(): void {
		list( $invitation, $token ) = $this->invite( 'hery@example.mg' );
		self::factory()->user->create( array( 'user_email' => 'hery@example.mg' ) );
		wp_set_current_user( 0 );

		$page = $this->page()->respond( 'GET', array(), array(), $invitation['id'] . '.' . $token );

		$this->assertStringContainsString( esc_url( wp_login_url( Invitation_Page::url() ) ), $page['html'] );
		$this->assertStringNotContainsString( 'create_account', $page['html'] );
	}

	public function test_logged_in_invitee_confirms_and_joins(): void {
		list( $invitation, $token ) = $this->invite( 'hery@example.mg' );
		$cookie                     = $invitation['id'] . '.' . $token;
		$user                       = self::factory()->user->create( array( 'user_email' => 'hery@example.mg' ) );
		wp_set_current_user( $user );

		$page = $this->page()->respond( 'GET', array(), array(), $cookie );
		$this->assertStringContainsString( 'name="step" value="accept"', $page['html'] );
		$this->assertNull( Plugin::instance()->members()->role( $user ), 'Opening the page does not accept.' );

		$result = $this->page()->respond(
			'POST',
			array(),
			array(
				'step'     => 'accept',
				'_wpnonce' => wp_create_nonce( 'madacommerce_invitation' ),
			),
			$cookie
		);

		$this->assertSame( Roles::COLLABORATOR, Plugin::instance()->members()->role( $user ) );
		$this->assertNull( $result['cookie'], 'The cookie is cleared.' );
		$this->assertStringContainsString( 'admin.php?page=madacommerce', $result['redirect'] );
	}

	public function test_logged_in_with_another_address_is_told_to_switch_account(): void {
		list( $invitation, $token ) = $this->invite( 'hery@example.mg' );
		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'someone@example.mg' ) ) );

		$page = $this->page()->respond( 'GET', array(), array(), $invitation['id'] . '.' . $token );

		$this->assertSame( 403, $page['status'] );
		$this->assertStringContainsString( 'hery@example.mg', $page['html'] );
		$this->assertStringNotContainsString( 'value="accept"', $page['html'] );
	}

	public function test_page_without_valid_cookie_explains_and_clears_it(): void {
		wp_set_current_user( 0 );

		$result = $this->page()->respond( 'GET', array(), array(), '12.not-a-token' );

		$this->assertSame( 404, $result['status'] );
		$this->assertNull( $result['cookie'] );
	}
}
