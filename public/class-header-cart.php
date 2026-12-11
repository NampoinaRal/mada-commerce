<?php
/**
 * Cart indicators of themes.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Front;

use MadaCommerce\Contact_Cart\Contact_Cart_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the WooCommerce cart indicators that themes show in their header with the "My selection" counter.
 *
 * The WooCommerce cart stays empty on a MadaCommerce shop: its indicators would always show 0 and lead to a cart the
 * buyer cannot use. They are replaced through the hooks WooCommerce and the themes offer; the theme files are not
 * changed.
 *
 * - Block themes: the WooCommerce "Mini-Cart" block.
 * - Storefront: the cart of the header and the cart of the bar shown at the bottom of phone screens.
 *
 * The WooCommerce cart fragments script, which refreshes those indicators after loading, is not loaded.
 *
 * Other classic themes print their own indicator: the theme integration guide explains how to place the counter.
 *
 * @since 0.1.0
 */
final class Header_Cart {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'render_block_woocommerce/mini-cart', array( $this, 'mini_cart_block' ), PHP_INT_MAX );
		// After the theme has added its hooks.
		add_action( 'wp', array( $this, 'replace_storefront_header_cart' ) );
		add_filter( 'storefront_handheld_footer_bar_links', array( $this, 'storefront_handheld_links' ), PHP_INT_MAX );

		// The WooCommerce script refreshing cart indicators after loading would put the empty cart back.
		add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_cart_fragments' ), PHP_INT_MAX );
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'remove_cart_fragments' ), PHP_INT_MAX );
	}

	/**
	 * Stops loading the WooCommerce cart fragments script.
	 *
	 * @return void
	 */
	public function dequeue_cart_fragments(): void {
		wp_dequeue_script( 'wc-cart-fragments' );
	}

	/**
	 * Removes the cart fragments that would replace the counters, for scripts that still request them.
	 *
	 * @param array<string, string>|mixed $fragments Markup by CSS selector.
	 * @return array<string, string>|mixed
	 */
	public function remove_cart_fragments( $fragments ) {
		if ( is_array( $fragments ) ) {
			unset( $fragments['a.cart-contents'], $fragments['a.footer-cart-contents'] );
		}

		return $fragments;
	}

	/**
	 * Markup of the "Mini-Cart" block: the selection counter, with the typography and alignment the theme gave the block.
	 *
	 * @param string|mixed $content Markup of the block.
	 * @return string
	 */
	public function mini_cart_block( $content = '' ): string {
		$classes = array( 'madacommerce-selection-count', 'is-header' );
		$style   = '';

		$processor = new \WP_HTML_Tag_Processor( is_string( $content ) ? $content : '' );
		if ( $processor->next_tag() ) {
			foreach ( preg_split( '/\s+/', (string) $processor->get_attribute( 'class' ) ) as $class ) {
				// The classes of the block's own styles would also bring the WooCommerce mini-cart behaviour.
				if ( 1 === preg_match( '/^(has-|align)/', $class ) ) {
					$classes[] = $class;
				}
			}
			$style = (string) $processor->get_attribute( 'style' );
		}

		$attributes = 'class="' . esc_attr( implode( ' ', array_unique( $classes ) ) ) . '"'
			. ( '' === $style ? '' : ' style="' . esc_attr( $style ) . '"' );

		return Public_Components::selection_count_html( $attributes );
	}

	/**
	 * Replaces the Storefront header cart, and its drop-down WooCommerce cart.
	 *
	 * @return void
	 */
	public function replace_storefront_header_cart(): void {
		$priority = has_action( 'storefront_header', 'storefront_header_cart' );
		if ( false === $priority ) {
			return;
		}

		remove_action( 'storefront_header', 'storefront_header_cart', $priority );
		add_action( 'storefront_header', array( $this, 'storefront_header_cart' ), $priority );
	}

	/**
	 * Prints the header counter in the place and with the classes of the Storefront cart.
	 *
	 * @return void
	 */
	public function storefront_header_cart(): void {
		echo '<ul id="site-header-cart" class="site-header-cart menu"><li>'
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
			. Public_Components::selection_count_html( 'class="madacommerce-selection-count cart-contents"', 'count' )
			. '</li></ul>';
	}

	/**
	 * Replaces the cart of the Storefront bar for phones.
	 *
	 * @param array<string, array<string, mixed>>|mixed $links Links of the bar.
	 * @return array<string, array<string, mixed>>|mixed
	 */
	public function storefront_handheld_links( $links ) {
		if ( ! is_array( $links ) ) {
			return $links;
		}

		unset( $links['cart'] );
		if ( null !== Contact_Cart_Page::url() ) {
			$links['cart'] = array(
				'priority' => 30,
				'callback' => array( $this, 'storefront_handheld_cart' ),
			);
		}

		return $links;
	}

	/**
	 * Prints the counter of the Storefront bar for phones.
	 *
	 * @return void
	 */
	public function storefront_handheld_cart(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		echo Public_Components::selection_count_html( 'class="madacommerce-selection-count footer-cart-contents"', 'count' );
	}
}
