<?php
/**
 * Configuration diagnostic integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Contact_Cart\Contact_Cart_Page;
use MadaCommerce\Core\Options;
use MadaCommerce\Plugin;
use MadaCommerce\System\System_Status;
use WP_UnitTestCase;

final class SystemStatusTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Contact_Cart_Page::ensure();
	}

	public function test_every_check_passes_once_configured(): void {
		Plugin::instance()->ownership()->designate_first_owner( self::factory()->user->create() );

		$status = Plugin::instance()->system_status();

		$this->assertSame( array(), $status->failed_checks() );
		$this->assertTrue( $status->is_catalog_available() );
	}

	public function test_missing_first_owner_does_not_block_the_catalogue(): void {
		$status = Plugin::instance()->system_status();

		$this->assertSame( array( System_Status::FIRST_OWNER_DESIGNATED ), $status->failed_checks() );
		$this->assertTrue( $status->is_catalog_available() );
	}

	public function test_other_currency_blocks_the_catalogue_without_being_corrected(): void {
		update_option( 'woocommerce_currency', 'EUR' );

		$status = Plugin::instance()->system_status();

		$this->assertContains( System_Status::CURRENCY_MGA, $status->failed_checks() );
		$this->assertFalse( $status->is_catalog_available() );
		$this->assertSame( 'EUR', get_option( 'woocommerce_currency' ), 'The currency must never be changed automatically.' );
	}

	public function test_price_decimals_block_the_catalogue(): void {
		update_option( 'woocommerce_price_num_decimals', 2 );

		$status = Plugin::instance()->system_status();

		$this->assertContains( System_Status::PRICE_DECIMALS_ZERO, $status->failed_checks() );
		$this->assertFalse( $status->is_catalog_available() );
	}

	public function test_plugin_is_initialized_on_load(): void {
		$this->assertTrue( Options::is_initialized() );
		$this->assertIsArray( get_option( Options::SETTINGS ) );
		$this->assertFalse( Options::delete_data_on_uninstall() );
	}
}
