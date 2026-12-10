<?php
/**
 * French translation.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Admin\Admin_App;
use MadaCommerce\Front\Public_Components;
use MadaCommerce\Plugin;
use WP_UnitTestCase;

/**
 * The translations shipped in languages/ are loaded on a French site, for PHP and for the scripts.
 */
final class TranslationTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		add_filter( 'determine_locale', array( $this, 'french' ) );
		add_filter( 'plugin_locale', array( $this, 'french' ) );
		unload_textdomain( 'mada-commerce' );
		Plugin::instance()->load_textdomain();
	}

	public function tear_down(): void {
		remove_filter( 'determine_locale', array( $this, 'french' ) );
		remove_filter( 'plugin_locale', array( $this, 'french' ) );
		unload_textdomain( 'mada-commerce' );
		parent::tear_down();
	}

	/**
	 * Locale of the site.
	 */
	public function french(): string {
		return 'fr_FR';
	}

	public function test_php_strings_are_in_french(): void {
		$this->assertSame( 'Ma sélection', __( 'My selection', 'mada-commerce' ) );
		$this->assertSame( 'ma-selection', _x( 'my-selection', 'contact cart page slug', 'mada-commerce' ) );
		$this->assertSame( 'Ajouter à ma sélection', __( 'Add to my selection', 'mada-commerce' ) );
		/* translators: %d: number of variations. */
		$this->assertSame( '1 variation ne respecte pas les règles du catalogue', sprintf( _n( '%d variation breaks the catalogue rules', '%d variations break the catalogue rules', 1, 'mada-commerce' ), 1 ) );
		/* translators: %d: number of variations. */
		$this->assertSame( '3 variations ne respectent pas les règles du catalogue', sprintf( _n( '%d variation breaks the catalogue rules', '%d variations break the catalogue rules', 3, 'mada-commerce' ), 3 ) );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function scripts(): array {
		return array(
			'admin screens'  => array( Admin_App::SCRIPT_HANDLE, 'admin/js/build/index.js', 'Ajouter un produit' ),
			'public scripts' => array( Public_Components::SCRIPT_HANDLE, 'public/js/build/selection.js', 'Envoyer sur WhatsApp' ),
		);
	}

	/**
	 * @dataProvider scripts
	 *
	 * @param string $handle Script handle.
	 * @param string $file   Built file, in the plugin folder.
	 * @param string $text   A translation the script uses.
	 */
	public function test_scripts_get_their_french_strings( string $handle, string $file, string $text ): void {
		wp_deregister_script( $handle );
		wp_register_script( $handle, plugins_url( $file, MADACOMMERCE_FILE ), array( 'wp-i18n' ), '1', true );

		$json = load_script_textdomain( $handle, 'mada-commerce', MADACOMMERCE_PATH . 'languages' );

		$this->assertIsString( $json, "No translation file for $file." );
		$data = json_decode( $json, true );
		$this->assertSame( 'fr_FR', $data['locale_data']['messages']['']['lang'] );
		$this->assertContains( array( $text ), $data['locale_data']['messages'] );
	}
}
