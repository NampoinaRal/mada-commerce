<?php
/**
 * Invitation storage.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Users;

use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Stores invitations in the private `madacommerce_invite` post type: no custom table, never public.
 *
 * An invitation record is an array with `id`, `email`, `state` (stored state: `pending`, `accepted` or `cancelled`),
 * `token_hash`, `created` and `expires` (Unix timestamps), `invited_by` and `accepted_by` (user IDs or null).
 *
 * @since 0.2.0
 */
final class Invitation_Repository {

	public const POST_TYPE = 'madacommerce_invite';

	private const META_EMAIL       = '_madacommerce_invite_email';
	private const META_TOKEN_HASH  = '_madacommerce_invite_token_hash';
	private const META_STATE       = '_madacommerce_invite_state';
	private const META_EXPIRES     = '_madacommerce_invite_expires';
	private const META_ACCEPTED_BY = '_madacommerce_invite_accepted_by';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ) );
	}

	/**
	 * Registers the post type: not public, not queryable, absent from menus and from the WordPress REST API.
	 *
	 * @return void
	 */
	public function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'query_var'           => false,
				'rewrite'             => false,
				'can_export'          => false,
				'supports'            => array( 'title', 'author' ),
			)
		);
	}

	/**
	 * Returns an invitation.
	 *
	 * @param int $id Invitation ID.
	 * @return array<string, mixed>|null
	 */
	public function get( int $id ): ?array {
		$post = get_post( $id );

		return $post instanceof WP_Post && self::POST_TYPE === $post->post_type ? $this->record( $post ) : null;
	}

	/**
	 * Creates an invitation.
	 *
	 * @param string $email      Lowercase address.
	 * @param string $token_hash Hash of the token.
	 * @param int    $expires    Expiry timestamp.
	 * @param int    $invited_by User who invites.
	 * @return int Invitation ID.
	 * @throws \RuntimeException When WordPress cannot store it.
	 */
	public function create( string $email, string $token_hash, int $expires, int $invited_by ): int {
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'post_title'  => $email,
				'post_author' => $invited_by,
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( esc_html( $id->get_error_message() ) );
		}

		update_post_meta( $id, self::META_EMAIL, $email );
		update_post_meta( $id, self::META_TOKEN_HASH, $token_hash );
		update_post_meta( $id, self::META_STATE, Invitation_Service::STATUS_PENDING );
		update_post_meta( $id, self::META_EXPIRES, $expires );

		return (int) $id;
	}

	/**
	 * Replaces the token and the expiry of an invitation.
	 *
	 * @param int    $id         Invitation ID.
	 * @param string $token_hash Hash of the new token.
	 * @param int    $expires    New expiry timestamp.
	 * @return void
	 */
	public function renew( int $id, string $token_hash, int $expires ): void {
		update_post_meta( $id, self::META_TOKEN_HASH, $token_hash );
		update_post_meta( $id, self::META_EXPIRES, $expires );
	}

	/**
	 * Changes the stored state of an invitation.
	 *
	 * @param int      $id          Invitation ID.
	 * @param string   $state       `accepted` or `cancelled`.
	 * @param int|null $accepted_by User who accepted.
	 * @return void
	 */
	public function set_state( int $id, string $state, ?int $accepted_by = null ): void {
		update_post_meta( $id, self::META_STATE, $state );

		if ( null !== $accepted_by ) {
			update_post_meta( $id, self::META_ACCEPTED_BY, $accepted_by );
		}
	}

	/**
	 * IDs of the invitations still waiting for an answer for an address, expired or not.
	 *
	 * @param string $email Lowercase address.
	 * @return int[]
	 */
	public function pending_ids( string $email ): array {
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Invitations are few.
				'meta_query'     => array(
					array(
						'key'   => self::META_EMAIL,
						'value' => $email,
					),
					array(
						'key'   => self::META_STATE,
						'value' => Invitation_Service::STATUS_PENDING,
					),
				),
			)
		);

		return array_map( 'intval', $query->posts );
	}

	/**
	 * Returns one page of invitations, newest first.
	 *
	 * @param string|null $status   Public status filter (`pending`, `accepted`, `expired`, `cancelled`), or null.
	 * @param int         $now      Current timestamp, which separates pending from expired.
	 * @param int         $page     Page number.
	 * @param int         $per_page Page size.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function query( ?string $status, int $now, int $page, int $per_page ): array {
		$meta_query = array();

		if ( Invitation_Service::STATUS_ACCEPTED === $status || Invitation_Service::STATUS_CANCELLED === $status ) {
			$meta_query[] = array(
				'key'   => self::META_STATE,
				'value' => $status,
			);
		} elseif ( null !== $status ) {
			$meta_query = array(
				array(
					'key'   => self::META_STATE,
					'value' => Invitation_Service::STATUS_PENDING,
				),
				array(
					'key'     => self::META_EXPIRES,
					'value'   => $now,
					'compare' => Invitation_Service::STATUS_PENDING === $status ? '>' : '<=',
					'type'    => 'NUMERIC',
				),
			);
		}

		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Invitations are few.
				'meta_query'     => $meta_query,
			)
		);

		return array(
			'items' => array_map( array( $this, 'record' ), $query->posts ),
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Converts a post to an invitation record.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private function record( WP_Post $post ): array {
		$accepted_by = (int) get_post_meta( $post->ID, self::META_ACCEPTED_BY, true );

		return array(
			'id'          => (int) $post->ID,
			'email'       => (string) get_post_meta( $post->ID, self::META_EMAIL, true ),
			'state'       => (string) get_post_meta( $post->ID, self::META_STATE, true ),
			'token_hash'  => (string) get_post_meta( $post->ID, self::META_TOKEN_HASH, true ),
			'created'     => (int) strtotime( $post->post_date_gmt . ' UTC' ),
			'expires'     => (int) get_post_meta( $post->ID, self::META_EXPIRES, true ),
			'invited_by'  => $post->post_author > 0 ? (int) $post->post_author : null,
			'accepted_by' => $accepted_by > 0 ? $accepted_by : null,
		);
	}
}
