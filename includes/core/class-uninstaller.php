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
		// Scheduled tasks and transients are always removed: they are temporary, and useless without the plugin.
		Deactivator::clear_scheduled_events();
		self::delete_transients();

		if ( ! Options::delete_data_on_uninstall() ) {
			return;
		}

		self::delete_options();
		self::delete_metadata();
		self::delete_invitations();
	}

	/**
	 * Deletes the transients whose name starts with the plugin prefix, such as the sign-in attempt counters.
	 *
	 * @return void
	 */
	private static function delete_transients(): void {
		foreach ( self::option_names( '_transient_madacommerce_' ) as $name ) {
			delete_transient( substr( $name, strlen( '_transient_' ) ) );
		}
		// Timeouts left without their transient.
		foreach ( self::option_names( '_transient_timeout_madacommerce_' ) as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * Deletes the options whose name starts with the plugin prefix.
	 *
	 * @return void
	 */
	private static function delete_options(): void {
		foreach ( self::option_names( 'madacommerce_' ) as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * Names of the options that start with a prefix.
	 *
	 * @param string $prefix Prefix.
	 * @return string[]
	 */
	private static function option_names( string $prefix ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of the plugin's own options on uninstall.
		return $wpdb->get_col(
			$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' )
		);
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
