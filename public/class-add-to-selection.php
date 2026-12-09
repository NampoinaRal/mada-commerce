<?php
/**
 * "Add to my selection" button.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Front;

use MadaCommerce\Catalog\Price_Type;
use MadaCommerce\WooCommerce\Product_Mapper;

defined( 'ABSPATH' ) || exit;

/**
 * The "Add to my selection" button, which replaces the WooCommerce purchase buttons.
 *
 * It is placed where WooCommerce places its own button, through the hooks both kinds of themes run:
 *
 * - Product page, simple product: after the `woocommerce_simple_add_to_cart` action, with a quantity field. Classic
 *   themes run it in the product summary, and the WooCommerce "Add to cart form" block of block themes runs it too.
 * - Product page, variable product: in the variation form (`woocommerce_single_variation`), in place of the removed
 *   WooCommerce button. The line added is the variation chosen.
 * - Product lists: the `woocommerce_loop_add_to_cart_link` filter, which classic lists and the WooCommerce "Add to
 *   cart button" block both apply. A simple product gets the button; a variable product keeps the link to its page,
 *   where the buyer chooses the options.
 *
 * The `madacommerce/add-to-selection` block and the `[madacommerce_add_to_selection]` shortcode place it anywhere
 * else. The public script adds the line to the selection kept in the browser.
 *
 * @since 0.2.0
 */
final class Add_To_Selection {

	public const BLOCK     = 'madacommerce/add-to-selection';
	public const SHORTCODE = 'madacommerce_add_to_selection';

	public const CONTEXT_SINGLE = 'single';
	public const CONTEXT_LOOP   = 'loop';

