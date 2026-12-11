<?php
/**
 * Business errors.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Core;

defined( 'ABSPATH' ) || exit;

/**
 * An operation refused by a business rule: catalogue, members, invitations or settings.
 *
 * Carries a stable error code (see the error catalogue in the detailed design), an HTTP status and extra data. The
 * REST layer turns it into an error response; services never build HTTP responses themselves.
 *
 * @since 0.1.0
 */
final class Business_Error extends \Exception {

	/**
	 * Stable error code.
	 *
	 * @var string
	 */
	private string $error_code;

	/**
	 * HTTP status.
	 *
	 * @var int
	 */
	private int $status;

	/**
	 * Extra data (for example `errors` or `reasons`).
	 *
	 * @var array<string, mixed>
	 */
	private array $data;

	/**
	 * Constructor.
	 *
	 * @param string               $error_code Stable error code.
	 * @param string               $message    Translated message.
	 * @param int                  $status     HTTP status.
	 * @param array<string, mixed> $data       Extra data.
	 */
	public function __construct( string $error_code, string $message, int $status, array $data = array() ) {
		parent::__construct( $message );

		$this->error_code = $error_code;
		$this->status     = $status;
		$this->data       = $data;
	}

	/**
	 * Invalid data, field by field.
	 *
	 * @param array<string, string[]> $errors Field => messages. Nested fields use dots, for example `attributes.0.name`.
	 * @return self
	 */
	public static function validation( array $errors ): self {
		return new self( 'validation_error', __( 'The submitted data is invalid.', 'mada-commerce' ), 422, array( 'errors' => $errors ) );
	}

	/**
	 * Missing resource.
	 *
	 * @param string $resource_name Resource name, for example `product` or `variation`.
	 * @return self
	 */
	public static function not_found( string $resource_name ): self {
		return new self( $resource_name . '_not_found', __( 'The requested resource does not exist.', 'mada-commerce' ), 404 );
	}

	/**
	 * Product that breaks the catalogue rules and cannot be changed through MadaCommerce.
	 *
	 * @param string[] $reasons Compatibility reasons.
	 * @return self
	 */
	public static function incompatible( array $reasons ): self {
		return new self(
			'product_incompatible',
			__( 'This product was changed outside MadaCommerce and no longer follows the catalogue rules. Fix it in WooCommerce first.', 'mada-commerce' ),
			422,
			array( 'reasons' => array_values( $reasons ) )
		);
	}

	/**
	 * Variable product published without a valid variation.
	 *
	 * @return self
	 */
	public static function variation_required(): self {
		return new self(
			'variation_required',
			__( 'A variable product needs at least one valid variation before it can be published.', 'mada-commerce' ),
			422
		);
	}

	/**
	 * Request refused because of the current state of the resource.
	 *
	 * @param string $error_code Stable error code, for example `category_not_empty`.
	 * @param string $message    Translated message.
	 * @return self
	 */
	public static function conflict( string $error_code, string $message ): self {
		return new self( $error_code, $message, 409 );
	}

	/**
	 * Request refused although its data is well formed, for example `self_role_change_forbidden`.
	 *
	 * @param string $error_code Stable error code.
	 * @param string $message    Translated message.
	 * @return self
	 */
	public static function refused( string $error_code, string $message ): self {
		return new self( $error_code, $message, 422 );
	}

	/**
	 * Wrong credentials, or an invalid or expired token.
	 *
	 * @param string|null $message Message; by default about tokens.
	 * @return self
	 */
	public static function authentication_failed( ?string $message = null ): self {
		return new self( 'authentication_failed', $message ?? __( 'The token is invalid or expired.', 'mada-commerce' ), 401 );
	}

	/**
	 * Revoked or expired session.
	 *
	 * @return self
	 */
	public static function session_expired(): self {
		return new self( 'session_expired', __( 'Your session has ended. Log in again.', 'mada-commerce' ), 401 );
	}

	/**
	 * Replaced refresh token used again: the session was closed.
	 *
	 * @return self
	 */
	public static function refresh_token_reused(): self {
		return new self(
			'refresh_token_reused',
			__( 'This login was used from another place and has been closed for safety. Log in again.', 'mada-commerce' ),
			401
		);
	}

	/**
	 * Account whose shop access was removed.
	 *
	 * @return self
	 */
	public static function access_revoked(): self {
		return new self( 'access_revoked', __( 'This account no longer has access to the shop.', 'mada-commerce' ), 403 );
	}

	/**
	 * Deactivated member.
	 *
	 * @return self
	 */
	public static function account_disabled(): self {
		return new self( 'account_disabled', __( 'Your access to the shop is disabled.', 'mada-commerce' ), 403 );
	}

	/**
	 * Account without the required permission.
	 *
	 * @param string $message Message.
	 * @return self
	 */
	public static function forbidden( string $message ): self {
		return new self( 'forbidden', $message, 403 );
	}

	/**
	 * Too many attempts.
	 *
	 * @param int $retry_after Seconds to wait.
	 * @return self
	 */
	public static function rate_limited( int $retry_after ): self {
		return new self(
			'rate_limited',
			__( 'Too many attempts. Wait a moment before trying again.', 'mada-commerce' ),
			429,
			array( 'retry_after' => max( 1, $retry_after ) )
		);
	}

	/**
	 * Uploaded file refused.
	 *
	 * @param string $error_code `media_type_not_allowed` or `media_too_large`.
	 * @param string $message    Translated message.
	 * @return self
	 */
	public static function media_refused( string $error_code, string $message ): self {
		return new self( $error_code, $message, 422 );
	}

	/**
	 * Stable error code.
	 *
	 * @return string
	 */
	public function error_code(): string {
		return $this->error_code;
	}

	/**
	 * HTTP status.
	 *
	 * @return int
	 */
	public function status(): int {
		return $this->status;
	}

	/**
	 * Extra data.
	 *
	 * @return array<string, mixed>
	 */
	public function data(): array {
		return $this->data;
	}
}
