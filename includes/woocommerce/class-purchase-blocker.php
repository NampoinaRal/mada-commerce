<?php
/**
 * WooCommerce purchase funnel blocking.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Contact_Cart\Contact_Cart_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Turns off the WooCommerce purchase funnel for every product, fixed price included.
 *
 * The contact cart is the only way to select products. Each entry point is closed on the server, not only hidden:
 * purchasability, add to cart (classic and Store API), checkout (classic and Store API), payment gateways, and the
 * Cart and Checkout pages. Filters run last so that other extensions cannot reopen the funnel.
 *
 * @since 0.2.0
 */
final class Purchase_Blocker {

	/**
	 * Error code returned by the Store API.
	 */
	public const ERROR_CODE = 'madacommerce_purchase_disabled';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_is_purchasable', '__return_false', PHP_INT_MAX );
		add_filter( 'woocommerce_variation_is_purchasable', '__return_false', PHP_INT_MAX );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'reject_add_to_cart' ), PHP_INT_MAX );
		add_action( 'woocommerce_store_api_validate_add_to_cart', array( $this, 'reject_store_api_request' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'reject_checkout' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'reject_store_api_request' ) );
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'remove_payment_gateways' ), PHP_INT_MAX );
		add_action( 'template_redirect', array( $this, 'redirect_purchase_pages' ) );
		add_action( 'wp', array( $this, 'remove_variation_add_to_cart_button' ) );
		// Themes without a menu list every page: the Cart and Checkout pages would only lead to the contact cart.
		add_filter( 'wp_list_pages_excludes', array( $this, 'exclude_purchase_pages' ) );
		add_filter( 'get_pages', array( $this, 'hide_purchase_pages' ), 10, 2 );
	}

	/**
	 * Rejects every classic add to cart request (form, AJAX, cart session restore).
	 *
	 * @return bool Always false.
	 */
	public function reject_add_to_cart(): bool {
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( self::message(), 'error' );
		}

		return false;
	}

	/**
	 * Rejects Store API add to cart and checkout requests (block themes).
	 *
	 * @return void
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException Always, when the Store API is loaded.
	 */
	public function reject_store_api_request(): void {
		if ( class_exists( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException::class ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( esc_html( self::ERROR_CODE ), esc_html( self::message() ), 403 );
		}
	}

	/**
	 * Rejects the classic checkout.
	 *
	 * @return void
	 */
	public function reject_checkout(): void {
		wc_add_notice( self::message(), 'error' );
	}

	/**
	 * Removes every payment gateway: MadaCommerce takes no online payment.
	 *
	 * @return array<string, mixed> Always empty.
	 */
	public function remove_payment_gateways(): array {
		return array();
	}

	/**
	 * Sends visitors of the Cart and Checkout pages to the contact cart.
	 *
	 * @return void
	 */
	public function redirect_purchase_pages(): void {
		if ( ! function_exists( 'is_cart' ) || ! ( is_cart() || is_checkout() ) ) {
			return;
		}

		wp_safe_redirect( $this->redirect_url() );
		exit;
	}

	/**
	 * Where the Cart and Checkout pages lead.
	 *
	 * The contact cart page when it exists and is published, otherwise the shop page, otherwise the home page.
	 *
	 * @return string
	 */
	public function redirect_url(): string {
		$page_id = Contact_Cart_Page::id();

		if ( 0 !== $page_id && ! $this->is_purchase_page( $page_id ) ) {
			return (string) get_permalink( $page_id );
		}

		$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;

		if ( $shop_id > 0 && 'publish' === get_post_status( $shop_id ) && ! $this->is_purchase_page( $shop_id ) ) {
			return (string) get_permalink( $shop_id );
		}

		return home_url( '/' );
	}

	/**
	 * Leaves the Cart and Checkout pages out of the page lists of classic themes.
	 *
	 * @param int[]|mixed $excludes Excluded page IDs.
	 * @return int[]|mixed
	 */
	public function exclude_purchase_pages( $excludes ) {
		return is_array( $excludes ) ? array_merge( $excludes, $this->purchase_page_ids() ) : $excludes;
	}

	/**
	 * Leaves the Cart and Checkout pages out of the "Page List" block of block themes, on the public site only.
	 *
	 * @param \WP_Post[]|mixed     $pages Pages.
	 * @param array<string, mixed> $args  Query arguments.
	 * @return \WP_Post[]|mixed
	 */
	public function hide_purchase_pages( $pages, $args = array() ) {
		if ( ! is_array( $pages ) || is_admin() || wp_is_serving_rest_request() || ! empty( $args['include'] ) ) {
			return $pages;
		}

		$hidden = $this->purchase_page_ids();

		return array_values(
			array_filter(
				$pages,
				static fn( $page ): bool => ! $page instanceof \WP_Post || ! in_array( $page->ID, $hidden, true )
			)
		);
	}

	/**
	 * Removes the add to cart button of the variable product form, which would stay visible but disabled.
	 *
	 * Simple products need nothing: WooCommerce does not render their form when they are not purchasable.
	 *
	 * @return void
	 */
	public function remove_variation_add_to_cart_button(): void {
		remove_action( 'woocommerce_single_variation', 'woocommerce_single_variation_add_to_cart_button', 20 );
	}

	/**
	 * Message shown when a purchase is attempted.
	 *
	 * @return string
	 */
	public static function message(): string {
		return __( 'Online ordering is not available on this shop. Add products to your selection and send it to the seller.', 'mada-commerce' );
	}

	/**
	 * Whether a page is the WooCommerce Cart or Checkout page, to avoid a redirect loop.
	 *
	 * @param int $page_id Page ID.
	 * @return bool
	 */
	private function is_purchase_page( int $page_id ): bool {
		return in_array( $page_id, $this->purchase_page_ids(), true );
	}

	/**
	 * IDs of the WooCommerce Cart and Checkout pages that exist.
	 *
	 * @return int[]
	 */
	private function purchase_page_ids(): array {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return array();
		}

		return array_values( array_filter( array( (int) wc_get_page_id( 'cart' ), (int) wc_get_page_id( 'checkout' ) ), static fn( int $id ): bool => $id > 0 ) );
	}
}
