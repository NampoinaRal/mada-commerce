<?php
/**
 * Activation.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Runs when the plugin is activated.
 *
 * Activation refuses unsupported environments. It cannot display a form, so the first Owner is designated afterwards on the setup screen.
 *
 * @since 0.1.0
 */
final class Activator {

	/**
	 * Activation callback.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ): void {
		$unmet = Requirements::unmet_for_current_site();

		if ( $network_wide && ! in_array( Requirements::MULTISITE, $unmet, true ) ) {
			$unmet[] = Requirements::MULTISITE;
		}

		if ( array() !== $unmet ) {
			// Dying here aborts the activation: WordPress only marks the plugin active after this hook returns.
			wp_die(
				wp_kses_post( self::failure_message( $unmet ) ),
				esc_html__( 'MadaCommerce cannot be activated', 'mada-commerce' ),
				array( 'back_link' => true )
			);
		}

		Upgrader::maybe_upgrade();
	}

	/**
	 * Builds the activation failure message.
	 *
	 * @param string[] $unmet Requirement codes.
	 * @return string HTML.
	 */
	private static function failure_message( array $unmet ): string {
		$items = '';
		foreach ( $unmet as $code ) {
			$items .= '<li>' . esc_html( Requirements::describe( $code ) ) . '</li>';
		}

		return '<p>' . esc_html__( 'MadaCommerce cannot be activated on this site:', 'mada-commerce' ) . '</p><ul>' . $items . '</ul>';
	}
}
