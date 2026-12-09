<?php
/**
 * WooCommerce setup wizard.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Stops WooCommerce from forcing its setup wizard on the administrator.
 *
 * The wizard configures what MadaCommerce does not use (payments, shipping, taxes, store profile), and WooCommerce
 * redirects to it after activation and on every visit to WooCommerce › Home until it is completed or skipped.
 * MadaCommerce turns off both redirects. Nothing is written: the stored WooCommerce profile is kept, the wizard stays
 * reachable from its own URL, and the redirects come back when MadaCommerce is deactivated.
 *
 * The settings MadaCommerce needs (MGA currency, 0 decimals) are reported by the configuration diagnostic.
 *
 * @since 0.2.0
 */
final class Setup_Wizard {

	/**
	 * Option where WooCommerce stores its setup profile.
	 */
	private const PROFILE_OPTION = 'woocommerce_onboarding_profile';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Redirect after WooCommerce activation.
		add_filter( 'woocommerce_enable_setup_wizard', '__return_false', PHP_INT_MAX );

		// Redirect from WooCommerce › Home while the profile is neither completed nor skipped.
		add_filter( 'option_' . self::PROFILE_OPTION, array( $this, 'as_skipped' ), PHP_INT_MAX );
		add_filter( 'default_option_' . self::PROFILE_OPTION, array( $this, 'as_skipped' ), PHP_INT_MAX );
	}

	/**
	 * Presents the WooCommerce setup profile as skipped, unless it was completed.
	 *
	 * @param array<string, mixed>|mixed $profile Stored profile, or the default value when none is stored.
	 * @return array<string, mixed>
	 */
	public function as_skipped( $profile ): array {
		$profile = is_array( $profile ) ? $profile : array();

		if ( true !== ( $profile['completed'] ?? null ) ) {
			$profile['skipped'] = true;
		}

		return $profile;
	}
}
