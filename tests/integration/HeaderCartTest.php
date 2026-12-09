<?php
/**
 * Theme cart indicators integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Contact_Cart\Contact_Cart_Page;
use MadaCommerce\Core\Options;
use MadaCommerce\Front\Header_Cart;
use MadaCommerce\Front\Public_Components;
use WP_UnitTestCase;

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The tests start from fresh script registries.

final class HeaderCartTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		if ( ! file_exists( MADACOMMERCE_PATH . Public_Components::BUILD_DIR . 'selection.asset.php' ) ) {
			$this->markTestSkipped( 'Run "npm run build" first.' );
		}
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		Contact_Cart_Page::ensure();
		( new Public_Components() )->register_assets();
	}

	public function test_the_mini_cart_block_becomes_the_counter_with_its_typography(): void {
		$block = '<div data-block-name="woocommerce/mini-cart" class="wc-block-mini-cart wp-block-woocommerce-mini-cart has-small-font-size alignright" style="font-size: var(--wp--preset--font-size--medium);" data-wp-interactive="woocommerce/mini-cart"><button class="wc-block-mini-cart__button">0</button></div>';

		$html = apply_filters( 'render_block_woocommerce/mini-cart', $block, array( 'blockName' => 'woocommerce/mini-cart' ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core hook name.

		$this->assertStringStartsWith( '<a class="madacommerce-selection-count is-header has-small-font-size alignright" style="font-size: var(--wp--preset--font-size--medium);" href="' . esc_url( (string) Contact_Cart_Page::url() ) . '"', $html );
		$this->assertStringContainsString( 'data-madacommerce-selection-count', $html );
		$this->assertStringNotContainsString( 'wc-block-mini-cart', $html );
		$this->assertStringNotContainsString( 'data-wp-interactive', $html );
		$this->assertTrue( wp_script_is( Public_Components::SCRIPT_HANDLE, 'enqueued' ) );
	}

	public function test_the_storefront_header_cart_is_replaced_at_its_place(): void {
		add_action( 'storefront_header', 'storefront_header_cart', 60 );
		$header = new Header_Cart();

		$header->replace_storefront_header_cart();

		$this->assertFalse( has_action( 'storefront_header', 'storefront_header_cart' ) );
		$this->assertSame( 60, has_action( 'storefront_header', array( $header, 'storefront_header_cart' ) ) );

		ob_start();
		$header->storefront_header_cart();
		$html = (string) ob_get_clean();
		$this->assertStringStartsWith( '<ul id="site-header-cart" class="site-header-cart menu"><li><a class="madacommerce-selection-count cart-contents"', $html );
		$this->assertStringContainsString( 'class="madacommerce-selection-count__number count"', $html );
		$this->assertStringNotContainsString( 'widget_shopping_cart', $html, 'No drop-down WooCommerce cart.' );
	}

	public function test_without_storefront_nothing_is_replaced(): void {
		$header = new Header_Cart();
		remove_all_actions( 'storefront_header' );

		$header->replace_storefront_header_cart();

		$this->assertFalse( has_action( 'storefront_header' ) );
	}

	public function test_the_storefront_bar_for_phones_links_to_the_selection(): void {
		$header = new Header_Cart();
		$links  = array(
			'my-account' => array(
				'priority' => 10,
				'callback' => 'storefront_handheld_footer_bar_account_link',
			),
		);

		$links = apply_filters( 'storefront_handheld_footer_bar_links', $links );

		$this->assertSame( array( 'my-account', 'cart' ), array_keys( $links ) );
		ob_start();
		call_user_func( $links['cart']['callback'] );
		$this->assertStringStartsWith( '<a class="madacommerce-selection-count footer-cart-contents"', (string) ob_get_clean() );

		delete_option( Options::CONTACT_CART_PAGE_ID );
		$this->assertArrayNotHasKey( 'cart', $header->storefront_handheld_links( array( 'cart' => array() ) ), 'Without a contact cart page, no link.' );
	}

	public function test_the_cart_indicators_are_not_refreshed_with_the_woocommerce_cart(): void {
		wp_register_script( 'wc-cart-fragments', 'https://example.org/cart-fragments.js', array(), '1', true );
		wp_enqueue_script( 'wc-cart-fragments' );

		do_action( 'wp_enqueue_scripts' );

		$this->assertFalse( wp_script_is( 'wc-cart-fragments', 'enqueued' ) );
		$this->assertSame(
			array( 'div.widget_shopping_cart_content' => '<div></div>' ),
			apply_filters(
				'woocommerce_add_to_cart_fragments',
				array(
					'a.cart-contents'                  => '<a></a>',
					'a.footer-cart-contents'           => '<a></a>',
					'div.widget_shopping_cart_content' => '<div></div>',
				)
			)
		);
	}
}
