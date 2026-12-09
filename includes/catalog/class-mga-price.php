<?php
/**
 * Malagasy ariary amounts.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Validation and formatting of prices in Malagasy ariary (MGA).
 *
 * A valid price is a strictly positive whole number of ariary, without decimals.
 *
 * @since 0.2.0
 */
final class Mga_Price {

	/**
	 * Most digits accepted, so that every valid price fits in a PHP integer.
	 */
	private const MAX_DIGITS = 15;

	/**
	 * Non-breaking space, used as thousands separator and before the currency symbol.
	 */
	private const SPACE = "\u{00A0}";

	/**
	 * Currency symbol.
	 */
	private const SYMBOL = 'Ar';

	/**
	 * Whether a value is a valid MGA price.
	 *
	 * Strings must be written in plain digits, as WooCommerce stores them: "15000" is valid; "15000.5", "15 000",
	 * "015000", "0" and "" are not.
	 *
	 * @param mixed $amount Amount to check.
	 * @return bool
	 */
	public static function is_valid( $amount ): bool {
		if ( is_int( $amount ) ) {
			return $amount > 0 && strlen( (string) $amount ) <= self::MAX_DIGITS;
		}

		return is_string( $amount ) && 1 === preg_match( '/^[1-9][0-9]{0,' . ( self::MAX_DIGITS - 1 ) . '}\z/', $amount );
	}

	/**
	 * Converts a valid price to an integer.
	 *
	 * @param mixed $amount Amount.
	 * @return int|null The amount, or null when it is not a valid MGA price.
	 */
	public static function to_int( $amount ): ?int {
		return self::is_valid( $amount ) ? (int) $amount : null;
	}

	/**
	 * Formats an amount for display, for example "35 000 Ar".
	 *
	 * Spaces are non-breaking, so that an amount never wraps over two lines.
	 *
	 * @param int $amount Amount in ariary.
	 * @return string
	 */
	public static function format( int $amount ): string {
		return number_format( $amount, 0, '', self::SPACE ) . self::SPACE . self::SYMBOL;
	}
}
