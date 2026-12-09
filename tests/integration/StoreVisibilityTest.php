<?php
/**
 * WooCommerce "Coming soon" mode integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use Automattic\WooCommerce\Internal\ComingSoon\ComingSoonHelper;
use MadaCommerce\WooCommerce\Store_Visibility;
use WP_UnitTestCase;

final class StoreVisibilityTest extends WP_UnitTestCase {

	public function test_the_shop_stays_live_and_the_stored_setting_is_kept(): void {
		// Stored as WooCommerce does on a new install, without MadaCommerce in the way.
		remove_all_filters( 'pre_option_woocommerce_coming_soon' );
		update_option( 'woocommerce_coming_soon', 'yes' );
		update_option( 'woocommerce_store_pages_only', 'yes' );
		$this->assertSame( 'yes', get_option( 'woocommerce_coming_soon' ) );

		( new Store_Visibility() )->register();

		$this->assertSame( 'no', get_option( 'woocommerce_coming_soon' ) );
		if ( class_exists( ComingSoonHelper::class ) ) {
			$helper = new ComingSoonHelper();
			$this->assertTrue( $helper->is_site_live() );
			$this->assertFalse( $helper->is_store_coming_soon() );
		}

		remove_all_filters( 'pre_option_woocommerce_coming_soon' );
		$this->assertSame( 'yes', get_option( 'woocommerce_coming_soon' ), 'Deactivating MadaCommerce gives the setting back.' );
	}

	public function test_the_site_visibility_settings_are_hidden(): void {
		$tabs = apply_filters(
			'woocommerce_settings_tabs_array',
			array(
				'general'                      => 'General',
				Store_Visibility::SETTINGS_TAB => 'Site visibility',
			)
		);

		$this->assertArrayHasKey( 'general', $tabs );
		$this->assertArrayNotHasKey( Store_Visibility::SETTINGS_TAB, $tabs );
	}
}
