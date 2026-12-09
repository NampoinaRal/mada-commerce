<?php
/**
 * Shop management menu.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Admin;

use MadaCommerce\Permissions\Capabilities;
use MadaCommerce\System\System_Status;

defined( 'ABSPATH' ) || exit;

/**
 * Top-level "MadaCommerce" menu for shop members.
 *
 * In Phase 1 the page only shows the configuration status. The React management screens are added in Phase 4.
 *
 * @since 0.1.0
 */
final class Shop_Menu {

	public const PAGE_SLUG = 'madacommerce';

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
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
	}

	/**
	 * Adds the menu, visible to active shop members only.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_menu_page(
			__( 'MadaCommerce', 'mada-commerce' ),
			__( 'MadaCommerce', 'mada-commerce' ),
			Capabilities::ACCESS,
			self::PAGE_SLUG,
			array( $this, 'render' ),
			'dashicons-store',
			56
		);
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::ACCESS ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'MadaCommerce', 'mada-commerce' ) . '</h1>';

		if ( ! $this->status->is_catalog_available() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The catalogue is unavailable until the configuration below is fixed by the site administrator.', 'mada-commerce' ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Configuration status', 'mada-commerce' ) . '</h2>';
		Status_Table::render( $this->status->checks() );

		echo '<p>' . esc_html__( 'The catalogue management screens will be available in a later version.', 'mada-commerce' ) . '</p>';
		echo '</div>';
	}
}
