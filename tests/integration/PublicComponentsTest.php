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
		$config = Public_Components::config();
		$this->assertSame( home_url( '/' ), $config['shop'] );
		$this->assertSame( wc_get_page_permalink( 'shop' ), $config['shopUrl'] );
		$this->assertSame( Contact_Cart_Page::url(), $config['cartUrl'] );
		$this->assertSame( array( 'shop', 'shopUrl', 'cartUrl', 'channels', 'message' ), array_keys( $config ) );
	}

	public function test_only_enabled_channels_with_a_valid_contact_are_offered(): void {
		$this->save_channels( true, '261340000000', true, 'https://m.me/tsena' );
		$this->assertSame(
			array(
				'whatsapp'  => array( 'phone' => '261340000000' ),
				'messenger' => array( 'url' => 'https://m.me/tsena' ),
			),
			Public_Components::channels()
		);

		$this->save_channels( false, '261340000000', true, 'https://m.me/tsena' );
		$this->assertSame( array( 'messenger' ), array_keys( Public_Components::channels() ) );

		$this->save_channels( true, '', false, '' );
		$this->assertSame( array(), Public_Components::channels(), 'An enabled channel without its contact is not offered.' );

		// Values changed outside MadaCommerce are checked again.
		$this->save_channels( true, '0340000000', true, 'https://evil.example/tsena' );
		$this->assertSame( array(), Public_Components::channels() );
	}

	public function test_the_message_introduces_the_shop(): void {
		$settings              = Options::settings();
		$settings['shop_name'] = 'Tsena Kely';
		update_option( Options::SETTINGS, $settings );

		$this->assertSame(
			array(
				'intro'   => 'Hello, I would like information about these products from Tsena Kely:',
				'closing' => '',
			),
			Public_Components::message_template()
		);
	}

	public function test_the_message_is_filterable_around_the_product_lines(): void {
		$filter = static fn( array $template, string $shop ): array => array(
			'intro'   => 'Salama ' . $shop . ' !',
			'closing' => '  Misaotra.  ',
			'lines'   => 'ignored',
		);
		add_filter( 'madacommerce_contact_cart_message', $filter, 10, 2 );

		$template = Public_Components::message_template();
		remove_filter( 'madacommerce_contact_cart_message', $filter, 10 );

		$this->assertSame( 'Misaotra.', $template['closing'] );
		$this->assertStringStartsWith( 'Salama ', $template['intro'] );
		$this->assertSame( array( 'intro', 'closing' ), array_keys( $template ) );

		$broken   = static fn(): string => 'not an array';
		add_filter( 'madacommerce_contact_cart_message', $broken );
		$template = Public_Components::message_template();
		remove_filter( 'madacommerce_contact_cart_message', $broken );
		$this->assertStringStartsWith( 'Hello, I would like information', $template['intro'] );
	}

	/**
	 * Stores contact channels as they are, without the checks of the settings screen.
	 *
	 * @param bool   $whatsapp  Whether WhatsApp is enabled.
	 * @param string $phone     WhatsApp number.
	 * @param bool   $messenger Whether Messenger is enabled.
	 * @param string $url       Messenger link.
	 * @return void
	 */
	private function save_channels( bool $whatsapp, string $phone, bool $messenger, string $url ): void {
		$settings                     = Options::settings();
		$settings['contact_channels'] = array(
			'whatsapp'  => array(
				'enabled' => $whatsapp,
				'phone'   => $phone,
			),
			'messenger' => array(
				'enabled' => $messenger,
				'url'     => $url,
			),
		);
		update_option( Options::SETTINGS, $settings );
	}

	public function test_the_blocks_are_registered(): void {
		$registry = \WP_Block_Type_Registry::get_instance();

		$this->assertTrue( $registry->is_registered( 'madacommerce/selection-count' ) );
		$this->assertTrue( $registry->is_registered( Contact_Cart_Page::BLOCK ) );
		$this->assertFalse( $registry->get_registered( Contact_Cart_Page::BLOCK )->supports['multiple'] );
	}
}
