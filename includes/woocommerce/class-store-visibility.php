<?php
/**
 * WooCommerce "Coming soon" mode neutralization.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the shop public: turns off the WooCommerce "Coming soon" mode and hides its "Site visibility" settings.
 *
 * WooCommerce enables this mode on new installs. Visitors then see a holding page instead of the catalogue, and only
 * users who can manage WooCommerce get past it: shop members could neither see their shop nor launch it. MadaCommerce
 * does not use this mode.
 *
 * Nothing is written: the stored WooCommerce setting is kept, and comes back when MadaCommerce is deactivated. Only
 * the value WooCommerce reads is overridden.
 *
 * @since 0.2.0
 */
final class Store_Visibility {

	/**
	 * WooCommerce settings tab of the mode.
	 */
	public const SETTINGS_TAB = 'site-visibility';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'pre_option_woocommerce_coming_soon', array( $this, 'live' ) );
		add_filter( 'woocommerce_settings_tabs_array', array( $this, 'remove_settings_tab' ), PHP_INT_MAX );
	}

	/**
	 * Value of the "Coming soon" option: the shop is always live.
	 *
	 * @return string
	 */
	public function live(): string {
		return 'no';
	}

	/**
	 * Removes the "Site visibility" tab, whose choice would have no effect.
	 *
	 * @param array<string, string>|mixed $tabs Settings tabs.
	 * @return array<string, string>|mixed
	 */
	public function remove_settings_tab( $tabs ) {
		if ( is_array( $tabs ) ) {
			unset( $tabs[ self::SETTINGS_TAB ] );
		}

		return $tabs;
	}
}
