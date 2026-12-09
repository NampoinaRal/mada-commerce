<?php
/**
 * Environment requirements.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that the environment can run MadaCommerce.
 *
 * The check itself is a pure function of an environment snapshot, so it can be unit tested without WordPress.
 *
 * @since 0.1.0
 */
final class Requirements {

	public const PHP_TOO_OLD         = 'php_too_old';
	public const WORDPRESS_TOO_OLD   = 'wordpress_too_old';
	public const MULTISITE           = 'multisite_not_supported';
	public const WOOCOMMERCE_MISSING = 'woocommerce_missing';
	public const WOOCOMMERCE_TOO_OLD = 'woocommerce_too_old';

	/**
	 * Returns the unmet requirements for an environment snapshot.
	 *
	 * @param array{php_version: string, wp_version: string, is_multisite: bool, wc_version: ?string} $environment Snapshot. `wc_version` is null when WooCommerce is not active.
	 * @param array{php: string, wp: string, wc: string}                                              $minimums    Minimum versions.
	 * @return string[] Requirement codes, empty when everything is met.
	 */
	public static function unmet( array $environment, array $minimums ): array {
		$unmet = array();

		if ( version_compare( $environment['php_version'], $minimums['php'], '<' ) ) {
			$unmet[] = self::PHP_TOO_OLD;
		}

		if ( version_compare( $environment['wp_version'], $minimums['wp'], '<' ) ) {
			$unmet[] = self::WORDPRESS_TOO_OLD;
		}

		if ( $environment['is_multisite'] ) {
			$unmet[] = self::MULTISITE;
		}

		if ( null === $environment['wc_version'] ) {
			$unmet[] = self::WOOCOMMERCE_MISSING;
		} elseif ( version_compare( $environment['wc_version'], $minimums['wc'], '<' ) ) {
			$unmet[] = self::WOOCOMMERCE_TOO_OLD;
		}

		return $unmet;
	}

	/**
	 * Returns the unmet requirements of the current site.
	 *
	 * @return string[] Requirement codes.
	 */
	public static function unmet_for_current_site(): array {
		return self::unmet( self::current_environment(), self::minimums() );
	}

	/**
	 * Takes a snapshot of the current environment.
	 *
	 * @return array{php_version: string, wp_version: string, is_multisite: bool, wc_version: ?string}
	 */
	public static function current_environment(): array {
		global $wp_version;

		$wc_version = null;
		if ( class_exists( \WooCommerce::class ) && defined( 'WC_VERSION' ) ) {
			$wc_version = (string) constant( 'WC_VERSION' );
		}

		return array(
			'php_version'  => PHP_VERSION,
			'wp_version'   => (string) $wp_version,
			'is_multisite' => is_multisite(),
			'wc_version'   => $wc_version,
		);
	}

	/**
	 * Returns the minimum versions declared by the plugin.
	 *
	 * @return array{php: string, wp: string, wc: string}
	 */
	public static function minimums(): array {
		return array(
			'php' => MADACOMMERCE_MIN_PHP,
			'wp'  => MADACOMMERCE_MIN_WP,
			'wc'  => MADACOMMERCE_MIN_WC,
		);
	}

	/**
	 * Returns a translated explanation for a requirement code.
	 *
	 * @param string $code Requirement code.
	 * @return string
	 */
	public static function describe( string $code ): string {
		$minimums = self::minimums();

		switch ( $code ) {
			case self::PHP_TOO_OLD:
				/* translators: %s: minimum PHP version. */
				return sprintf( __( 'MadaCommerce requires PHP %s or later.', 'mada-commerce' ), $minimums['php'] );
			case self::WORDPRESS_TOO_OLD:
				/* translators: %s: minimum WordPress version. */
				return sprintf( __( 'MadaCommerce requires WordPress %s or later.', 'mada-commerce' ), $minimums['wp'] );
			case self::MULTISITE:
				return __( 'MadaCommerce does not support WordPress Multisite: one WordPress installation corresponds to one shop.', 'mada-commerce' );
			case self::WOOCOMMERCE_MISSING:
				return __( 'MadaCommerce requires WooCommerce to be installed and active.', 'mada-commerce' );
			case self::WOOCOMMERCE_TOO_OLD:
				/* translators: %s: minimum WooCommerce version. */
				return sprintf( __( 'MadaCommerce requires WooCommerce %s or later.', 'mada-commerce' ), $minimums['wc'] );
			default:
				return $code;
		}
	}
}
