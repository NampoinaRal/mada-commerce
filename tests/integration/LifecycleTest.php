<?php
/**
 * Activation, deactivation, upgrades and uninstallation.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Auth\Session_Lifecycle;
use MadaCommerce\Auth\Session_Repository;
use MadaCommerce\Catalog\Price_Type;
use MadaCommerce\Contact_Cart\Contact_Cart_Page;
use MadaCommerce\Core\Activator;
use MadaCommerce\Core\Deactivator;
use MadaCommerce\Core\Options;
use MadaCommerce\Core\Uninstaller;
use MadaCommerce\Core\Upgrader;
use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use MadaCommerce\WooCommerce\WooCommerce_Media_Store;
use WP_UnitTestCase;
use WPDieException;

/**
 * The plugin's data across its life on a site, as section 10 of the detailed design describes it.
 */
final class LifecycleTest extends WP_UnitTestCase {

	use ApiRequests;

	/**
	 * Puts the site back as before MadaCommerce was ever activated.
	 */
	private function never_installed(): void {
		$page = Contact_Cart_Page::id();
		if ( 0 !== $page ) {
			wp_delete_post( $page, true );
		}
		foreach ( array( Options::DB_VERSION, Options::SETTINGS, Options::DELETE_DATA_ON_UNINSTALL, Options::CONTACT_CART_PAGE_ID ) as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Pages holding the contact cart.
	 *
	 * @return int[]
	 */
	private function contact_cart_pages(): array {
		return array_values(
			array_filter(
				get_posts(
					array(
						'post_type'   => 'page',
						'post_status' => 'any',
						'numberposts' => -1,
					)
				),
				fn( \WP_Post $page ) => has_block( Contact_Cart_Page::BLOCK, $page )
			)
		);
	}

	/*
	 * Activation.
	 */

	public function test_first_activation_installs_the_settings_and_the_contact_cart_page(): void {
		$this->never_installed();

		Activator::activate();

		$this->assertSame( Upgrader::SCHEMA_VERSION, (int) get_option( Options::DB_VERSION ) );
		$this->assertIsArray( get_option( Options::SETTINGS ) );
		$this->assertFalse( Options::delete_data_on_uninstall(), 'Data is kept on uninstall unless the administrator asks.' );
		$this->assertSame( 'publish', get_post_status( Contact_Cart_Page::id() ) );
		$this->assertCount( 1, $this->contact_cart_pages() );
	}

	public function test_reactivation_does_not_bring_back_a_page_the_site_deleted(): void {
		$this->never_installed();
		Activator::activate();
		wp_delete_post( Contact_Cart_Page::id(), true );

		Deactivator::deactivate();
		Activator::activate();

		// The diagnostic reports it, and the setup screen offers to create it again.
		$this->assertSame( 0, Contact_Cart_Page::id() );
	}

	public function test_activating_again_keeps_the_settings_and_creates_nothing_twice(): void {
		$this->never_installed();
		Activator::activate();
		$settings              = get_option( Options::SETTINGS );
		$settings['shop_name'] = 'Tsena Kely';
		update_option( Options::SETTINGS, $settings );
		update_option( Options::DELETE_DATA_ON_UNINSTALL, true );

		Deactivator::deactivate();
		Activator::activate();

		$this->assertSame( 'Tsena Kely', get_option( Options::SETTINGS )['shop_name'] );
		$this->assertTrue( Options::delete_data_on_uninstall() );
		$this->assertCount( 1, $this->contact_cart_pages() );
	}

	public function test_a_network_activation_is_refused_and_installs_nothing(): void {
		$this->never_installed();

		try {
			Activator::activate( true );
			$this->fail( 'The activation should stop.' );
		} catch ( WPDieException $stop ) {
			$this->assertStringContainsString( 'does not support WordPress Multisite', $stop->getMessage() );
		}

		$this->assertFalse( get_option( Options::DB_VERSION ) );
		$this->assertSame( 0, Contact_Cart_Page::id() );
	}

	/*
	 * Deactivation.
	 */

	public function test_deactivation_stops_the_scheduled_tasks_and_keeps_the_data(): void {
		$this->never_installed();
		Activator::activate();
		$owner = $this->act_as_member( Roles::OWNER );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Session_Lifecycle::CLEANUP_HOOK );
		wp_schedule_single_event( time() + 60, 'madacommerce_other_task' );
		wp_schedule_single_event( time() + 60, 'unrelated_task' );

		Deactivator::deactivate();

		$this->assertFalse( wp_next_scheduled( Session_Lifecycle::CLEANUP_HOOK ) );
		$this->assertFalse( wp_next_scheduled( 'madacommerce_other_task' ) );
		$this->assertNotFalse( wp_next_scheduled( 'unrelated_task' ), 'Tasks of other plugins are left alone.' );
		$this->assertSame( Roles::OWNER, Plugin::instance()->members()->role( $owner ) );
		$this->assertNotFalse( get_option( Options::SETTINGS ) );
		$this->assertNotSame( 0, Contact_Cart_Page::id() );
	}

	/*
	 * Upgrades.
	 */

	public function test_a_site_of_version_0_1_gets_the_contact_cart_page_and_keeps_its_settings(): void {
		$this->never_installed();
		Options::install_defaults();
		$settings              = get_option( Options::SETTINGS );
		$settings['shop_name'] = 'Tsena Taloha';
		update_option( Options::SETTINGS, $settings );
		update_option( Options::DB_VERSION, 1 );
		$upgrades = array();
		add_action(
			'madacommerce_upgraded',
			function ( int $from, int $to ) use ( &$upgrades ) {
				$upgrades[] = array( $from, $to );
			},
			10,
			2
		);

		Upgrader::maybe_upgrade();

		$this->assertSame( array( array( 1, Upgrader::SCHEMA_VERSION ) ), $upgrades );
		$this->assertSame( Upgrader::SCHEMA_VERSION, (int) get_option( Options::DB_VERSION ) );
		$this->assertSame( 'Tsena Taloha', get_option( Options::SETTINGS )['shop_name'] );
		$this->assertCount( 1, $this->contact_cart_pages() );
	}

	public function test_an_up_to_date_site_is_left_alone(): void {
		Upgrader::maybe_upgrade();
		$upgraded = did_action( 'madacommerce_upgraded' );

		Upgrader::maybe_upgrade();

		$this->assertSame( $upgraded, did_action( 'madacommerce_upgraded' ) );
	}

	public function test_a_contact_cart_page_kept_by_the_site_is_not_duplicated_by_an_upgrade(): void {
		$this->never_installed();
		Activator::activate();
		$page = Contact_Cart_Page::id();
		update_option( Options::DB_VERSION, 1 );

		Upgrader::maybe_upgrade();

		$this->assertSame( $page, Contact_Cart_Page::id() );
		$this->assertCount( 1, $this->contact_cart_pages() );
	}

	public function test_upgrades_run_when_wordpress_loads_after_an_update(): void {
		// Plugin updates replace the files without activating again: the version is checked on each load.
		$this->assertSame( 1, has_action( 'init', array( Upgrader::class, 'maybe_upgrade' ) ) );
	}

	/*
	 * Uninstallation.
	 */

	/**
	 * Data of every kind MadaCommerce stores, and data of the site around it.
	 *
	 * @return array<string, int>
	 */
	private function shop_with_data(): array {
		$this->never_installed();
		Activator::activate();
		$owner = $this->act_as_member( Roles::OWNER );
		update_user_meta( $owner, Session_Repository::META_PREFIX . str_repeat( 'a', 32 ), array( 'id' => str_repeat( 'a', 32 ) ) );
		update_user_meta( $owner, 'nickname', 'Hery' );
		reset_phpmailer_instance();
		$invitation = $this->data( $this->api( 'POST', '/invitations', array( 'email' => 'soa@tsena.mg' ) ) )['id'];

		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $product, Price_Type::META_KEY, 'on_request' );
		update_post_meta( $product, '_price', '15000' );
		$image = $this->create_shop_image();

		set_transient( 'madacommerce_rl_' . str_repeat( 'b', 32 ), array( 'count' => 3 ), DAY_IN_SECONDS );
		set_transient( 'other_plugin_cache', 'kept', DAY_IN_SECONDS );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Session_Lifecycle::CLEANUP_HOOK );

