<?php
/**
 * Purchase funnel regression tests: the WooCommerce funnel must stay closed.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use MadaCommerce\Catalog\Price_Type;
use MadaCommerce\Core\Options;
use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use MadaCommerce\WooCommerce\Purchase_Blocker;
use WP_REST_Request;
use WP_UnitTestCase;

final class PurchaseFunnelTest extends WP_UnitTestCase {

	use ProductFactory;

	public function set_up(): void {
		parent::set_up();

		wc_load_cart();
		WC()->cart->empty_cart();
		wc_clear_notices();
	}

	public function test_fixed_price_products_and_variations_are_not_purchasable(): void {
		$simple                 = $this->create_simple( '15000' );
		list( $variable, $ids ) = $this->create_variable( array( 'S' => array( '30000', Price_Type::FIXED ) ) );

		$this->assertFalse( $simple->is_purchasable() );
		$this->assertFalse( $variable->is_purchasable() );
		$this->assertFalse( wc_get_product( $ids['S'] )->is_purchasable() );
	}

	public function test_other_extensions_cannot_make_products_purchasable(): void {
		add_filter( 'woocommerce_is_purchasable', '__return_true', 999 );

		$this->assertFalse( $this->create_simple( '15000' )->is_purchasable() );
	}

	public function test_cart_rejects_a_manually_built_add_to_cart(): void {
		$simple                 = $this->create_simple( '15000' );
		list( $variable, $ids ) = $this->create_variable( array( 'S' => array( '30000', Price_Type::FIXED ) ) );

		$this->assertFalse( apply_filters( 'woocommerce_add_to_cart_validation', true, $simple->get_id(), 1 ) );
		$this->assertFalse( WC()->cart->add_to_cart( $simple->get_id(), 1 ) );
		$this->assertFalse( WC()->cart->add_to_cart( $variable->get_id(), 1, $ids['S'], array( 'attribute_size' => 'S' ) ) );
		$this->assertTrue( WC()->cart->is_empty() );
	}

	public function test_store_api_rejects_add_to_cart(): void {
		$simple = $this->create_simple( '15000' );
		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );

		$request = new WP_REST_Request( 'POST', '/wc/store/v1/cart/add-item' );
		$request->set_param( 'id', $simple->get_id() );
		$request->set_param( 'quantity', 1 );
		$response = rest_do_request( $request );

		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertTrue( WC()->cart->is_empty() );
	}

	public function test_store_api_reports_products_as_not_purchasable(): void {
		$simple = $this->create_simple( '15000' );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wc/store/v1/products/' . $simple->get_id() ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['is_purchasable'] );
	}

	public function test_store_api_checkout_is_rejected(): void {
		$this->expectException( RouteException::class );

		do_action( 'woocommerce_store_api_checkout_update_order_from_request', null, new WP_REST_Request() );
	}

	public function test_classic_checkout_is_rejected(): void {
		do_action( 'woocommerce_checkout_process' );

		$this->assertSame( 1, wc_notice_count( 'error' ) );
	}

	public function test_no_payment_gateway_is_available(): void {
		update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes' ) );
		WC()->payment_gateways()->init();

		$this->assertSame( array(), WC()->payment_gateways()->get_available_payment_gateways() );
	}

	public function test_purchase_pages_lead_to_the_contact_cart_page(): void {
		$blocker = new Purchase_Blocker();
		$shop_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$cart_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'woocommerce_shop_page_id', $shop_id );
		update_option( 'woocommerce_cart_page_id', $cart_id );
		delete_option( Options::CONTACT_CART_PAGE_ID );

		$this->assertSame( get_permalink( $shop_id ), $blocker->redirect_url(), 'Without a contact cart page, the shop page is used.' );

		$contact_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( Options::CONTACT_CART_PAGE_ID, $contact_id );
		$this->assertSame( get_permalink( $contact_id ), $blocker->redirect_url() );

		update_option( Options::CONTACT_CART_PAGE_ID, $cart_id );
		$this->assertSame( get_permalink( $shop_id ), $blocker->redirect_url(), 'The cart page itself is never a target.' );
	}

	public function test_page_lists_leave_out_the_purchase_pages(): void {
		$cart_id     = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Cart',
			)
		);
		$checkout_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Checkout',
			)
		);
		$other_id    = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'About',
			)
		);
		update_option( 'woocommerce_cart_page_id', $cart_id );
		update_option( 'woocommerce_checkout_page_id', $checkout_id );

		$listed = wp_list_pages( array( 'echo' => false ) );
		$this->assertStringContainsString( 'About', $listed );
		$this->assertStringNotContainsString( '>Cart<', $listed );
		$this->assertStringNotContainsString( '>Checkout<', $listed );

		$ids = wp_list_pluck( get_pages(), 'ID' );
		$this->assertContains( $other_id, $ids );
		$this->assertNotContains( $cart_id, $ids, 'The "Page List" block reads get_pages().' );
		$this->assertNotContains( $checkout_id, $ids );
		$this->assertCount( 1, get_pages( array( 'include' => array( $cart_id ) ) ), 'A page asked for by ID is kept.' );

		set_current_screen( 'edit-page' );
		$this->assertContains( $cart_id, wp_list_pluck( get_pages(), 'ID' ), 'Administration screens see every page.' );
		set_current_screen( 'front' );
	}

	public function test_customers_cannot_register(): void {
		update_option( 'woocommerce_enable_myaccount_registration', 'yes' );

		$this->assertSame( 'no', get_option( 'woocommerce_enable_myaccount_registration' ) );

		$result = wc_create_new_customer( 'buyer@example.com', 'buyer', 'a-strong-password' );

		$this->assertWPError( $result );
		$this->assertSame( 'madacommerce_registration_disabled', $result->get_error_code() );
		$this->assertFalse( email_exists( 'buyer@example.com' ) );
	}

	public function test_shop_members_keep_access_to_wordpress_admin(): void {
		$member_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		Plugin::instance()->members()->save( $member_id, Roles::COLLABORATOR, Roles::STATUS_ACTIVE );
		$visitor_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		wp_set_current_user( $member_id );
		$this->assertFalse( apply_filters( 'woocommerce_prevent_admin_access', true ) );
		$this->assertFalse( apply_filters( 'woocommerce_disable_admin_bar', true ) );

		wp_set_current_user( $visitor_id );
		$this->assertTrue( apply_filters( 'woocommerce_prevent_admin_access', true ) );
		$this->assertTrue( apply_filters( 'woocommerce_disable_admin_bar', true ) );
	}
}
