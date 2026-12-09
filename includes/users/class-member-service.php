<?php
/**
 * Shop member management.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Users;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Permissions\Capabilities;
use MadaCommerce\Permissions\Roles;
use WP_User;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Lists members, edits the personal profile, changes roles and statuses, and revokes access.
 *
 * WordPress accounts are never created nor deleted here: only the business membership changes.
 *
 * @since 0.2.0
 */
final class Member_Service {

	/**
	 * Action fired when a member loses access (deactivation or revocation). Mobile sessions listen to it.
	 */
	public const ACCESS_REVOKED_ACTION = 'madacommerce_member_access_revoked';

	/**
	 * User meta WordPress uses for an email change waiting for confirmation (see `profile.php`).
	 */
	private const PENDING_EMAIL_META = '_new_email';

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

	/*
	|--------------------------------------------------------------------------
	| Members
	|--------------------------------------------------------------------------
	*/

	/**
	 * Lists members, ordered by name.
	 *
	 * @param array{search?: string, role?: string, status?: string} $filters  Validated filters.
	 * @param int                                                    $page     Page number.
	 * @param int                                                    $per_page Page size.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function list_members( array $filters, int $page, int $per_page ): array {
		$meta_query = array(
			array(
				'key'     => Member_Repository::META_ROLE,
				'value'   => array( Roles::OWNER, Roles::COLLABORATOR ),
				'compare' => 'IN',
			),
		);
		if ( isset( $filters['role'] ) ) {
			$meta_query[0] = array(
				'key'   => Member_Repository::META_ROLE,
				'value' => $filters['role'],
			);
		}
		if ( isset( $filters['status'] ) ) {
			// A member without a valid status counts as inactive, like everywhere else.
			$meta_query[] = Roles::STATUS_ACTIVE === $filters['status']
				? array(
					'key'   => Member_Repository::META_STATUS,
					'value' => Roles::STATUS_ACTIVE,
				)
				: array(
					'relation' => 'OR',
					array(
						'key'     => Member_Repository::META_STATUS,
						'value'   => Roles::STATUS_ACTIVE,
						'compare' => '!=',
					),
					array(
						'key'     => Member_Repository::META_STATUS,
						'compare' => 'NOT EXISTS',
					),
				);
		}

		$args = array(
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Membership is stored in user meta by design; shops have few members.
			'meta_query' => $meta_query,
			'orderby'    => 'display_name',
			'order'      => 'ASC',
			'number'     => $per_page,
			'paged'      => $page,
		);
		if ( isset( $filters['search'] ) ) {
			$args['search']         = '*' . $filters['search'] . '*';
			$args['search_columns'] = array( 'display_name', 'user_email', 'user_nicename' );
		}

		$query = new \WP_User_Query( $args );

		return array(
			'items' => array_map( array( $this, 'member' ), $query->get_results() ),
			'total' => (int) $query->get_total(),
		);
	}

	/**
	 * Returns a member.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the user is not a member. Other accounts of the site are never exposed.
	 */
	public function get_member( int $user_id ): array {
		return $this->member( $this->find_member( $user_id ) );
	}

	/**
	 * Changes the role of a member.
	 *
	 * @param int   $actor_id User doing the change.
	 * @param int   $user_id  Member.
	 * @param mixed $role     Requested role.
	 * @return array<string, mixed> Updated member.
	 * @throws Business_Error When the change is refused.
	 */
	public function change_role( int $actor_id, int $user_id, $role ): array {
		$user = $this->find_member( $user_id );

		if ( ! Roles::is_role( $role ) ) {
			throw Business_Error::validation( array( 'role' => array( __( 'The role must be "owner" or "collaborator".', 'mada-commerce' ) ) ) );
		}

		$this->refuse_self( $actor_id, $user_id );

		if ( Roles::OWNER !== $role ) {
			$this->protect_last_owner( $user_id );
		}

		$this->members->save( $user_id, $role, (string) $this->members->status( $user_id ) );

		return $this->member( $user );
	}

	/**
	 * Activates or deactivates a member. Deactivation ends the mobile sessions at once.
	 *
	 * @param int   $actor_id User doing the change.
	 * @param int   $user_id  Member.
	 * @param mixed $status   Requested status.
	 * @return array<string, mixed> Updated member.
	 * @throws Business_Error When the change is refused.
	 */
	public function change_status( int $actor_id, int $user_id, $status ): array {
		$user = $this->find_member( $user_id );

		if ( ! Roles::is_status( $status ) ) {
			throw Business_Error::validation( array( 'status' => array( __( 'The status must be "active" or "inactive".', 'mada-commerce' ) ) ) );
		}

		$this->refuse_self( $actor_id, $user_id );

		if ( Roles::STATUS_INACTIVE === $status ) {
			$this->protect_last_owner( $user_id );
		}

		$this->members->save( $user_id, (string) $this->members->role( $user_id ), $status );

		if ( Roles::STATUS_INACTIVE === $status ) {
			$this->access_revoked( $user_id, 'deactivated' );
		}

		return $this->member( $user );
	}