	/**
	 * WooCommerce classes of a purchase button that would make its scripts act on ours.
	 */
	private const FOREIGN_CLASSES = array( 'add_to_cart_button', 'ajax_add_to_cart', 'wc-interactive', 'single_add_to_cart_button' );

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// WooCommerce renders nothing at priority 30 for a product that cannot be purchased.
		add_action( 'woocommerce_simple_add_to_cart', array( $this, 'render_single' ), 31 );
		// The removed WooCommerce variation button was at priority 20.
		add_action( 'woocommerce_single_variation', array( $this, 'render_single' ), 20 );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'loop_link' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'loop_link_text' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_product_add_to_cart_description', array( $this, 'loop_link_description' ), PHP_INT_MAX, 2 );
		add_action( 'init', array( $this, 'register_shortcode' ) );
	}

	/**
	 * Registers the shortcode.
	 *
	 * @return void
	 */
	public function register_shortcode(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
	}

	/**
	 * Prints the button of the current product, on its page.
	 *
	 * @return void
	 */
	public function render_single(): void {
		$product = $GLOBALS['product'] ?? null;
		if ( $product instanceof \WC_Product ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
			echo self::html( $product, self::CONTEXT_SINGLE );
		}
	}

	/**
	 * Replaces the button of a simple product in product lists.
	 *
	 * @param string|mixed $html    WooCommerce link or block markup.
	 * @param mixed        $product Product.
	 * @return string|mixed
	 */
	public function loop_link( $html, $product = null ) {
		if ( ! is_string( $html ) || ! $product instanceof \WC_Product || ! $product->is_type( 'simple' ) ) {
			return $html;
		}

		$link = self::first_button( $html );
		if ( null === $link ) {
			return $html;
		}

		$button = self::html( $product, self::CONTEXT_LOOP, $link['class'], $link['style'] );

		return '' === $button ? $html : substr_replace( $html, $button, $link['offset'], $link['length'] );
	}

	/**
	 * Text of the link of a variable product in lists: "Read more" once it cannot be purchased.
	 *
	 * @param string|mixed $text    Text.
	 * @param mixed        $product Product.
	 * @return string|mixed
	 */
	public function loop_link_text( $text, $product = null ) {
		return $product instanceof \WC_Product && $product->is_type( 'variable' ) ? __( 'Choose options', 'mada-commerce' ) : $text;
	}

	/**
	 * Accessible name of that link: it must start with its visible text.
	 *
	 * @param string|mixed $description Description.
	 * @param mixed        $product     Product.
	 * @return string|mixed
	 */
	public function loop_link_description( $description, $product = null ) {
		if ( ! $product instanceof \WC_Product || ! $product->is_type( 'variable' ) ) {
			return $description;
		}

		/* translators: %s: product name. */
		return sprintf( __( 'Choose options: %s', 'mada-commerce' ), html_entity_decode( wp_strip_all_tags( $product->get_name() ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Output of the shortcode: `[madacommerce_add_to_selection]` on a product page, or with `id` anywhere.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'id' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );

		return self::html_for_post( absint( $atts['id'] ) );
	}

	/**
	 * Markup for a product given by ID, or for the current product.
	 *
	 * @param int    $product_id         Product ID, 0 for the current one.
	 * @param string $wrapper_attributes Escaped attributes of the wrapper, for the block.
	 * @return string
	 */
	public static function html_for_post( int $product_id, string $wrapper_attributes = '' ): string {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}

		$product = wc_get_product( 0 === $product_id ? get_the_ID() : $product_id );
		if ( ! $product instanceof \WC_Product || ! $product->is_visible() ) {
			return '';
		}

		if ( ! $product->is_type( 'variable' ) ) {
			return self::html( $product, self::CONTEXT_SINGLE, '', '', $wrapper_attributes );
		}

		// A variable product needs its variation form, in which WooCommerce runs the hook that adds the button.
		$previous           = $GLOBALS['product'] ?? null;
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce reads it; restored below.
		ob_start();
		woocommerce_variable_add_to_cart();
		$form               = (string) ob_get_clean();
		$GLOBALS['product'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

		$wrapper = '' === $wrapper_attributes ? 'class="madacommerce-add-to-selection-form"' : $wrapper_attributes;

		return '<div ' . $wrapper . '>' . $form . '</div>';
	}

	/**
	 * Markup of the button.
	 *
	 * @param \WC_Product $product            Simple or variable product.
	 * @param string      $context            CONTEXT_SINGLE (with a quantity) or CONTEXT_LOOP.
	 * @param string      $button_class       Classes of the button, to keep the theme's style.
	 * @param string      $button_style       Inline style of the button.
	 * @param string      $wrapper_attributes Escaped attributes of the wrapper.
	 * @return string
	 */
	public static function html( \WC_Product $product, string $context, string $button_class = '', string $button_style = '', string $wrapper_attributes = '' ): string {
		$variable = $product->is_type( 'variable' );
		if ( ! $variable && ! $product->is_type( 'simple' ) ) {
			return '';
		}
		// A variation is chosen in the variation form, which only the product page has.
		if ( $variable && self::CONTEXT_SINGLE !== $context ) {
			return '';
		}

		Public_Components::enqueue();

		$name = html_entity_decode( wp_strip_all_tags( $product->get_name() ), ENT_QUOTES, 'UTF-8' );
		$data = array(
			'product_id' => $product->get_id(),
			'name'       => $name,
			'url'        => (string) $product->get_permalink(),
		);
		if ( ! $variable ) {
			$amount             = ( new Product_Mapper() )->displayable_amount( $product );
			$data['price_type'] = null === $amount ? Price_Type::ON_REQUEST : Price_Type::FIXED;
			$data['unit_price'] = null === $amount ? null : (string) $amount;
		}

		// Without the classes of a WooCommerce button to take over, those of the theme's buttons.
		$button_class = '' === trim( $button_class ) ? 'button wp-element-button' : $button_class;
		$classes      = array_diff( preg_split( '/\s+/', trim( $button_class ) ), self::FOREIGN_CLASSES );
		$classes      = array_unique( array_merge( $classes, array( 'madacommerce-add-to-selection__button' ) ) );

		$button = '<button type="submit" class="' . esc_attr( implode( ' ', $classes ) ) . '"'
			. ( '' === $button_style ? '' : ' style="' . esc_attr( $button_style ) . '"' )
			// In a list, the product name tells the buttons apart; the visible text stays at the start of the name.
			. ( self::CONTEXT_LOOP === $context
				/* translators: %s: product name. */
				? ' aria-label="' . esc_attr( sprintf( __( 'Add to my selection: %s', 'mada-commerce' ), $name ) ) . '"'
				: '' )
			. '>' . esc_html__( 'Add to my selection', 'mada-commerce' ) . '</button>';

		$quantity = '';
		if ( self::CONTEXT_SINGLE === $context ) {
			$id       = wp_unique_id( 'madacommerce-quantity-' );
			$quantity = '<span class="madacommerce-add-to-selection__quantity">'
				. '<label for="' . esc_attr( $id ) . '">' . esc_html__( 'Quantity', 'mada-commerce' ) . '</label>'
				. '<input type="number" id="' . esc_attr( $id ) . '" class="input-text qty text" name="madacommerce_quantity" value="1" min="1" max="999" step="1" inputmode="numeric" required>'
				. '</span>';
		}

		// WooCommerce's variation script writes the chosen variation in this field, which was part of its removed button.
		if ( $variable ) {
			$quantity .= '<input type="hidden" name="variation_id" class="variation_id" value="0">';
		}

		// Inside the variation form, a nested form would be invalid: the script handles that form's submission.
		$tag     = $variable ? 'div' : 'form';
		$wrapper = '' === $wrapper_attributes ? 'class="' . esc_attr( self::wrapper_class( $context, $variable ) ) . '"' : $wrapper_attributes;

		return '<' . $tag . ' ' . $wrapper
			. ' data-madacommerce-add-to-selection="' . esc_attr( (string) wp_json_encode( $data ) ) . '"'
			. ( $variable ? ' data-madacommerce-variable' : '' ) . '>'
			. '<span class="madacommerce-add-to-selection__controls">' . $quantity . $button . '</span>'
			. '<span class="madacommerce-add-to-selection__feedback" role="status" data-madacommerce-feedback></span>'
			. '</' . $tag . '>';
	}

	/**
	 * Classes of the wrapper.
	 *
	 * @param string $context  Context.
	 * @param bool   $variable Whether the product is variable.
	 * @return string
	 */
	public static function wrapper_class( string $context, bool $variable = false ): string {
		return 'madacommerce-add-to-selection is-' . $context . ( $variable ? ' is-variable' : '' );
	}

	/**
	 * Position and attributes of the first link or button of WooCommerce markup.
	 *
	 * @param string $html Markup.
	 * @return array{offset: int, length: int, class: string, style: string}|null
	 */
	private static function first_button( string $html ): ?array {
		if ( ! preg_match( '#<(a|button)\b([^>]*)>.*?</\1>#is', $html, $match, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}

		$processor = new \WP_HTML_Tag_Processor( $match[0][0] );
		$processor->next_tag();

		return array(
			'offset' => $match[0][1],
			'length' => strlen( $match[0][0] ),
			'class'  => (string) $processor->get_attribute( 'class' ),
			'style'  => (string) $processor->get_attribute( 'style' ),
		);
	}
}
