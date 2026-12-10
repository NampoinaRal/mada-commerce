<?php
/**
 * Public components.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Front;

use MadaCommerce\Contact_Cart\Contact_Cart_Page;

defined( 'ABSPATH' ) || exit;

/**
 * The MadaCommerce components of the public site, as blocks and shortcodes:
 *
 * - "My selection" (`madacommerce/selection-count`, `[madacommerce_selection_count]`): a link to the contact cart
 *   page with the number of articles selected, for the header of the theme.
 * - "Contact cart" (`madacommerce/contact-cart`, `[madacommerce_contact_cart]`): the buyer's selection, where the
 *   quantities change and lines are removed, with prices, subtotals and the total when every line has a fixed price.
 *
 * The selection lives in the buyer's browser: the server renders the components, and a light script without a
 * framework fills them. It never calls the MadaCommerce API. The theme keeps the presentation: the components use its
 * fonts and colours, and the blocks accept its styles.
 *
 * @since 0.2.0
 */
final class Public_Components {

	public const SCRIPT_HANDLE   = 'madacommerce-selection';
	public const COUNT_SHORTCODE = 'madacommerce_selection_count';
	public const BUILD_DIR       = 'public/js/build/';
	public const BLOCKS          = array( 'selection-count', 'contact-cart', 'add-to-selection' );

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// The script first: the blocks refer to its style.
		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'init', array( $this, 'register_shortcodes' ) );
	}

	/**
	 * Registers the public script and its style.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		if ( ! self::is_built() ) {
			return;
		}

		$asset = require MADACOMMERCE_PATH . self::BUILD_DIR . 'selection.asset.php';

		wp_register_script(
			self::SCRIPT_HANDLE,
			MADACOMMERCE_URL . self::BUILD_DIR . 'selection.js',
			$asset['dependencies'],
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( self::SCRIPT_HANDLE, 'window.madaCommercePublic = ' . wp_json_encode( self::config() ) . ';', 'before' );
		wp_set_script_translations( self::SCRIPT_HANDLE, 'mada-commerce', MADACOMMERCE_PATH . 'languages' );

		if ( file_exists( MADACOMMERCE_PATH . self::BUILD_DIR . 'style-selection.css' ) ) {
			wp_register_style( self::SCRIPT_HANDLE, MADACOMMERCE_URL . self::BUILD_DIR . 'style-selection.css', array(), $asset['version'] );
			wp_style_add_data( self::SCRIPT_HANDLE, 'rtl', 'replace' );
		}
	}

	/**
	 * Registers the blocks from their built metadata.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		foreach ( self::BLOCKS as $block ) {
			$path = MADACOMMERCE_PATH . self::BUILD_DIR . 'blocks/' . $block;
			if ( file_exists( $path . '/block.json' ) ) {
				register_block_type( $path );
			}
		}
	}

	/**
	 * Registers the shortcodes, for themes and page builders without blocks.
	 *
	 * @return void
	 */
	public function register_shortcodes(): void {
		add_shortcode( self::COUNT_SHORTCODE, static fn(): string => self::selection_count_html( 'class="madacommerce-selection-count"' ) );
		add_shortcode( Contact_Cart_Page::SHORTCODE, static fn(): string => self::contact_cart_html( 'class="madacommerce-contact-cart"' ) );
	}

	/**
	 * Markup of the selection counter. Without JavaScript, it stays a link to the contact cart page.
	 *
	 * @param string $wrapper_attributes Escaped attributes of the wrapper.
	 * @param string $number_class       Other classes of the number, for the styles of a theme.
	 * @return string
	 */
	public static function selection_count_html( string $wrapper_attributes, string $number_class = '' ): string {
		self::enqueue();

		$url   = Contact_Cart_Page::url();
		$inner = '<span class="madacommerce-selection-count__label">' . esc_html__( 'My selection', 'mada-commerce' ) . '</span>'
			. '<span class="' . esc_attr( trim( 'madacommerce-selection-count__number ' . $number_class ) ) . '" data-madacommerce-count hidden></span>';

		if ( null === $url ) {
			return '<span ' . $wrapper_attributes . ' data-madacommerce-selection-count>' . $inner . '</span>';
		}

		return '<a ' . $wrapper_attributes . ' href="' . esc_url( $url ) . '" data-madacommerce-selection-count>' . $inner . '</a>';
	}

	/**
	 * Markup of the contact cart. The script fills it with the selection.
	 *
	 * @param string $wrapper_attributes Escaped attributes of the wrapper.
	 * @return string
	 */
	public static function contact_cart_html( string $wrapper_attributes ): string {
		self::enqueue();

		return '<div ' . $wrapper_attributes . ' data-madacommerce-contact-cart>'
			. '<div class="madacommerce-contact-cart__content" data-madacommerce-cart-content></div>'
			. '<noscript><p>' . esc_html__( 'Your selection is kept in your browser. Enable JavaScript to see it and send it to the shop.', 'mada-commerce' ) . '</p></noscript>'
			. '</div>';
	}

	/**
	 * Configuration given to the script.
	 *
	 * @return array{shop: string, shopUrl: string|null, cartUrl: string|null}
	 */
	public static function config(): array {
		$shop_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : '';

		return array(
			'shop'    => home_url( '/' ),
			'shopUrl' => '' === $shop_url ? null : $shop_url,
			'cartUrl' => Contact_Cart_Page::url(),
		);
	}

	/**
	 * Loads the script and the style on the current page.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		wp_enqueue_script( self::SCRIPT_HANDLE );
		wp_enqueue_style( self::SCRIPT_HANDLE );
	}

	/**
	 * Whether the public script was built.
	 *
	 * @return bool
	 */
	private static function is_built(): bool {
		return file_exists( MADACOMMERCE_PATH . self::BUILD_DIR . 'selection.asset.php' );
	}
}
