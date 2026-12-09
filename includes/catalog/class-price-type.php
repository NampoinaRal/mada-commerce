<?php
/**
 * Price modes.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Price mode of a simple product or of a variation.
 *
 * A variable product never has a price mode of its own: each variation defines it.
 *
 * @since 0.2.0
 */
final class Price_Type {

	/**
	 * Post meta storing the price mode.
	 */
	public const META_KEY = '_madacommerce_price_type';

	/**
	 * The price is shown publicly.
	 */
	public const FIXED = 'fixed';

	/**
	 * No price is shown: the buyer asks the seller.
	 */
	public const ON_REQUEST = 'on_request';

	/**
	 * Every price mode.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array( self::FIXED, self::ON_REQUEST );
	}

	/**
	 * Whether a value is a known price mode.
	 *
	 * @param mixed $value Value to check.
	 * @return bool
	 */
	public static function is_valid( $value ): bool {
		return in_array( $value, self::all(), true );
	}

	/**
	 * Returns the effective price mode.
	 *
	 * Products created directly in WooCommerce have no stored mode. It is then deduced from the regular price, without
	 * being written: a price means `fixed`, no price means `on_request`. An unknown stored value is treated as missing.
	 *
	 * @param mixed  $stored        Stored price mode, if any.
	 * @param string $regular_price Regular price as stored by WooCommerce ('' when empty).
	 * @return string
	 */
	public static function resolve( $stored, string $regular_price ): string {
		if ( self::is_valid( $stored ) ) {
			return $stored;
		}

		return '' === $regular_price ? self::ON_REQUEST : self::FIXED;
	}
}
