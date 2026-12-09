<?php
/**
 * Configuration diagnostic.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\System;

use MadaCommerce\Catalog\Catalog_Engine;
use MadaCommerce\Contact_Cart\Contact_Cart_Page;
use MadaCommerce\Core\Options;
use MadaCommerce\Core\Requirements;
use MadaCommerce\Users\Member_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Centralised check of the conditions MadaCommerce needs to run.
 *
 * Nothing is ever corrected automatically: the diagnostic only reports. Catalogue operations are blocked while a
 * catalogue check fails; authentication and member management stay available.
 *
 * @since 0.1.0
 */
final class System_Status {

	public const WOOCOMMERCE_ACTIVE     = 'woocommerce_active';
	public const WOOCOMMERCE_VERSION    = 'woocommerce_version';
	public const CURRENCY_MGA           = 'currency_mga';
	public const PRICE_DECIMALS_ZERO    = 'price_decimals_zero';
	public const PLUGIN_INITIALIZED     = 'plugin_initialized';
	public const FIRST_OWNER_DESIGNATED = 'first_owner_designated';
	public const CONTACT_CART_PAGE      = 'contact_cart_page';

	/**
	 * Required shop currency.
	 */
	public const CURRENCY = 'MGA';

	/**
	 * Catalogue engine.
	 *
	 * @var Catalog_Engine
	 */
	private Catalog_Engine $engine;

	/**
	 * Member repository.
	 *
	 * @var Member_Repository
	 */
	private Member_Repository $members;

	/**
	 * Constructor.
	 *
	 * @param Catalog_Engine    $engine  Catalogue engine.
	 * @param Member_Repository $members Member repository.
	 */
	public function __construct( Catalog_Engine $engine, Member_Repository $members ) {
		$this->engine  = $engine;
		$this->members = $members;
	}

	/**
	 * Runs every check.
	 *
	 * @return array<string, bool> Check code => passed.
	 */
	public function checks(): array {
		$available = $this->engine->is_available();
		$version   = $this->engine->version();

		return array(
			self::WOOCOMMERCE_ACTIVE     => $available,
			self::WOOCOMMERCE_VERSION    => $available && null !== $version && version_compare( $version, Requirements::minimums()['wc'], '>=' ),
			self::CURRENCY_MGA           => $available && self::CURRENCY === $this->engine->currency(),
			self::PRICE_DECIMALS_ZERO    => $available && 0 === $this->engine->price_decimals(),
			self::PLUGIN_INITIALIZED     => Options::is_initialized(),
			self::FIRST_OWNER_DESIGNATED => $this->members->has_any_owner(),
			self::CONTACT_CART_PAGE      => 0 !== Contact_Cart_Page::id(),
		);
	}

	/**
	 * Codes of the failed checks.
	 *
	 * @return string[]
	 */
	public function failed_checks(): array {
		return array_keys( array_filter( $this->checks(), static fn( bool $passed ): bool => ! $passed ) );
	}

	/**
	 * Whether catalogue operations may run.
	 *
	 * @return bool
	 */
	public function is_catalog_available(): bool {
		$checks = $this->checks();

		return $checks[ self::WOOCOMMERCE_ACTIVE ]
			&& $checks[ self::WOOCOMMERCE_VERSION ]
			&& $checks[ self::CURRENCY_MGA ]
			&& $checks[ self::PRICE_DECIMALS_ZERO ]
			&& $checks[ self::PLUGIN_INITIALIZED ];
	}

	/**
	 * Translated label of a check.
	 *
	 * @param string $code Check code.
	 * @return string
	 */
	public static function label( string $code ): string {
		switch ( $code ) {
			case self::WOOCOMMERCE_ACTIVE:
				return __( 'WooCommerce is installed and active', 'mada-commerce' );
			case self::WOOCOMMERCE_VERSION:
				/* translators: %s: minimum WooCommerce version. */
				return sprintf( __( 'WooCommerce version is %s or later', 'mada-commerce' ), Requirements::minimums()['wc'] );
			case self::CURRENCY_MGA:
				return __( 'WooCommerce currency is Malagasy ariary (MGA)', 'mada-commerce' );
			case self::PRICE_DECIMALS_ZERO:
				return __( 'WooCommerce prices use 0 decimals', 'mada-commerce' );
			case self::PLUGIN_INITIALIZED:
				return __( 'MadaCommerce settings are initialised', 'mada-commerce' );
			case self::FIRST_OWNER_DESIGNATED:
				return __( 'The first shop Owner is designated', 'mada-commerce' );
			case self::CONTACT_CART_PAGE:
				return __( 'The contact cart page is published', 'mada-commerce' );
			default:
				return $code;
		}
	}
}
