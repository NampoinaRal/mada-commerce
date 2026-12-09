<?php
/**
 * Invitation management.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Users;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Permissions\Roles;
use WP_User;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Invites people to join the shop as Collaborators.
 *
 * Tokens are random, sent only by email, and stored as a hash. An invitation is valid for seven days.
 *
 * @since 0.2.0
 */
final class Invitation_Service {

	public const STATUS_PENDING   = 'pending';
	public const STATUS_ACCEPTED  = 'accepted';
	public const STATUS_EXPIRED   = 'expired';
	public const STATUS_CANCELLED = 'cancelled';

	public const STATUSES = array( self::STATUS_PENDING, self::STATUS_ACCEPTED, self::STATUS_EXPIRED, self::STATUS_CANCELLED );

	/**
	 * Validity of an invitation.
	 */
	public const LIFETIME = 7 * DAY_IN_SECONDS;

	/**
	 * Invitation repository.
	 *
	 * @var Invitation_Repository
	 */
	private Invitation_Repository $invitations;

	/**
	 * Member repository.
	 *
	 * @var Member_Repository
	 */
	private Member_Repository $members;

	/**
	 * Mailer.
	 *
	 * @var Invitation_Mailer
	 */
	private Invitation_Mailer $mailer;

	/**
	 * Constructor.
	 *
	 * @param Invitation_Repository $invitations Invitation repository.
	 * @param Member_Repository     $members     Member repository.
	 * @param Invitation_Mailer     $mailer      Mailer.
	 */
	public function __construct( Invitation_Repository $invitations, Member_Repository $members, Invitation_Mailer $mailer ) {
		$this->invitations = $invitations;
		$this->members     = $members;
		$this->mailer      = $mailer;
	}

	/**
	 * Lists invitations, newest first.
	 *
	 * @param string|null $status   Status filter.
	 * @param int         $page     Page number.
	 * @param int         $per_page Page size.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function list_invitations( ?string $status, int $page, int $per_page ): array {
		$result = $this->invitations->query( $status, time(), $page, $per_page );

		return array(
			'items' => array_map( array( $this, 'representation' ), $result['items'] ),
			'total' => $result['total'],
		);
	}

	/**
	 * Returns an invitation.
	 *
	 * @param int $id Invitation ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the invitation does not exist.
	 */
	public function get_invitation( int $id ): array {
		return $this->representation( $this->find( $id ) );
	}

	/**
	 * Invites an address and sends the email.
	 *
	 * @param array<string, mixed> $input      Request fields (`email`).
	 * @param int                  $invited_by User who invites.
	 * @return array<string, mixed> Invitation, with `email_sent`.
	 * @throws Business_Error When the address is invalid, already a member or already invited.
	 */
	public function invite( array $input, int $invited_by ): array {
		$email = is_string( $input['email'] ?? null ) ? strtolower( sanitize_email( $input['email'] ) ) : '';

		if ( ! is_email( $email ) ) {
			throw Business_Error::validation( array( 'email' => array( __( 'The email address is not valid.', 'mada-commerce' ) ) ) );
		}

		$this->refuse_member( $email );
		$this->refuse_active_invitation( $email, 0 );

		$token   = self::token();
		$expires = time() + self::LIFETIME;
		$id      = $this->invitations->create( $email, self::hash( $token ), $expires, $invited_by );

		return $this->get_invitation( $id ) + array( 'email_sent' => $this->mailer->send( $id, $email, $token, $expires ) );
	}

	/**
	 * Sends a pending or expired invitation again, with a new token and seven more days. The previous link stops
	 * working.
	 *
	 * @param int $id Invitation ID.
	 * @return array<string, mixed> Invitation, with `email_sent`.
	 * @throws Business_Error When the invitation was accepted or cancelled, or the address was invited again.
	 */
	public function resend( int $id ): array {
		$invitation = $this->find( $id );
		$this->refuse_closed( $invitation );
		$this->refuse_member( $invitation['email'] );
		$this->refuse_active_invitation( $invitation['email'], $id );

		$token   = self::token();
		$expires = time() + self::LIFETIME;
		$this->invitations->renew( $id, self::hash( $token ), $expires );

		return $this->get_invitation( $id ) + array( 'email_sent' => $this->mailer->send( $id, $invitation['email'], $token, $expires ) );
	}

	/**
	 * Cancels a pending or expired invitation. Accounts and access already granted are not touched.
	 *
	 * @param int $id Invitation ID.
	 * @return void
	 * @throws Business_Error When the invitation was accepted or cancelled.
	 */
	public function cancel( int $id ): void {
		$this->refuse_closed( $this->find( $id ) );

		$this->invitations->set_state( $id, self::STATUS_CANCELLED );
	}

