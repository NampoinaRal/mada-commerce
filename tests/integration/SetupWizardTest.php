<?php
/**
 * WooCommerce setup wizard integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use Automattic\WooCommerce\Internal\Admin\Onboarding\OnboardingProfile;
use MadaCommerce\WooCommerce\Setup_Wizard;
use WP_UnitTestCase;

final class SetupWizardTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		// The wizard hooks are registered in WordPress Admin only.
		( new Setup_Wizard() )->register();
	}

	public function test_activation_redirect_is_disabled(): void {
		$this->assertFalse( apply_filters( 'woocommerce_enable_setup_wizard', true ) );
	}

	public function test_wizard_is_not_required_on_a_fresh_install(): void {
		delete_option( 'woocommerce_onboarding_profile' );

		$this->assertFalse( OnboardingProfile::needs_completion() );
	}

	public function test_started_profile_is_read_as_skipped_without_being_written(): void {
		update_option( 'woocommerce_onboarding_profile', array( 'industry' => array( 'fashion' ) ) );

		$this->assertFalse( OnboardingProfile::needs_completion() );

		remove_all_filters( 'option_woocommerce_onboarding_profile' );
		$this->assertSame( array( 'industry' => array( 'fashion' ) ), get_option( 'woocommerce_onboarding_profile' ), 'The stored profile must be kept.' );
	}

	public function test_completed_profile_is_left_as_is(): void {
		update_option( 'woocommerce_onboarding_profile', array( 'completed' => true ) );

		$this->assertSame( array( 'completed' => true ), get_option( 'woocommerce_onboarding_profile' ) );
	}
}
