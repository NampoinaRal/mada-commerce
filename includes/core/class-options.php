<?php
/**
 * Plugin options.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Names, defaults and access to the options stored by MadaCommerce.
 *
 * @since 0.1.0
 */
final class Options {

	/**
	 * Data schema version, used by migrations.
	 */
	public const DB_VERSION = 'madacommerce_db_version';

	/**
	 * Shop settings (name, contact channels).
	 */
	public const SETTINGS = 'madacommerce_settings';

	/**
	 * Whether uninstalling removes MadaCommerce data. Off by default.
	 */
	public const DELETE_DATA_ON_UNINSTALL = 'madacommerce_delete_data_on_uninstall';

	/**
	 * ID of the contact cart page.
	 *
	 * @since 0.1.0
	 */
	public const CONTACT_CART_PAGE_ID = 'madacommerce_contact_cart_page_id';

	/**
	 * Returns the default shop settings.
	 *
	 * @return array{shop_name: string, contact_channels: array{whatsapp: array{enabled: bool, phone: string}, messenger: array{enabled: bool, url: string}}}
	 */
	public static function default_settings(): array {
		return array(
			'shop_name'        => '',
			'contact_channels' => array(
				'whatsapp'  => array(
					'enabled' => false,
					'phone'   => '',
				),
				'messenger' => array(
					'enabled' => false,
					'url'     => '',
				),
			),
		);
	}

	/**
	 * Returns the shop settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$stored = get_option( self::SETTINGS, array() );

		return array_replace_recursive( self::default_settings(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Creates the options that do not exist yet, without overwriting existing values.
	 *
	 * @return void
	 */
	public static function install_defaults(): void {
		$defaults              = self::default_settings();
		$defaults['shop_name'] = (string) get_bloginfo( 'name' );

		add_option( self::SETTINGS, $defaults );
		add_option( self::DELETE_DATA_ON_UNINSTALL, false, '', false );
	}

	/**
	 * Whether the administrator asked to remove all data on uninstall.
	 *
	 * @return bool
	 */
	public static function delete_data_on_uninstall(): bool {
		return (bool) get_option( self::DELETE_DATA_ON_UNINSTALL, false );
	}

	/**
	 * Whether the plugin data has been initialised.
	 *
	 * @return bool
	 */
	public static function is_initialized(): bool {
		return (int) get_option( self::DB_VERSION, 0 ) >= 1;
	}
}
