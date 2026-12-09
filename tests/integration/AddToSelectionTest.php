<?php
/**
 * "Add to my selection" button integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Catalog\Price_Type;
use MadaCommerce\Contact_Cart\Contact_Cart_Page;
use MadaCommerce\Front\Add_To_Selection;
use MadaCommerce\Front\Public_Components;
use MadaCommerce\WooCommerce\Purchase_Blocker;
use WP_UnitTestCase;

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- The tests set the current product and fresh script registries.

final class AddToSelectionTest extends WP_UnitTestCase {

	use ProductFactory;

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

	public function tear_down(): void {
		unset( $GLOBALS['product'] );
		parent::tear_down();
	}

	/**
	 * Product data carried by the first button of some markup.
	 *
	 * @param string $html Markup.
	 * @return array<string, mixed>
	 */
	private function data_of( string $html ): array {
		$this->assertSame( 1, preg_match( '/data-madacommerce-add-to-selection="([^"]*)"/', $html, $match ), 'A button is rendered.' );

		return json_decode( html_entity_decode( $match[1], ENT_QUOTES ), true );
	}

	public function test_a_simple_product_page_gets_the_button_with_a_quantity_where_woocommerce_had_its_own(): void {
		$product            = $this->create_simple( '15000', Price_Type::FIXED, array( 'name' => 'Lamba & mena' ) );
		$GLOBALS['product'] = $product;

		ob_start();
		do_action( 'woocommerce_simple_add_to_cart' );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<form class="madacommerce-add-to-selection is-single"', $html );
		$this->assertMatchesRegularExpression( '/<label for="(madacommerce-quantity-\d+)">Quantity<\/label><input type="number" id="\1"/', $html );
		$this->assertStringContainsString( 'min="1" max="999"', $html );
		$this->assertStringContainsString( '>Add to my selection</button>', $html );
		$this->assertStringContainsString( 'role="status"', $html );
		$this->assertStringNotContainsString( 'single_add_to_cart_button', $html, 'WooCommerce renders nothing for a product that cannot be purchased.' );
		$this->assertSame(
			array(
				'product_id' => $product->get_id(),
				'name'       => 'Lamba & mena',
				'url'        => get_permalink( $product->get_id() ),
				'price_type' => Price_Type::FIXED,
				'unit_price' => '15000',
			),
			$this->data_of( $html )
		);
		$this->assertTrue( wp_script_is( Public_Components::SCRIPT_HANDLE, 'enqueued' ) );
	}

	public function test_a_price_that_cannot_be_shown_is_added_as_on_request(): void {
		$this->assertSame(
			array( Price_Type::ON_REQUEST, null ),
			array_values( array_slice( $this->data_of( Add_To_Selection::html( $this->create_simple( '0', Price_Type::FIXED ), Add_To_Selection::CONTEXT_SINGLE ) ), 3 ) )
		);
		$this->assertSame(
			array( Price_Type::ON_REQUEST, null ),
			array_values( array_slice( $this->data_of( Add_To_Selection::html( $this->create_simple( '', Price_Type::ON_REQUEST ), Add_To_Selection::CONTEXT_SINGLE ) ), 3 ) )
		);
	}

	public function test_a_variable_product_gets_the_button_inside_its_variation_form(): void {
		list( $product, $ids ) = $this->create_variable(
			array(
				'S'  => array( '30000', Price_Type::FIXED ),
				'XL' => array( '', Price_Type::ON_REQUEST ),
			)
		);
		$GLOBALS['product']    = $product;

		// As on a product page, where the WooCommerce variation button is removed.
		( new Purchase_Blocker() )->remove_variation_add_to_cart_button();
		ob_start();
		woocommerce_variable_add_to_cart();
		$html = (string) ob_get_clean();

		$form   = strpos( $html, '<form class="variations_form' );
		$button = strpos( $html, 'data-madacommerce-add-to-selection' );
		$this->assertNotFalse( $form );
		$this->assertGreaterThan( $form, $button );
		$this->assertLessThan( strpos( $html, '</form>', $form ), $button, 'The button is in the variation form.' );
		$this->assertSame( 1, substr_count( $html, '<form' ), 'No nested form.' );
		$this->assertStringContainsString( 'data-madacommerce-variable', $html );
		$this->assertStringContainsString( 'name="variation_id"', $html, 'The WooCommerce script writes the chosen variation there.' );
		$this->assertStringNotContainsString( 'single_add_to_cart_button', $html );
		$this->assertSame( array( 'product_id', 'name', 'url' ), array_keys( $this->data_of( $html ) ), 'The price comes with the chosen variation.' );
		$this->assertArrayHasKey( $ids['S'], array_column( $product->get_available_variations(), null, 'variation_id' ) );
	}

	public function test_lists_get_the_button_for_simple_products_with_the_style_of_the_woocommerce_button(): void {
		$product = $this->create_simple( '12000', Price_Type::FIXED, array( 'name' => 'Sobika' ) );
		$link    = '<div class="wp-block-button wc-block-components-product-button"><a class="wp-block-button__link wp-element-button product_type_simple add_to_cart_button ajax_add_to_cart wc-interactive" style="margin-bottom:1rem;" href="?add-to-cart=1" data-wp-on--click="actions.addToCart">Read more</a></div>';

		$html = apply_filters( 'woocommerce_loop_add_to_cart_link', $link, $product, array() );

		$this->assertStringStartsWith( '<div class="wp-block-button wc-block-components-product-button"><form class="madacommerce-add-to-selection is-loop"', $html, 'The wrapper of the block is kept.' );
		$this->assertStringEndsWith( '</form></div>', $html );
		$this->assertStringContainsString( 'class="wp-block-button__link wp-element-button product_type_simple madacommerce-add-to-selection__button" style="margin-bottom:1rem;"', $html );
		$this->assertStringNotContainsString( 'ajax_add_to_cart', $html );
		$this->assertStringNotContainsString( 'data-wp-on', $html );
		$this->assertStringNotContainsString( 'type="number"', $html, 'Lists add one article.' );
		$this->assertStringContainsString( 'aria-label="Add to my selection: Sobika">Add to my selection</button>', $html );
	}

	public function test_lists_keep_the_link_of_a_variable_product_to_choose_its_options(): void {
		list( $product ) = $this->create_variable( array( 'S' => array( '30000', Price_Type::FIXED ) ) );
		$link            = '<a href="/product/x/" class="button">' . esc_html( $product->add_to_cart_text() ) . '</a>';

		$this->assertSame( '<a href="/product/x/" class="button">Choose options</a>', apply_filters( 'woocommerce_loop_add_to_cart_link', $link, $product, array() ) );
		$this->assertStringStartsWith( 'Choose options: ', $product->add_to_cart_description(), 'The accessible name starts with the visible text.' );
	}

	public function test_the_shortcode_and_the_block_place_the_button_for_a_given_product(): void {
		$simple           = $this->create_simple( '12000', Price_Type::FIXED );
		list( $variable ) = $this->create_variable( array( 'S' => array( '30000', Price_Type::FIXED ) ) );
		$draft            = $this->create_simple( '12000', Price_Type::FIXED, array( 'status' => 'draft' ) );
		$GLOBALS['post']  = get_post( $simple->get_id() );

		$this->assertSame( $simple->get_id(), $this->data_of( do_shortcode( '[madacommerce_add_to_selection]' ) )['product_id'], 'The current product.' );
		$this->assertStringContainsString( 'variations_form', do_shortcode( '[madacommerce_add_to_selection id="' . $variable->get_id() . '"]' ) );
		$this->assertSame( '', do_shortcode( '[madacommerce_add_to_selection id="' . $draft->get_id() . '"]' ) );
		$this->assertSame( '', do_shortcode( '[madacommerce_add_to_selection id="999999"]' ) );

		$block = ( new \WP_Block(
			array(
				'blockName' => Add_To_Selection::BLOCK,
				'attrs'     => array(),
			),
			array(
				'postId'   => $simple->get_id(),
				'postType' => 'product',
			)
		) )->render();
		$this->assertStringContainsString( 'wp-block-madacommerce-add-to-selection', $block );
		$this->assertSame( $simple->get_id(), $this->data_of( $block )['product_id'] );
	}
}
