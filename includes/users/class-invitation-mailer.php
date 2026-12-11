<?php
/**
 * Invitation emails.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Users;

use MadaCommerce\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the invitation email, in the language of the site.
 *
 * @since 0.1.0
 */
class Invitation_Mailer {

	/**
	 * Acceptance link of an invitation. The token only travels in this link.
	 *
	 * @param int    $invitation_id Invitation ID.
	 * @param string $token         Token.
	 * @return string
	 */
	public static function acceptance_url( int $invitation_id, string $token ): string {
		return add_query_arg(
			array(
				'action' => Invitation_Page::ACTION,
				'invite' => $invitation_id,
				'token'  => $token,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Sends an invitation.
	 *
	 * @param int    $invitation_id Invitation ID.
	 * @param string $email         Address.
	 * @param string $token         Token.
	 * @param int    $expires       Expiry timestamp.
	 * @return bool Whether WordPress handed the email over for delivery.
	 */
	public function send( int $invitation_id, string $email, string $token, int $expires ): bool {
		$switched = switch_to_locale( get_locale() );

		$shop = (string) Options::settings()['shop_name'];
		$shop = '' !== $shop ? $shop : wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );

		/* translators: %s: shop name. */
		$subject = sprintf( __( 'You are invited to manage %s', 'mada-commerce' ), $shop );

		$message = implode(
			"\n\n",
			array(
				/* translators: %s: shop name. */
				sprintf( __( 'You are invited to join the team of %s as a Collaborator: you will be able to manage its products.', 'mada-commerce' ), $shop ),
				__( 'To accept, open this link:', 'mada-commerce' ) . "\n" . self::acceptance_url( $invitation_id, $token ),
				/* translators: %s: expiry date. */
				sprintf( __( 'This invitation expires on %s.', 'mada-commerce' ), wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $expires ) ),
				__( 'If you do not know this shop, ignore this email.', 'mada-commerce' ),
			)
		);

		/**
		 * Filters the invitation email before it is sent.
		 *
		 * @since 0.1.0
		 *
		 * @param array{subject: string, message: string} $email         Subject and plain-text message.
		 * @param int                                      $invitation_id Invitation ID.
		 */
		$filtered = apply_filters(
			'madacommerce_invitation_email',
			array(
				'subject' => $subject,
				'message' => $message,
			),
			$invitation_id
		);

		$sent = wp_mail( $email, (string) $filtered['subject'], (string) $filtered['message'] );

		if ( $switched ) {
			restore_previous_locale();
		}

		return $sent;
	}
}