	/**
	 * Checks an invitation link.
	 *
	 * The token is checked before anything is said about the invitation, so that a wrong or replaced link reveals
	 * nothing.
	 *
	 * @param int    $id    Invitation ID.
	 * @param string $token Token from the link.
	 * @return array<string, mixed> Invitation.
	 * @throws Business_Error When the link is invalid, or the invitation cannot be accepted any more.
	 */
	public function verify( int $id, string $token ): array {
		$invitation = $this->invitations->get( $id );

		if ( null === $invitation || '' === $token || ! hash_equals( $invitation['token_hash'], self::hash( $token ) ) ) {
			throw new Business_Error(
				'invitation_not_found',
				__( 'This invitation link is not valid. It may have been replaced by a newer one: use the latest email you received.', 'mada-commerce' ),
				404
			);
		}

		switch ( self::status( $invitation ) ) {
			case self::STATUS_ACCEPTED:
				throw Business_Error::refused( 'invitation_already_accepted', __( 'This invitation has already been accepted.', 'mada-commerce' ) );
			case self::STATUS_CANCELLED:
				throw Business_Error::refused( 'invitation_cancelled', __( 'This invitation was cancelled. Ask the shop for a new one.', 'mada-commerce' ) );
			case self::STATUS_EXPIRED:
				throw Business_Error::refused( 'invitation_expired', __( 'This invitation has expired. Ask the shop to send it again.', 'mada-commerce' ) );
		}

		return $invitation;
	}

	/**
	 * Accepts an invitation with the account of the current user, which becomes an active Collaborator.
	 *
	 * @param int     $id    Invitation ID.
	 * @param string  $token Token from the link.
	 * @param WP_User $user  Current user.
	 * @return void
	 * @throws Business_Error When the invitation cannot be accepted by this account.
	 */
	public function accept( int $id, string $token, WP_User $user ): void {
		$invitation = $this->verify( $id, $token );

		if ( 0 !== strcasecmp( $invitation['email'], (string) $user->user_email ) ) {
			throw Business_Error::refused(
				'invitation_email_mismatch',
				/* translators: %s: invited email address. */
				sprintf( __( 'This invitation is for %s. Log in with the account that uses this address.', 'mada-commerce' ), $invitation['email'] )
			);
		}

		if ( null !== $this->members->role( (int) $user->ID ) ) {
			throw Business_Error::conflict( 'already_member', __( 'This account is already a member of the shop.', 'mada-commerce' ) );
		}

		$this->members->save( (int) $user->ID, Roles::COLLABORATOR, Roles::STATUS_ACTIVE );
		$this->invitations->set_state( $id, self::STATUS_ACCEPTED, (int) $user->ID );
	}

	/**
	 * Public status of an invitation.
	 *
	 * @param array<string, mixed> $invitation Invitation record.
	 * @return string
	 */
	public static function status( array $invitation ): string {
		if ( self::STATUS_PENDING === $invitation['state'] && $invitation['expires'] <= time() ) {
			return self::STATUS_EXPIRED;
		}

		return $invitation['state'];
	}

	/**
	 * Public representation of an invitation. The token and its hash are never exposed.
	 *
	 * @param array<string, mixed> $invitation Invitation record.
	 * @return array<string, mixed>
	 */
	private function representation( array $invitation ): array {
		return array(
			'id'           => $invitation['id'],
			'email'        => $invitation['email'],
			'status'       => self::status( $invitation ),
			'date_created' => gmdate( 'Y-m-d\TH:i:s\Z', $invitation['created'] ),
			'date_expires' => gmdate( 'Y-m-d\TH:i:s\Z', $invitation['expires'] ),
			'invited_by'   => $invitation['invited_by'],
			'accepted_by'  => $invitation['accepted_by'],
		);
	}

	/**
	 * Loads an invitation.
	 *
	 * @param int $id Invitation ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the invitation does not exist.
	 */
	private function find( int $id ): array {
		$invitation = $this->invitations->get( $id );
		if ( null === $invitation ) {
			throw Business_Error::not_found( 'invitation' );
		}

		return $invitation;
	}

	/**
	 * Refuses an address whose account is already a member.
	 *
	 * @param string $email Address.
	 * @return void
	 * @throws Business_Error When the account is a member.
	 */
	private function refuse_member( string $email ): void {
		$user_id = email_exists( $email );

		if ( false !== $user_id && null !== $this->members->role( (int) $user_id ) ) {
			throw Business_Error::conflict( 'already_member', __( 'The account with this address is already a member of the shop.', 'mada-commerce' ) );
		}
	}

	/**
	 * Refuses a second valid invitation for the same address.
	 *
	 * @param string $email      Address.
	 * @param int    $exclude_id Invitation to ignore.
	 * @return void
	 * @throws Business_Error When another invitation is still valid.
	 */
	private function refuse_active_invitation( string $email, int $exclude_id ): void {
		foreach ( $this->invitations->pending_ids( $email ) as $id ) {
			$other = $this->invitations->get( $id );
			if ( $id !== $exclude_id && null !== $other && self::STATUS_PENDING === self::status( $other ) ) {
				throw Business_Error::conflict(
					'invitation_already_active',
					__( 'An invitation is already waiting for this address. Send it again instead.', 'mada-commerce' )
				);
			}
		}
	}

	/**
	 * Refuses to change an accepted or cancelled invitation.
	 *
	 * @param array<string, mixed> $invitation Invitation record.
	 * @return void
	 * @throws Business_Error When the invitation is closed.
	 */
	private function refuse_closed( array $invitation ): void {
		if ( in_array( self::status( $invitation ), array( self::STATUS_ACCEPTED, self::STATUS_CANCELLED ), true ) ) {
			throw Business_Error::conflict(
				'invitation_not_pending',
				__( 'This invitation was already accepted or cancelled. Create a new invitation if needed.', 'mada-commerce' )
			);
		}
	}

	/**
	 * New random token: 256 bits, URL-safe.
	 *
	 * @return string
	 */
	private static function token(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Hash of a token. The token is random and long, so a fast hash is enough.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function hash( string $token ): string {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}
}