		return array(
			'owner'      => $owner,
			'invitation' => $invitation,
			'product'    => $product,
			'image'      => $image,
			'page'       => Contact_Cart_Page::id(),
		);
	}

	public function test_by_default_uninstalling_removes_only_temporary_data(): void {
		$shop = $this->shop_with_data();

		Uninstaller::uninstall();

		$this->assertFalse( get_transient( 'madacommerce_rl_' . str_repeat( 'b', 32 ) ) );
		$this->assertFalse( wp_next_scheduled( Session_Lifecycle::CLEANUP_HOOK ) );
		$this->assertSame( 'kept', get_transient( 'other_plugin_cache' ) );

		// Everything else stays, for a reinstallation.
		$this->assertNotFalse( get_option( Options::SETTINGS ) );
		$this->assertSame( Roles::OWNER, get_user_meta( $shop['owner'], '_madacommerce_role', true ) );
		$this->assertNotEmpty( get_user_meta( $shop['owner'], Session_Repository::META_PREFIX . str_repeat( 'a', 32 ), true ) );
		$this->assertSame( 'madacommerce_invite', get_post_type( $shop['invitation'] ) );
		$this->assertSame( 'on_request', get_post_meta( $shop['product'], Price_Type::META_KEY, true ) );
		$this->assertSame( WooCommerce_Media_Store::ORIGIN_VALUE, get_post_meta( $shop['image'], WooCommerce_Media_Store::ORIGIN_META, true ) );
	}

	public function test_uninstalling_with_the_option_removes_madacommerce_data_and_keeps_the_site_content(): void {
		$shop = $this->shop_with_data();
		update_option( Options::DELETE_DATA_ON_UNINSTALL, true );

		Uninstaller::uninstall();

		// MadaCommerce data.
		foreach ( array( Options::DB_VERSION, Options::SETTINGS, Options::DELETE_DATA_ON_UNINSTALL, Options::CONTACT_CART_PAGE_ID ) as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
		$this->assertSame( array(), preg_grep( '/^_madacommerce_/', array_keys( get_user_meta( $shop['owner'] ) ) ) );
		$this->assertSame( array(), preg_grep( '/^_madacommerce_/', array_keys( get_post_meta( $shop['product'] ) ) ) );
		$this->assertSame( array(), preg_grep( '/^_madacommerce_/', array_keys( get_post_meta( $shop['image'] ) ) ) );
		$this->assertNull( get_post( $shop['invitation'] ) );
		$this->assertFalse( get_transient( 'madacommerce_rl_' . str_repeat( 'b', 32 ) ) );

		// The content of the site, never deleted.
		$this->assertInstanceOf( \WP_User::class, get_userdata( $shop['owner'] ) );
		$this->assertSame( 'Hery', get_user_meta( $shop['owner'], 'nickname', true ) );
		$this->assertSame( 'product', get_post_type( $shop['product'] ) );
		$this->assertSame( '15000', get_post_meta( $shop['product'], '_price', true ) );
		$this->assertSame( 'attachment', get_post_type( $shop['image'] ) );
		$this->assertSame( 'publish', get_post_status( $shop['page'] ), 'The contact cart page is content of the site.' );
		$this->assertSame( 'kept', get_transient( 'other_plugin_cache' ) );
		$this->assertSame( 'MGA', get_option( 'woocommerce_currency' ) );
	}
}
