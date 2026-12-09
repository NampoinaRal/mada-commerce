<?php
/**
 * Management screens integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Admin\Admin_App;
use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use WP_UnitTestCase;

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The tests reset the admin menu and script registries between cases.

final class AdminAppTest extends WP_UnitTestCase {

	use ApiRequests;

	private Admin_App $app;

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$GLOBALS['menu']              = array();
		$GLOBALS['submenu']           = array();
		$GLOBALS['_registered_pages'] = array();
		$GLOBALS['wp_scripts']        = null;
		$GLOBALS['wp_styles']         = null;

		$this->app = new Admin_App( Plugin::instance()->member_service() );
	}

	public function tear_down(): void {
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		parent::tear_down();
	}

	private function submenu_slugs(): array {
		return array_column( $GLOBALS['submenu'][ Admin_App::PAGE_SLUG ] ?? array(), 2 );
	}

	public function test_owners_get_every_page_and_collaborators_only_the_catalogue(): void {
		$expected = array(
			Roles::OWNER        => array( Admin_App::PAGE_SLUG, 'madacommerce-catalog', 'madacommerce-settings', 'madacommerce-members' ),
			Roles::COLLABORATOR => array( Admin_App::PAGE_SLUG, 'madacommerce-catalog' ),
		);

		foreach ( $expected as $role => $slugs ) {
			$GLOBALS['submenu'] = array();
			$this->act_as_member( $role );
			$this->app->add_menu();

			$this->assertSame( $slugs, $this->submenu_slugs(), $role );
		}
	}

	public function test_the_settings_and_members_pages_load_their_screens(): void {
		if ( ! file_exists( MADACOMMERCE_PATH . 'admin/js/build/index.asset.php' ) ) {
			$this->markTestSkipped( 'Run "npm run build" first.' );
		}

		$this->act_as_member( Roles::OWNER );
		$this->app->add_menu();

		foreach ( array(
			'madacommerce-settings' => 'settings',
			'madacommerce-members'  => 'members',
		) as $slug => $screen ) {
			$GLOBALS['wp_scripts'] = null;
			$this->app->enqueue( get_plugin_page_hookname( $slug, Admin_App::PAGE_SLUG ) );

			$inline = implode( '', wp_scripts()->get_data( Admin_App::SCRIPT_HANDLE, 'before' ) );
			$this->assertStringContainsString( '"screen":"' . $screen . '"', $inline, $slug );
		}
	}

	public function test_a_collaborator_cannot_load_the_owner_pages(): void {
		$this->act_as_member( Roles::OWNER );
		$this->app->add_menu();
		$this->act_as_member( Roles::COLLABORATOR );

		$this->app->enqueue( get_plugin_page_hookname( 'madacommerce-members', Admin_App::PAGE_SLUG ) );

		$this->assertFalse( wp_script_is( Admin_App::SCRIPT_HANDLE, 'enqueued' ) );
	}

	public function test_the_catalogue_page_loads_the_catalogue_screen(): void {
		if ( ! file_exists( MADACOMMERCE_PATH . 'admin/js/build/index.asset.php' ) ) {
			$this->markTestSkipped( 'Run "npm run build" first.' );
		}

		$this->act_as_member( Roles::COLLABORATOR );
		$this->app->add_menu();
		$this->app->enqueue( get_plugin_page_hookname( 'madacommerce-catalog', Admin_App::PAGE_SLUG ) );

		$inline = implode( '', wp_scripts()->get_data( Admin_App::SCRIPT_HANDLE, 'before' ) );
		$this->assertStringContainsString( '"screen":"catalog"', $inline );
		$this->assertStringContainsString( '"page":"madacommerce-catalog"', $inline );
	}

	public function test_pages_are_hidden_without_their_capability(): void {
		$this->act_as_member( Roles::COLLABORATOR, Roles::STATUS_INACTIVE );
		$this->app->add_menu();
		$this->assertSame( array(), $this->submenu_slugs(), 'An inactive member has no MadaCommerce capability.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->app->add_menu();
		$this->assertSame( array(), $this->submenu_slugs(), 'A WordPress administrator is not a shop member.' );
	}

	public function test_every_page_requires_a_madacommerce_capability(): void {
		foreach ( Admin_App::pages() as $slug => $page ) {
			$this->assertStringStartsWith( 'madacommerce_', $page['capability'], $slug );
		}
	}

	public function test_boot_data_describes_the_member_and_their_pages(): void {
		$user = $this->act_as_member( Roles::COLLABORATOR );

		$data = $this->app->boot_data( Admin_App::PAGE_SLUG, 'overview' );

		$this->assertSame( Admin_App::PAGE_SLUG, $data['page'] );
		$this->assertSame( 'overview', $data['screen'] );
		$this->assertSame( $user, $data['user']['id'] );
		$this->assertSame( 'collaborator', $data['user']['role'] );
		$this->assertContains( 'madacommerce_manage_catalog', $data['user']['capabilities'] );
		$this->assertNotContains( 'madacommerce_manage_members', $data['user']['capabilities'] );
		$this->assertSame( array( 'slug', 'screen', 'title', 'url' ), array_keys( $data['pages'][0] ) );
		$this->assertSame( admin_url( 'admin.php?page=madacommerce' ), $data['pages'][0]['url'] );
	}

	public function test_the_application_loads_on_its_pages_only(): void {
		if ( ! file_exists( MADACOMMERCE_PATH . 'admin/js/build/index.asset.php' ) ) {
			$this->markTestSkipped( 'Run "npm run build" first.' );
		}

		$this->act_as_member( Roles::OWNER );
		$this->app->add_menu();

		$this->app->enqueue( 'edit.php' );
		$this->assertFalse( wp_script_is( Admin_App::SCRIPT_HANDLE, 'enqueued' ) );

		$this->app->enqueue( 'toplevel_page_madacommerce' );
		$this->assertTrue( wp_script_is( Admin_App::SCRIPT_HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Admin_App::SCRIPT_HANDLE, 'enqueued' ) );

		$inline = implode( '', wp_scripts()->get_data( Admin_App::SCRIPT_HANDLE, 'before' ) );
		$this->assertStringContainsString( 'window.madaCommerceAdmin = ', $inline );
		$this->assertStringContainsString( '"screen":"overview"', $inline );
		$this->assertContains( 'wp-api-fetch', wp_scripts()->registered[ Admin_App::SCRIPT_HANDLE ]->deps );
	}

	public function test_the_page_renders_the_application_container(): void {
		$this->act_as_member( Roles::COLLABORATOR );

		ob_start();
		$this->app->render();
		$html = (string) ob_get_clean();

		$built = file_exists( MADACOMMERCE_PATH . 'admin/js/build/index.asset.php' );
		$this->assertSame( $built, str_contains( $html, 'id="madacommerce-admin"' ) );
		$this->assertSame( ! $built, str_contains( $html, 'npm run build' ) );
	}
}