	/**
	 * Removes the access of a member. The WordPress account and its content are kept.
	 *
	 * @param int $actor_id User doing the change.
	 * @param int $user_id  Member.
	 * @return void
	 * @throws Business_Error When the revocation is refused.
	 */
	public function revoke( int $actor_id, int $user_id ): void {
		$this->find_member( $user_id );
		$this->refuse_self( $actor_id, $user_id );
		$this->protect_last_owner( $user_id );

		$this->members->remove( $user_id );
		$this->access_revoked( $user_id, 'revoked' );
	}

	/*
	|--------------------------------------------------------------------------
	| Personal profile
	|--------------------------------------------------------------------------
	*/

	/**
	 * Returns the profile of the current member.
	 *
	 * The capabilities are given for display only: the server checks permissions on every request.
	 *
	 * @param int $user_id Current user.
	 * @return array<string, mixed>
	 * @throws Business_Error When the user is not a member.
	 */
	public function get_profile( int $user_id ): array {
		$user    = $this->find_member( $user_id );
		$pending = get_user_meta( $user_id, self::PENDING_EMAIL_META, true );

		$capabilities = array();
		foreach ( Capabilities::all() as $capability ) {
			if ( user_can( $user, $capability ) ) {
				$capabilities[] = $capability;
			}
		}

		return $this->member( $user ) + array(
			'pending_email' => is_array( $pending ) && isset( $pending['newemail'] ) ? (string) $pending['newemail'] : null,
			'description'   => (string) $user->description,
			'locale'        => (string) get_user_meta( $user_id, 'locale', true ),
			'capabilities'  => $capabilities,
		);
	}

	/**
	 * Updates the profile of the current member. Fields absent from the request keep their value.
	 *
	 * A new email address only replaces the current one after confirmation through a link sent to it, as in the
	 * WordPress profile screen.
	 *
	 * @param int                  $user_id Current user.
	 * @param array<string, mixed> $input   Request fields.
	 * @return array<string, mixed> Updated profile.
	 * @throws Business_Error When the data is invalid.
	 */
	public function update_profile( int $user_id, array $input ): array {
		$user   = $this->find_member( $user_id );
		$errors = array();
		$data   = array();

		foreach ( array( 'first_name', 'last_name' ) as $field ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			if ( null !== $input[ $field ] && ! is_string( $input[ $field ] ) ) {
				$errors[ $field ][] = __( 'This field must be text.', 'mada-commerce' );
				continue;
			}
			$data[ $field ] = sanitize_text_field( (string) $input[ $field ] );
		}

		if ( array_key_exists( 'display_name', $input ) ) {
			$name = is_string( $input['display_name'] ) ? sanitize_text_field( $input['display_name'] ) : '';
			if ( '' === $name ) {
				$errors['display_name'][] = __( 'The name is required.', 'mada-commerce' );
			} else {
				$data['display_name'] = $name;
			}
		}

		if ( array_key_exists( 'description', $input ) ) {
			if ( null !== $input['description'] && ! is_string( $input['description'] ) ) {
				$errors['description'][] = __( 'This field must be text.', 'mada-commerce' );
			} else {
				$data['description'] = sanitize_textarea_field( (string) $input['description'] );
			}
		}

		if ( array_key_exists( 'locale', $input ) ) {
			$locales = array_merge( array( '', 'en_US' ), get_available_languages() );
			if ( in_array( $input['locale'], $locales, true ) ) {
				$data['locale'] = $input['locale'];
			} else {
				$errors['locale'][] = __( 'This language is not installed on the site. Use an empty value for the site language.', 'mada-commerce' );
			}
		}

		$new_email = null;
		if ( array_key_exists( 'email', $input ) ) {
			$email = is_string( $input['email'] ) ? sanitize_email( $input['email'] ) : '';

			if ( ! is_email( $email ) || ( is_string( $input['email'] ) && trim( $input['email'] ) !== $email ) ) {
				$errors['email'][] = __( 'The email address is not valid.', 'mada-commerce' );
			} elseif ( 0 !== strcasecmp( $email, $user->user_email ) ) {
				$owner = email_exists( $email );
				if ( false !== $owner && (int) $owner !== $user_id ) {
					$errors['email'][] = __( 'This email address is already used by another account.', 'mada-commerce' );
				} else {
					$new_email = $email;
				}
			}
		}

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		if ( array() !== $data ) {
			$result = wp_update_user( array( 'ID' => $user_id ) + $data );
			if ( is_wp_error( $result ) ) {
				throw Business_Error::validation( array( 'profile' => array( $result->get_error_message() ) ) );
			}
		}

		if ( null !== $new_email ) {
			$this->request_email_change( $user, $new_email );
		}

		return $this->get_profile( $user_id );
	}

