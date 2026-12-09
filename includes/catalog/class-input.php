<?php
/**
 * Request field parsing.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Parsing rules shared by the catalogue services.
 *
 * @since 0.2.0
 */
final class Input {

	/**
	 * Converts a submitted ID.
	 *
	 * @param mixed $value Submitted value: a positive integer or its decimal string.
	 * @return int|null Positive ID, or null.
	 */
	public static function id( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}

		if ( is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*\z/', $value ) ) {
			return (int) $value;
		}

		return null;
	}

	/**
	 * Reads a required single-line text field, such as a name.
	 *
	 * @param array<string, mixed>    $input  Request fields.
	 * @param string                  $field  Field name.
	 * @param array<string, string[]> $errors Errors, completed by reference.
	 * @return string|null The sanitized text, or null when absent or invalid.
	 */
	public static function name( array $input, string $field, array &$errors ): ?string {
		if ( ! array_key_exists( $field, $input ) ) {
			return null;
		}

		$value = is_string( $input[ $field ] ) ? sanitize_text_field( $input[ $field ] ) : '';
		if ( '' === $value ) {
			$errors[ $field ][] = __( 'The name is required.', 'mada-commerce' );
			return null;
		}

		return $value;
	}

	/**
	 * Reads an optional plain-text description. Null is read as an empty text.
	 *
	 * @param array<string, mixed>    $input  Request fields.
	 * @param string                  $field  Field name.
	 * @param array<string, string[]> $errors Errors, completed by reference.
	 * @return string|null The sanitized text, or null when absent or invalid.
	 */
	public static function description( array $input, string $field, array &$errors ): ?string {
		if ( ! array_key_exists( $field, $input ) ) {
			return null;
		}

		if ( null !== $input[ $field ] && ! is_string( $input[ $field ] ) ) {
			$errors[ $field ][] = __( 'This field must be text.', 'mada-commerce' );
			return null;
		}

		return sanitize_textarea_field( (string) $input[ $field ] );
	}
}
