<?php
/**
 * MadaCommerce management screens.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Admin;

use MadaCommerce\Permissions\Capabilities;
use MadaCommerce\Users\Member_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the "MadaCommerce" menu and loads the React application on its pages.
 *
 * Each page requires a MadaCommerce capability, so a member only sees the pages of their role. Hiding a page is never
 * a protection: every action is checked again by the REST API.
 *
 * @since 0.1.0
 */
final class Admin_App {

	public const PAGE_SLUG     = 'madacommerce';
	public const SCRIPT_HANDLE = 'madacommerce-admin';
	public const ROOT_ID       = 'madacommerce-admin';

	/**
	 * Built files, relative to the plugin folder.
	 */
	private const BUILD_DIR = 'admin/js/build/';

	/**
	 * Member service, which describes the current member.
	 *
	 * @var Member_Service
	 */
	private Member_Service $members;

	/**
	 * Hook suffixes of the registered pages, by page slug.
	 *
	 * @var array<string, string>
	 */
	private array $hooks = array();

	/**
	 * Constructor.
	 *
	 * @param Member_Service $members Member service.
	 */
	public function __construct( Member_Service $members ) {
		$this->members = $members;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Pages of the application: slug, menu title, capability and screen.
	 *
	 * The first page is the top-level menu.
	 *
	 * @return array<string, array{title: string, capability: string, screen: string}>
	 */
	public static function pages(): array {
		return array(
			self::PAGE_SLUG         => array(
				'title'      => __( 'Overview', 'mada-commerce' ),
				'capability' => Capabilities::ACCESS,
				'screen'     => 'overview',
			),
			'madacommerce-catalog'  => array(
				'title'      => __( 'Catalogue', 'mada-commerce' ),
				'capability' => Capabilities::MANAGE_CATALOG,
				'screen'     => 'catalog',
			),
			'madacommerce-settings' => array(
				'title'      => __( 'Settings', 'mada-commerce' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
				'screen'     => 'settings',
			),
			'madacommerce-members'  => array(
				'title'      => __( 'Members', 'mada-commerce' ),
				'capability' => Capabilities::MANAGE_MEMBERS,
				'screen'     => 'members',
			),
		);
	}

	/**
	 * Adds the menu and its pages. WordPress hides each page from users without its capability.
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

		foreach ( self::pages() as $slug => $page ) {
			$hook = add_submenu_page( self::PAGE_SLUG, $page['title'], $page['title'], $page['capability'], $slug, array( $this, 'render' ) );

			if ( false !== $hook ) {
				$this->hooks[ $slug ] = $hook;
			}
		}
	}

	/**
	 * Loads the application on its pages only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		$slug = array_search( $hook_suffix, $this->hooks, true );
		$page = false === $slug ? null : ( self::pages()[ $slug ] ?? null );

		if ( null === $page || ! current_user_can( $page['capability'] ) || ! self::is_built() ) {
			return;
		}

		$asset = require MADACOMMERCE_PATH . self::BUILD_DIR . 'index.asset.php';

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			MADACOMMERCE_URL . self::BUILD_DIR . 'index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_add_inline_script( self::SCRIPT_HANDLE, 'window.madaCommerceAdmin = ' . wp_json_encode( $this->boot_data( (string) $slug, $page['screen'] ) ) . ';', 'before' );
		wp_set_script_translations( self::SCRIPT_HANDLE, 'mada-commerce', MADACOMMERCE_PATH . 'languages' );

		if ( file_exists( MADACOMMERCE_PATH . self::BUILD_DIR . 'style-index.css' ) ) {
			wp_enqueue_style( self::SCRIPT_HANDLE, MADACOMMERCE_URL . self::BUILD_DIR . 'style-index.css', array( 'wp-components' ), $asset['version'] );
			wp_style_add_data( self::SCRIPT_HANDLE, 'rtl', 'replace' );
		}
	}

	/**
	 * Renders the container of the application.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::ACCESS ) ) {
			return;
		}

		echo '<div class="wrap">';

		if ( self::is_built() ) {
			echo '<div id="' . esc_attr( self::ROOT_ID ) . '"></div>';
			echo '<noscript><div class="notice notice-error inline"><p>' . esc_html__( 'The MadaCommerce screens need JavaScript.', 'mada-commerce' ) . '</p></div></noscript>';
		} else {
			echo '<h1>' . esc_html__( 'MadaCommerce', 'mada-commerce' ) . '</h1>';
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The MadaCommerce screens are missing from this copy of the plugin. Install the plugin from its release archive, or run "npm run build" in a development copy.', 'mada-commerce' ) . '</p></div>';
		}

		echo '</div>';
	}

	/**
	 * Data given to the application at start: the screen to show, the current member and the pages they can open.
	 *
	 * @param string $slug   Current page.
	 * @param string $screen Screen of the page.
	 * @return array<string, mixed>
	 */
	public function boot_data( string $slug, string $screen ): array {
		$profile = $this->members->get_profile( get_current_user_id() );

		$pages = array();
		foreach ( self::pages() as $page_slug => $page ) {
			if ( current_user_can( $page['capability'] ) ) {
				$pages[] = array(
					'slug'   => $page_slug,
					'screen' => $page['screen'],
					'title'  => $page['title'],
					'url'    => admin_url( 'admin.php?page=' . $page_slug ),
				);
			}
		}

		return array(
			'page'   => $slug,
			'screen' => $screen,
			'user'   => array(
				'id'           => $profile['id'],
				'name'         => $profile['display_name'],
				'role'         => $profile['role'],
				'capabilities' => $profile['capabilities'],
			),
			'pages'  => $pages,
		);
	}

	/**
	 * Whether the application was built.
	 *
	 * @return bool
	 */
	private static function is_built(): bool {
		return file_exists( MADACOMMERCE_PATH . self::BUILD_DIR . 'index.asset.php' );
	}
}