	/*
	|--------------------------------------------------------------------------
	| Helpers
	|--------------------------------------------------------------------------
	*/

	/**
	 * Public representation of a member. Nothing sensitive of the WordPress account is exposed.
	 *
	 * @param WP_User $user User.
	 * @return array<string, mixed>
	 */
	public function member( WP_User $user ): array {
		return array(
			'id'           => (int) $user->ID,
			'email'        => (string) $user->user_email,
			'display_name' => (string) $user->display_name,
			'first_name'   => (string) $user->first_name,
			'last_name'    => (string) $user->last_name,
			'role'         => $this->members->role( (int) $user->ID ),
			'status'       => $this->members->status( (int) $user->ID ),
		);
	}

	/**
	 * Loads a member.
	 *
	 * @param int $user_id User ID.
	 * @return WP_User
	 * @throws Business_Error When the user does not exist or is not a member.
	 */
	private function find_member( int $user_id ): WP_User {
		$user = get_userdata( $user_id );

		if ( ! $user instanceof WP_User || null === $this->members->role( $user_id ) ) {
			throw Business_Error::not_found( 'user' );
		}

		return $user;
	}

	/**
	 * Refuses a change of one's own role, status or access.
	 *
	 * @param int $actor_id User doing the change.
	 * @param int $user_id  Member.
	 * @return void
	 * @throws Business_Error When both are the same person.
	 */
	private function refuse_self( int $actor_id, int $user_id ): void {
		if ( $actor_id === $user_id ) {
			throw Business_Error::refused(
				'self_role_change_forbidden',
				__( 'You cannot change your own role, status or access. Ask another Owner.', 'mada-commerce' )
			);
		}
	}

	/**
	 * Refuses to remove the last active Owner.
	 *
	 * @param int $user_id Member losing the active Owner role.
	 * @return void
	 * @throws Business_Error When the member is the last active Owner.
	 */
	private function protect_last_owner( int $user_id ): void {
		if ( array( $user_id ) === $this->members->active_owner_ids() ) {
			throw Business_Error::conflict(
				'last_owner_protected',
				__( 'The shop needs at least one active Owner. Make another member Owner first.', 'mada-commerce' )
			);
		}
	}

	/**
	 * Announces that a member lost access.
	 *
	 * @param int    $user_id User ID.
	 * @param string $reason  `deactivated` or `revoked`.
	 * @return void
	 */
	private function access_revoked( int $user_id, string $reason ): void {
		/**
		 * Fires when a member loses access to the shop. Mobile sessions are revoked on this action.
		 *
		 * @since 0.2.0
		 *
		 * @param int    $user_id User ID.
		 * @param string $reason  `deactivated` or `revoked`.
		 */
		do_action( 'madacommerce_member_access_revoked', $user_id, $reason );
	}

	/**
	 * Stores the new address as pending and sends the confirmation link, in the format WordPress confirms in
	 * `profile.php`.
	 *
	 * @param WP_User $user  User.
	 * @param string  $email New address.
	 * @return void
	 */
	private function request_email_change( WP_User $user, string $email ): void {
		$pending = array(
			'hash'     => wp_generate_password( 32, false ),
			'newemail' => $email,
		);
		update_user_meta( $user->ID, self::PENDING_EMAIL_META, $pending );

		$switched = switch_to_user_locale( $user->ID );

		$sitename = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );

		/* translators: Do not translate USERNAME, ADMIN_URL, EMAIL, SITENAME, SITEURL: those are placeholders. */
		$text = __(
			'Hello ###USERNAME###,

You asked to change the email address of your account.

To confirm, open this link while logged in:
###ADMIN_URL###

If you did not ask for this change, ignore this email: your address stays the same.

This email was sent to ###EMAIL###

###SITENAME###
###SITEURL###',
			'mada-commerce'
		);

		/** This filter is documented in wp-includes/user.php */
		$content = apply_filters( 'new_user_email_content', $text, $pending ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress filter, applied as in the profile screen.
		$content = str_replace(
			array( '###USERNAME###', '###ADMIN_URL###', '###EMAIL###', '###SITENAME###', '###SITEURL###' ),
			array( $user->user_login, esc_url( self_admin_url( 'profile.php?newuseremail=' . $pending['hash'] ) ), $email, $sitename, home_url() ),
			$content
		);

		/* translators: %s: site title. */
		wp_mail( $email, sprintf( __( '[%s] Email change request', 'mada-commerce' ), $sitename ), $content );

		if ( $switched ) {
			restore_previous_locale();
		}
	}
}
