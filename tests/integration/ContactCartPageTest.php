<?php
/**
 * Contact cart page integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Admin\Setup_Screen;
use MadaCommerce\Contact_Cart\Contact_Cart_Page;
use MadaCommerce\Core\Options;
use MadaCommerce\Core\Upgrader;
use MadaCommerce\Plugin;
use MadaCommerce\System\System_Status;
use WP_UnitTestCase;

final class ContactCartPageTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		// The test suite deletes every post before each class, including the page created when the plugin loaded.
		Contact_Cart_Page::ensure();
	}

	private function page_count(): int {
		return count(
			get_posts(
				array(
					'post_type'   => 'page',
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
	}

	public function test_the_installed_page_holds_the_contact_cart_block(): void {
		$id = Contact_Cart_Page::id();

		$this->assertGreaterThan( 0, $id );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( 'My selection', get_the_title( $id ) );
		$this->assertTrue( has_block( Contact_Cart_Page::BLOCK, $id ) );
		$this->assertSame( get_permalink( $id ), Contact_Cart_Page::url() );
	}

	public function test_an_existing_page_is_kept(): void {
		$id    = Contact_Cart_Page::id();
		$count = $this->page_count();

		$this->assertSame( $id, Contact_Cart_Page::ensure() );
		$this->assertSame( $count, $this->page_count() );
	}

	public function test_the_upgrade_creates_the_page_only_when_missing(): void {
		$id = Contact_Cart_Page::id();
		update_option( Options::DB_VERSION, 1 );
		Upgrader::maybe_upgrade();
		$this->assertSame( $id, Contact_Cart_Page::id(), 'A site with a contact cart page keeps it.' );

		delete_option( Options::CONTACT_CART_PAGE_ID );
		update_option( Options::DB_VERSION, 1 );
		Upgrader::maybe_upgrade();

		$this->assertNotSame( 0, Contact_Cart_Page::id() );
		$this->assertNotSame( $id, Contact_Cart_Page::id() );
		$this->assertSame( Upgrader::SCHEMA_VERSION, (int) get_option( Options::DB_VERSION ) );
	}

	public function test_a_deleted_page_is_reported_without_blocking_the_catalogue(): void {
		Plugin::instance()->ownership()->designate_first_owner( self::factory()->user->create() );
		wp_trash_post( Contact_Cart_Page::id() );

		$status = Plugin::instance()->system_status();

		$this->assertSame( 0, Contact_Cart_Page::id() );
		$this->assertNull( Contact_Cart_Page::url() );
		$this->assertSame( array( System_Status::CONTACT_CART_PAGE ), $status->failed_checks() );
		$this->assertTrue( $status->is_catalog_available() );
		$this->assertSame( 'The contact cart page is published', System_Status::label( System_Status::CONTACT_CART_PAGE ) );
	}

	public function test_the_setup_screen_offers_to_create_a_missing_page(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$plugin = Plugin::instance();
		$screen = new Setup_Screen( $plugin->ownership(), $plugin->members(), $plugin->system_status() );

		ob_start();
		$screen->render();
		$this->assertStringNotContainsString( Setup_Screen::ACTION_CART_PAGE, (string) ob_get_clean() );

		wp_trash_post( Contact_Cart_Page::id() );
		ob_start();
		$screen->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'value="' . Setup_Screen::ACTION_CART_PAGE . '"', $html );
		$this->assertStringContainsString( 'Create the contact cart page', $html );
	}

	public function test_the_page_is_marked_in_the_list_of_pages(): void {
		$states = apply_filters( 'display_post_states', array(), get_post( Contact_Cart_Page::id() ) );

		$this->assertSame( 'MadaCommerce contact cart page', $states['madacommerce_contact_cart'] ?? null );
		$this->assertSame( array(), apply_filters( 'display_post_states', array(), get_post( self::factory()->post->create( array( 'post_type' => 'page' ) ) ) ) );
	}
}
