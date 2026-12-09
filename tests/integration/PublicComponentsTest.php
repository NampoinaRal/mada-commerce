<?php
/**
 * Public components integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Contact_Cart\Contact_Cart_Page;
use MadaCommerce\Core\Options;
use MadaCommerce\Front\Public_Components;
use WP_UnitTestCase;

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The tests start from fresh script registries.

final class PublicComponentsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		if ( ! file_exists( MADACOMMERCE_PATH . Public_Components::BUILD_DIR . 'selection.asset.php' ) ) {
			$this->markTestSkipped( 'Run "npm run build" first.' );
		}
		// Other tests reset the registered scripts, and the test suite deletes every post before each class.
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		Contact_Cart_Page::ensure();
		( new Public_Components() )->register_assets();
	}

	public function test_the_counter_links_to_the_contact_cart_page_and_loads_the_script(): void {
		$html = do_shortcode( '[madacommerce_selection_count]' );

		$this->assertStringContainsString( 'href="' . esc_url( (string) Contact_Cart_Page::url() ) . '"', $html );
		$this->assertStringContainsString( 'data-madacommerce-selection-count', $html );
		$this->assertStringContainsString( 'My selection', $html );
		$this->assertMatchesRegularExpression( '/data-madacommerce-count hidden/', $html, 'The number is only known in the browser.' );
		$this->assertTrue( wp_script_is( Public_Components::SCRIPT_HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Public_Components::SCRIPT_HANDLE, 'enqueued' ) );
	}

	public function test_the_counter_block_accepts_the_theme_styles(): void {
		$html = do_blocks( '<!-- wp:madacommerce/selection-count {"style":{"color":{"text":"#123456"}}} /-->' );

		$this->assertStringContainsString( 'wp-block-madacommerce-selection-count', $html );
		$this->assertStringContainsString( 'madacommerce-selection-count', $html );
		$this->assertStringContainsString( 'color:#123456', $html );
		$this->assertStringContainsString( 'data-madacommerce-selection-count', $html );
	}

	public function test_without_a_contact_cart_page_the_counter_is_not_a_link(): void {
		delete_option( Options::CONTACT_CART_PAGE_ID );

		$html = do_shortcode( '[madacommerce_selection_count]' );

		$this->assertStringStartsWith( '<span ', $html );
		$this->assertStringNotContainsString( 'href=', $html );
	}

	public function test_the_contact_cart_page_renders_the_contact_cart(): void {
		$html = apply_filters( 'the_content', get_post( Contact_Cart_Page::id() )->post_content );

		$this->assertStringContainsString( 'wp-block-madacommerce-contact-cart', $html );
		$this->assertStringContainsString( 'data-madacommerce-contact-cart', $html );
		$this->assertStringContainsString( '<noscript>', $html );
		$this->assertStringContainsString( 'data-madacommerce-contact-cart', do_shortcode( '[madacommerce_contact_cart]' ) );
	}

	public function test_the_script_stays_light_and_knows_the_shop(): void {
		$script = wp_scripts()->registered[ Public_Components::SCRIPT_HANDLE ];

		$this->assertSame( array( 'wp-dom-ready', 'wp-i18n' ), $script->deps, 'No framework on the public site.' );
		$this->assertSame( 'defer', $script->extra['strategy'] ?? null );
		$this->assertSame(
			array(
				'shop'    => home_url( '/' ),
				'shopUrl' => wc_get_page_permalink( 'shop' ),
				'cartUrl' => Contact_Cart_Page::url(),
			),
			Public_Components::config()
		);
	}

	public function test_the_blocks_are_registered(): void {
		$registry = \WP_Block_Type_Registry::get_instance();

		$this->assertTrue( $registry->is_registered( 'madacommerce/selection-count' ) );
		$this->assertTrue( $registry->is_registered( Contact_Cart_Page::BLOCK ) );
		$this->assertFalse( $registry->get_registered( Contact_Cart_Page::BLOCK )->supports['multiple'] );
	}
}
