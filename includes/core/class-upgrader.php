<?php
/**
 * Data migrations.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Brings stored data up to the current schema version.
 *
 * Each migration is additive and idempotent. A migration never deletes catalogue data.
 *
 * @since 0.1.0
 */
final class Upgrader {

	/**
	 * Current data schema version.
	 */
	public const SCHEMA_VERSION = 1;

	/**
	 * Runs pending migrations, if any.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		$installed = (int) get_option( Options::DB_VERSION, 0 );

		if ( $installed >= self::SCHEMA_VERSION ) {
			return;
		}

		for ( $version = $installed + 1; $version <= self::SCHEMA_VERSION; $version++ ) {
			$method = 'migrate_to_' . $version;
			self::$method();
			update_option( Options::DB_VERSION, $version );
		}

		/**
		 * Fires after MadaCommerce data was migrated.
		 *
		 * @since 0.1.0
		 *
		 * @param int $from Previous schema version (0 on a fresh install).
		 * @param int $to   Current schema version.
		 */
		do_action( 'madacommerce_upgraded', $installed, self::SCHEMA_VERSION );
	}

	/**
	 * Version 1: initial options.
	 *
	 * @return void
	 */
	private static function migrate_to_1(): void {
		Options::install_defaults();
	}
}
