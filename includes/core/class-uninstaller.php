<?php
/**
 * Uninstallation.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Removes MadaCommerce data when the administrator explicitly asked for it.
 *
 * Catalogue data (products, variations, categories, attributes, media) and the contact cart page are never removed:
 * they belong to WooCommerce and to the site.
 *
 * @since 0.1.0
 */
final class Uninstaller {

	/**
	 * Uninstall callback.
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		// Scheduled tasks are always removed: they cannot run without the plugin.
		Deactivator::clear_scheduled_events();

		if ( ! Options::delete_data_on_uninstall() ) {
			return;
		}

		self::delete_options();
		self::delete_metadata();
		self::delete_invitations();
	}

	/**
	 * Deletes options and transients whose name starts with the plugin prefix.
	 *
	 * @return void
	 */
	private static function delete_options(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of the plugin's own options on uninstall.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( 'madacommerce_' ) . '%',
				$wpdb->esc_like( '_transient_madacommerce_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_madacommerce_' ) . '%'
			)
		);

		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * Deletes user and post metadata whose key starts with `_madacommerce_`.
	 *
	 * Only the metadata is removed: users, products and attachments are kept.
	 *
	 * @return void
	 */
	private static function delete_metadata(): void {
		global $wpdb;

		$like = $wpdb->esc_like( '_madacommerce_' ) . '%';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of the plugin's own metadata on uninstall.
		$user_keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like ) );
		$post_keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) );
		// phpcs:enable

		foreach ( $user_keys as $key ) {
			delete_metadata( 'user', 0, $key, '', true );
		}

		foreach ( $post_keys as $key ) {
			delete_metadata( 'post', 0, $key, '', true );
		}
	}

	/**
	 * Deletes stored invitations.
	 *
	 * @return void
	 */
	private static function delete_invitations(): void {
		$ids = get_posts(
			array(
				'post_type'      => 'madacommerce_invite',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}
}
