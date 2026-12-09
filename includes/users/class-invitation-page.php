<?php
/**
 * Invitation acceptance page.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Users;

use MadaCommerce\Admin\Shop_Menu;
use MadaCommerce\Core\Business_Error;
use MadaCommerce\Core\Options;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * The page the invitation email links to, served by `admin-post.php` for visitors and logged-in users alike.
 *
 * 1. The link carries the token once: it is checked, moved to a short-lived HttpOnly cookie, and the page reloads
 *    without it, so that it does not stay in the history or leak through the referrer.
 * 2. A visitor logs in with the invited account, or creates it when the address has none. The account is created
 *    with the WordPress functions, as a subscriber, and receives the standard link to choose a password.
 * 3. A logged-in user with the invited address confirms; the acceptance is a POST with a nonce.
 *
 * @since 0.2.0
 */
final class Invitation_Page {

	public const ACTION = 'madacommerce_invitation';

	private const COOKIE          = 'madacommerce_invitation';
	private const COOKIE_LIFETIME = HOUR_IN_SECONDS;
	private const NONCE           = 'madacommerce_invitation';

	/**
	 * Invitation service.
	 *
	 * @var Invitation_Service
	 */
	private Invitation_Service $invitations;

	/**
	 * Member repository.
	 *
	 * @var Member_Repository
	 */
	private Member_Repository $members;

	/**
	 * Constructor.
	 *
	 * @param Invitation_Service $invitations Invitation service.
	 * @param Member_Repository  $members     Member repository.
	 */
	public function __construct( Invitation_Service $invitations, Member_Repository $members ) {
		$this->invitations = $invitations;
		$this->members     = $members;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * URL of the page, without token.
	 *
	 * @return string
	 */
	public static function url(): string {
		return add_query_arg( 'action', self::ACTION, admin_url( 'admin-post.php' ) );
	}

	/**
	 * Serves the request and stops.
	 *
	 * @return void
	 */
	public function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- respond() checks the nonce of every POST.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : null;
		$result = $this->respond( $method, wp_unslash( $_GET ), wp_unslash( $_POST ), $cookie );
		// phpcs:enable

		nocache_headers();
		send_frame_options_header();
		header( 'Referrer-Policy: no-referrer' );

		if ( array_key_exists( 'cookie', $result ) ) {
			$this->set_cookie( $result['cookie'] );
		}

		if ( isset( $result['redirect'] ) ) {
			wp_safe_redirect( $result['redirect'] );
			exit;
		}

		status_header( $result['status'] ?? 200 );
		echo $result['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by page(), which escapes every value.
		exit;
	}

	/**
	 * Decides the response of a request.
	 *
	 * @param string               $method HTTP method.
	 * @param array<string, mixed> $query  Query parameters, unslashed.
	 * @param array<string, mixed> $post   Form fields, unslashed.
	 * @param string|null          $cookie Invitation cookie.
	 * @return array{redirect?: string, cookie?: string|null, html?: string, status?: int} `cookie` null clears it.
	 */
	public function respond( string $method, array $query, array $post, ?string $cookie ): array {
		// Step 1: the link from the email.
		if ( isset( $query['token'] ) ) {
			$id    = absint( $query['invite'] ?? 0 );
			$token = is_string( $query['token'] ) ? $query['token'] : '';

			try {
				$this->invitations->verify( $id, $token );
			} catch ( Business_Error $error ) {
				return $this->error_page( $error );
			}

			return array(
				'cookie'   => $id . '.' . $token,
				'redirect' => self::url(),
			);
		}

		list( $id, $token ) = self::parse_cookie( $cookie );

		try {
			$invitation = $this->invitations->verify( $id, $token );
		} catch ( Business_Error $error ) {
			return $this->error_page( $error ) + array( 'cookie' => null );
		}

		if ( 'POST' === $method ) {
			$nonce = is_string( $post['_wpnonce'] ?? null ) ? $post['_wpnonce'] : '';
			if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
				return $this->page(
					__( 'The page expired', 'mada-commerce' ),
					'<p>' . esc_html__( 'Reload the page and try again.', 'mada-commerce' ) . '</p>'
					. '<p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Reload', 'mada-commerce' ) . '</a></p>',
					403
				);
			}

			$step = $post['step'] ?? '';
			if ( 'accept' === $step && is_user_logged_in() ) {
				return $this->accept( $id, $token );
			}
			if ( 'create_account' === $step && ! is_user_logged_in() ) {
				return $this->create_account( $invitation, $post );
			}
		}

