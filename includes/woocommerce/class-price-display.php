<?php
/**
 * Public price display.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Catalog\Mga_Price;
use MadaCommerce\Catalog\Price_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Displays prices according to the MadaCommerce price modes.
 *
 * Fixed prices are shown in ariary, for example "35 000 Ar". Products and variations on request show nothing: no
 * mention, and never a zero or placeholder price. A variable product shows the range of its fixed prices only.
 * Presentation stays with the theme: only the price markup is changed.
 *
 * @since 0.2.0
 */
final class Price_Display {

	/**
	 * Product mapper.
	 *
	 * @var Product_Mapper
	 */
	private Product_Mapper $mapper;

	/**
	 * Constructor.
	 *
	 * @param Product_Mapper $mapper Product mapper.
	 */
	public function __construct( Product_Mapper $mapper ) {
		$this->mapper = $mapper;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_get_price_html', array( $this, 'price_html' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_variation_is_visible', array( $this, 'variation_is_visible' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_show_variation_price', '__return_true', PHP_INT_MAX );
		add_filter( 'woocommerce_available_variation', array( $this, 'variation_data' ), 10, 3 );
	}

	/**
	 * Replaces the price markup of simple products, variable products and variations.
	 *
	 * Other product types are not supported by MadaCommerce and keep the WooCommerce markup.
	 *
	 * @param string|mixed     $html    Price markup.
	 * @param \WC_Product|null $product Product.
	 * @return string|mixed
	 */
	public function price_html( $html, $product = null ) {
		if ( $product instanceof \WC_Product_Variable ) {
			return $this->variable_html( $product );
		}

		if ( $product instanceof \WC_Product_Simple || $product instanceof \WC_Product_Variation ) {
			$amount = $this->mapper->displayable_amount( $product );

			return null === $amount ? '' : self::amount_html( $amount );
		}

		return $html;
	}

	/**
	 * Shows enabled variations without a price. WooCommerce hides them, which would hide variations on request.
	 *
	 * @param bool|mixed $visible      Whether WooCommerce considers the variation visible.
	 * @param int|mixed  $variation_id Variation ID.
	 * @return bool
	 */
	public function variation_is_visible( $visible, $variation_id = 0 ): bool {
		return 'publish' === get_post_status( (int) $variation_id );
	}

	/**
	 * Adds the price mode to the variation data the product page script receives.
	 *
	 * @param array<string, mixed>|mixed $data      Variation data.
	 * @param \WC_Product|null           $product   Parent product.
	 * @param \WC_Product|null           $variation Variation.
	 * @return array<string, mixed>|mixed
	 */
	public function variation_data( $data, $product = null, $variation = null ) {
		if ( ! is_array( $data ) || ! $variation instanceof \WC_Product_Variation ) {
			return $data;
		}

		// The displayed mode: a fixed price that cannot be shown is presented as on request.
		$on_request         = null === $this->mapper->displayable_amount( $variation );
		$data['price_type'] = $on_request ? Price_Type::ON_REQUEST : Price_Type::FIXED;

		if ( $on_request ) {
			// No empty price wrapper: nothing at all is shown for a variation on request.
			$data['price_html'] = '';
		}

		return $data;
	}

	/**
	 * Price markup of a variable product.
	 *
	 * @param \WC_Product_Variable $product Variable product.
	 * @return string
	 */
	private function variable_html( \WC_Product_Variable $product ): string {
		$children = $product->get_visible_children();
		if ( array() !== $children ) {
			_prime_post_caches( $children );
		}

		$amounts = array();

		foreach ( $children as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! $variation instanceof \WC_Product_Variation ) {
				continue;
			}

			$amount = $this->mapper->displayable_amount( $variation );
			if ( null !== $amount ) {
				$amounts[] = $amount;
			}
		}

		// Variations on request are left out of the range; with no fixed price, nothing is shown.
		if ( array() === $amounts ) {
			return '';
		}

		$min = min( $amounts );
		$max = max( $amounts );

		if ( $min === $max ) {
			return self::amount_html( $min );
		}

		return sprintf(
			/* translators: 1: lowest price, 2: highest price. */
			esc_html__( '%1$s – %2$s', 'mada-commerce' ),
			self::amount_html( $min ),
			self::amount_html( $max )
		);
	}

	/**
	 * Markup of an amount, with the WooCommerce classes themes already style.
	 *
	 * @param int $amount Amount in ariary.
	 * @return string
	 */
	private static function amount_html( int $amount ): string {
		return '<span class="woocommerce-Price-amount amount"><bdi>' . esc_html( Mga_Price::format( $amount ) ) . '</bdi></span>';
	}
}
