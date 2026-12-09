<?php
/**
 * Deactivation.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Runs when the plugin is deactivated.
 *
 * Deactivation keeps every piece of data. It only stops the scheduled tasks owned by the plugin.
 *
 * @since 0.1.0
 */
final class Deactivator {

	/**
	 * Deactivation callback.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		self::clear_scheduled_events();
	}

	/**
	 * Unschedules every WP-Cron event whose hook belongs to MadaCommerce.
	 *
	 * @return void
	 */
	public static function clear_scheduled_events(): void {
		$cron = _get_cron_array();

		if ( ! is_array( $cron ) ) {
			return;
		}

		$hooks = array();
		foreach ( $cron as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( str_starts_with( (string) $hook, 'madacommerce_' ) ) {
					$hooks[ $hook ] = true;
				}
			}
		}

		foreach ( array_keys( $hooks ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}
}
