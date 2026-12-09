<?php
/**
 * Configuration diagnostic table.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Admin;

use MadaCommerce\System\System_Status;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the result of the configuration checks.
 *
 * @since 0.1.0
 */
final class Status_Table {

	/**
	 * Renders the table.
	 *
	 * @param array<string, bool> $checks Check code => passed.
	 * @return void
	 */
	public static function render( array $checks ): void {
		echo '<table class="widefat striped" style="max-width:640px"><tbody>';

		foreach ( $checks as $code => $passed ) {
			printf(
				'<tr><td>%1$s</td><td><span class="dashicons %2$s" aria-hidden="true"></span> %3$s</td></tr>',
				esc_html( System_Status::label( $code ) ),
				esc_attr( $passed ? 'dashicons-yes-alt' : 'dashicons-warning' ),
				esc_html( $passed ? __( 'OK', 'mada-commerce' ) : __( 'To fix', 'mada-commerce' ) )
			);
		}

		echo '</tbody></table>';
	}
}