		return is_user_logged_in()
			? $this->confirmation_page( $invitation, wp_get_current_user() )
			: $this->visitor_page( $invitation );
	}

	/**
	 * Accepts the invitation with the current account.
	 *
	 * @param int    $id    Invitation ID.
	 * @param string $token Token.
	 * @return array<string, mixed>
	 */
	private function accept( int $id, string $token ): array {
		try {
			$this->invitations->accept( $id, $token, wp_get_current_user() );
		} catch ( Business_Error $error ) {
			return $this->error_page( $error );
		}

		return array(
			'cookie'   => null,
			'redirect' => admin_url( 'admin.php?page=' . Shop_Menu::PAGE_SLUG ),
		);
	}

	/**
	 * Creates the account of the invited address.
	 *
	 * @param array<string, mixed> $invitation Invitation record.
	 * @param array<string, mixed> $post       Form fields.
	 * @return array<string, mixed>
	 */
	private function create_account( array $invitation, array $post ): array {
		if ( false !== email_exists( $invitation['email'] ) ) {
			return $this->visitor_page( $invitation );
		}

		$user_id = wp_insert_user(
			array(
				'user_login' => self::unique_login( $invitation['email'] ),
				'user_email' => $invitation['email'],
				'user_pass'  => wp_generate_password( 32 ),
				'first_name' => is_string( $post['first_name'] ?? null ) ? sanitize_text_field( $post['first_name'] ) : '',
				'last_name'  => is_string( $post['last_name'] ?? null ) ? sanitize_text_field( $post['last_name'] ) : '',
				'role'       => 'subscriber',
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return $this->page( __( 'The account could not be created', 'mada-commerce' ), '<p>' . esc_html( $user_id->get_error_message() ) . '</p>', 500 );
		}

		wp_new_user_notification( $user_id, null, 'user' );

		return $this->page(
			__( 'Check your inbox', 'mada-commerce' ),
			'<p>' . esc_html(
				sprintf(
					/* translators: %s: email address. */
					__( 'Your account was created. We sent a link to %s to choose your password.', 'mada-commerce' ),
					$invitation['email']
				)
			) . '</p><p>' . esc_html__( 'Then open the invitation link from the first email again to join the shop.', 'mada-commerce' ) . '</p>'
		);
	}

	/**
	 * Page for a visitor: log in, or create the account when the address has none.
	 *
	 * @param array<string, mixed> $invitation Invitation record.
	 * @return array<string, mixed>
	 */
	private function visitor_page( array $invitation ): array {
		$intro = '<p>' . esc_html(
			sprintf(
				/* translators: 1: shop name, 2: email address. */
				__( 'You are invited to manage %1$s. The invitation is for %2$s.', 'mada-commerce' ),
				self::shop_name(),
				$invitation['email']
			)
		) . '</p>';

		if ( false !== email_exists( $invitation['email'] ) ) {
			return $this->page(
				__( 'Log in to accept', 'mada-commerce' ),
				$intro . '<p>' . esc_html__( 'An account already uses this address. Log in with it to continue.', 'mada-commerce' ) . '</p>'
				. '<p class="submit"><a class="button button-primary button-large" href="' . esc_url( wp_login_url( self::url() ) ) . '">' . esc_html__( 'Log in', 'mada-commerce' ) . '</a></p>'
				. '<p><a href="' . esc_url( wp_lostpassword_url( self::url() ) ) . '">' . esc_html__( 'Lost your password?', 'mada-commerce' ) . '</a></p>'
			);
		}

		return $this->page(
			__( 'Create your account', 'mada-commerce' ),
			$intro . '<form method="post" action="' . esc_url( self::url() ) . '">'
			. wp_nonce_field( self::NONCE, '_wpnonce', true, false )
			. '<input type="hidden" name="step" value="create_account">'
			. '<p><label for="first_name">' . esc_html__( 'First name', 'mada-commerce' ) . '</label><input type="text" class="input" name="first_name" id="first_name" autocomplete="given-name"></p>'
			. '<p><label for="last_name">' . esc_html__( 'Last name', 'mada-commerce' ) . '</label><input type="text" class="input" name="last_name" id="last_name" autocomplete="family-name"></p>'
			. '<p class="description">' . esc_html__( 'You will receive an email to choose your password.', 'mada-commerce' ) . '</p>'
			. '<p class="submit"><button type="submit" class="button button-primary button-large">' . esc_html__( 'Create my account', 'mada-commerce' ) . '</button></p>'
			. '</form>'
			. '<p>' . esc_html__( 'Already have an account?', 'mada-commerce' ) . ' <a href="' . esc_url( wp_login_url( self::url() ) ) . '">' . esc_html__( 'Log in', 'mada-commerce' ) . '</a></p>'
		);
	}

	/**
	 * Page for a logged-in user: confirm, or explain why this account cannot accept.
	 *
	 * @param array<string, mixed> $invitation Invitation record.
	 * @param WP_User              $user       Current user.
	 * @return array<string, mixed>
	 */
	private function confirmation_page( array $invitation, WP_User $user ): array {
		if ( 0 !== strcasecmp( $invitation['email'], (string) $user->user_email ) ) {
			return $this->page(
				__( 'Wrong account', 'mada-commerce' ),
				'<p>' . esc_html(
					sprintf(
						/* translators: 1: invited email address, 2: email of the current account. */
						__( 'This invitation is for %1$s, but you are logged in as %2$s.', 'mada-commerce' ),
						$invitation['email'],
						$user->user_email
					)
				) . '</p>'
				. '<p class="submit"><a class="button button-primary button-large" href="' . esc_url( wp_logout_url( self::url() ) ) . '">' . esc_html__( 'Log out and continue', 'mada-commerce' ) . '</a></p>',
				403
			);
		}

		if ( null !== $this->members->role( (int) $user->ID ) ) {
			return $this->page(
				__( 'Already a member', 'mada-commerce' ),
				'<p>' . esc_html__( 'Your account is already a member of the shop.', 'mada-commerce' ) . '</p>'
				. '<p class="submit"><a class="button button-primary button-large" href="' . esc_url( admin_url( 'admin.php?page=' . Shop_Menu::PAGE_SLUG ) ) . '">' . esc_html__( 'Go to the shop', 'mada-commerce' ) . '</a></p>'
			);
		}

		return $this->page(
			__( 'Join the shop', 'mada-commerce' ),
			'<p>' . esc_html(
				sprintf(
					/* translators: %s: shop name. */
					__( 'You are invited to manage %s as a Collaborator: you will be able to manage its products, categories and images.', 'mada-commerce' ),
					self::shop_name()
				)
			) . '</p>'
			. '<form method="post" action="' . esc_url( self::url() ) . '">'
			. wp_nonce_field( self::NONCE, '_wpnonce', true, false )
			. '<input type="hidden" name="step" value="accept">'
			. '<p class="submit"><button type="submit" class="button button-primary button-large">' . esc_html__( 'Accept the invitation', 'mada-commerce' ) . '</button></p>'
			. '</form>'
		);
	}

	/**
	 * Page explaining why the invitation cannot be used.
	 *
	 * @param Business_Error $error Error.
	 * @return array<string, mixed>
	 */
	private function error_page( Business_Error $error ): array {
		return $this->page(
			__( 'Invitation unavailable', 'mada-commerce' ),
			'<p>' . esc_html( $error->getMessage() ) . '</p>',
			$error->status()
		);
	}

	/**
	 * Builds a page with the layout of the WordPress login screen.
	 *
	 * @param string $title  Title, plain text.
	 * @param string $body   Body, escaped HTML.
	 * @param int    $status HTTP status.
	 * @return array{html: string, status: int}
	 */
	private function page( string $title, string $body, int $status = 200 ): array {
		ob_start();
		wp_print_styles( array( 'login' ) );
		$styles = (string) ob_get_clean();

		$html = '<!DOCTYPE html><html ' . get_language_attributes() . '><head>'
			. '<meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1">'
			. '<meta name="robots" content="noindex, nofollow">'
			. '<title>' . esc_html( $title . ' – ' . self::shop_name() ) . '</title>'
			. $styles
			. '</head><body class="login wp-core-ui"><div id="login">'
			. '<h1 style="text-align:center;font-size:20px;margin-bottom:24px">' . esc_html( self::shop_name() ) . '</h1>'
			. '<div class="message" style="padding:20px 24px"><h2 style="margin-top:0">' . esc_html( $title ) . '</h2>' . $body . '</div>'
			. '</div></body></html>';

		return array(
			'html'   => $html,
			'status' => $status,
		);
	}

	/**
	 * Sets or clears the invitation cookie.
	 *
	 * @param string|null $value Value, or null to clear.
	 * @return void
	 */
	private function set_cookie( ?string $value ): void {
		$expires = null === $value ? time() - YEAR_IN_SECONDS : time() + self::COOKIE_LIFETIME;

		setcookie(
			self::COOKIE,
			(string) $value,
			array(
				'expires'  => $expires,
				'path'     => ADMIN_COOKIE_PATH,
				'domain'   => (string) COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Reads the invitation cookie.
	 *
	 * @param string|null $cookie Cookie value.
	 * @return array{0: int, 1: string} Invitation ID and token; 0 and empty when missing.
	 */
	private static function parse_cookie( ?string $cookie ): array {
		if ( null === $cookie || 1 !== preg_match( '/^([1-9][0-9]*)\.([a-f0-9]{64})\z/', $cookie, $matches ) ) {
			return array( 0, '' );
		}

		return array( (int) $matches[1], $matches[2] );
	}

	/**
	 * A free login name derived from an email address.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	private static function unique_login( string $email ): string {
		$base   = sanitize_user( (string) strstr( $email, '@', true ), true );
		$base   = '' !== $base ? substr( $base, 0, 50 ) : 'member';
		$login  = $base;
		$suffix = 2;

		while ( false !== username_exists( $login ) ) {
			$login = $base . $suffix;
			++$suffix;
		}

		return $login;
	}

	/**
	 * Shop name, or the site title when it is not set.
	 *
	 * @return string
	 */
	private static function shop_name(): string {
		$name = (string) Options::settings()['shop_name'];

		return '' !== $name ? $name : wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	}
}
