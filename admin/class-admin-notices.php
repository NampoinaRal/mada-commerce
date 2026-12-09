<?php
/**
 * Administration notices.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Admin;

use MadaCommerce\Core\Requirements;
use MadaCommerce\System\System_Status;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the WordPress administrator what still has to be configured.
 *
 * @since 0.1.0
 */
final class Admin_Notices {

	/**
	 * Configuration diagnostic.
	 *
	 * @var System_Status
	 */
	private System_Status $status;

	/**
	 * Constructor.
	 *
	 * @param System_Status $status Configuration diagnostic.
	 */
	public function __construct( System_Status $status ) {
		$this->status = $status;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Renders the notices for administrators.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Setup_Screen::CAPABILITY ) || $this->is_setup_screen() ) {
			return;
		}

		foreach ( Requirements::unmet_for_current_site() as $code ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( Requirements::describe( $code ) ) );
		}

		if ( array() === $this->status->failed_checks() ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'MadaCommerce is not fully configured yet.', 'mada-commerce' ),
			esc_url( Setup_Screen::url() ),
			esc_html__( 'Open the MadaCommerce setup', 'mada-commerce' )
		);
	}

	/**
	 * Whether the current screen is the setup screen, which already shows the diagnostic.
	 *
	 * @return bool
	 */
	private function is_setup_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return null !== $screen && 'settings_page_' . Setup_Screen::PAGE_SLUG === $screen->id;
	}
}
