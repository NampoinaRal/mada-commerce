<?php
/**
 * WooCommerce customer accounts.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Permissions\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps WooCommerce customer accounts out of MadaCommerce.
 *
 * Buyers browse and use the contact cart anonymously: they cannot register. WordPress accounts are for the people
 * who manage the shop, who must reach WordPress Admin even though WooCommerce treats low-privilege users as customers.
 *
 * @since 0.1.0
 */
final class Customer_Accounts {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'pre_option_woocommerce_enable_myaccount_registration', array( $this, 'disabled' ) );
		add_filter( 'pre_option_woocommerce_enable_signup_and_login_from_checkout', array( $this, 'disabled' ) );
		add_filter( 'woocommerce_registration_errors', array( $this, 'reject_registration' ), PHP_INT_MAX );
		add_filter( 'woocommerce_prevent_admin_access', array( $this, 'allow_member_admin_access' ), PHP_INT_MAX );
		add_filter( 'woocommerce_disable_admin_bar', array( $this, 'show_member_admin_bar' ), PHP_INT_MAX );
	}

	/**
	 * Value of a disabled WooCommerce yes/no option.
	 *
	 * @return string
	 */
	public function disabled(): string {
		return 'no';
	}

	/**
	 * Rejects every customer registration through WooCommerce (My Account form, checkout, Store API).
	 *
	 * @param \WP_Error|mixed $errors Registration errors.
	 * @return \WP_Error
	 */
	public function reject_registration( $errors ): \WP_Error {
		if ( ! $errors instanceof \WP_Error ) {
			$errors = new \WP_Error();
		}

		$errors->add( 'madacommerce_registration_disabled', __( 'Customer accounts are not available on this shop.', 'mada-commerce' ) );

		return $errors;
	}

	/**
	 * Lets shop members reach WordPress Admin; WooCommerce would otherwise send them to My Account.
	 *
	 * @param bool|mixed $prevent Whether WooCommerce prevents access.
	 * @return bool
	 */
	public function allow_member_admin_access( $prevent ): bool {
		return (bool) $prevent && ! current_user_can( Capabilities::ACCESS );
	}

	/**
	 * Keeps the admin bar for shop members; WooCommerce hides it for users it treats as customers.
	 *
	 * @param bool|mixed $disable Whether WooCommerce hides the admin bar.
	 * @return bool
	 */
	public function show_member_admin_bar( $disable ): bool {
		return (bool) $disable && ! current_user_can( Capabilities::ACCESS );
	}
}
