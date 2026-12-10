<?php
/**
 * Plugin bootstrap.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce;

// Before the imports: Plugin Check looks for this guard at the start of the file.
defined( 'ABSPATH' ) || exit;

use MadaCommerce\Admin\Admin_App;
use MadaCommerce\Admin\Admin_Notices;
use MadaCommerce\Admin\Product_Compatibility_Column;
use MadaCommerce\Admin\Setup_Screen;
use MadaCommerce\Api\Attributes_Controller;
use MadaCommerce\Api\Auth_Controller;
use MadaCommerce\Api\Categories_Controller;
use MadaCommerce\Api\Invitations_Controller;
use MadaCommerce\Api\Media_Controller;
use MadaCommerce\Api\Products_Controller;
use MadaCommerce\Api\Rest_Api;
use MadaCommerce\Api\Settings_Controller;
use MadaCommerce\Api\System_Controller;
use MadaCommerce\Api\Users_Controller;
use MadaCommerce\Api\Variations_Controller;
use MadaCommerce\Auth\Bearer_Authentication;
use MadaCommerce\Auth\Rate_Limiter;
use MadaCommerce\Auth\Session_Lifecycle;
use MadaCommerce\Auth\Session_Repository;
use MadaCommerce\Auth\Session_Service;
use MadaCommerce\Catalog\Attribute_Service;
use MadaCommerce\Catalog\Catalog_Engine;
use MadaCommerce\Catalog\Category_Service;
use MadaCommerce\Catalog\Media_Service;
use MadaCommerce\Catalog\Product_Service;
use MadaCommerce\Contact_Cart\Contact_Cart_Page;
use MadaCommerce\Core\Upgrader;
use MadaCommerce\Front\Add_To_Selection;
use MadaCommerce\Front\Header_Cart;
use MadaCommerce\Front\Public_Components;
use MadaCommerce\Permissions\Permission_Service;
use MadaCommerce\Settings\Settings_Service;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Invitation_Mailer;
use MadaCommerce\Users\Invitation_Page;
use MadaCommerce\Users\Invitation_Repository;
use MadaCommerce\Users\Invitation_Service;
use MadaCommerce\Users\Member_Repository;
use MadaCommerce\Users\Member_Service;
use MadaCommerce\Users\Ownership_Service;
use MadaCommerce\WooCommerce\Customer_Accounts;
use MadaCommerce\WooCommerce\Price_Display;
use MadaCommerce\WooCommerce\Product_Mapper;
use MadaCommerce\WooCommerce\Public_Price_Data;
use MadaCommerce\WooCommerce\Purchase_Blocker;
use MadaCommerce\WooCommerce\Setup_Wizard;
use MadaCommerce\WooCommerce\Stock_Neutralizer;
use MadaCommerce\WooCommerce\Store_Visibility;
use MadaCommerce\WooCommerce\WooCommerce_Adapter;
use MadaCommerce\WooCommerce\WooCommerce_Attribute_Store;
use MadaCommerce\WooCommerce\WooCommerce_Category_Store;
use MadaCommerce\WooCommerce\WooCommerce_Media_Store;
use MadaCommerce\WooCommerce\WooCommerce_Product_Store;


/**
 * Wires the plugin services and registers their hooks.
 *
 * Services are plain objects created once per request. There is no container: the graph is small and explicit.
 *
 * @since 0.1.0
 */
final class Plugin {

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * WooCommerce product mapper.
	 *
	 * @var Product_Mapper
	 */
	private Product_Mapper $product_mapper;

	/**
	 * Catalogue engine (WooCommerce adapter).
	 *
	 * @var Catalog_Engine
	 */
	private Catalog_Engine $catalog_engine;

	/**
	 * Product service.
	 *
	 * @var Product_Service
	 */
	private Product_Service $product_service;

	/**
	 * Category service.
	 *
	 * @var Category_Service
	 */
	private Category_Service $category_service;

	/**
	 * Attribute service.
	 *
	 * @var Attribute_Service
	 */
	private Attribute_Service $attribute_service;

	/**
	 * Media service.
	 *
	 * @var Media_Service
	 */
	private Media_Service $media_service;

	/**
	 * Member service.
	 *
	 * @var Member_Service
	 */
	private Member_Service $member_service;

	/**
	 * Invitation storage.
	 *
	 * @var Invitation_Repository
	 */
	private Invitation_Repository $invitation_repository;

	/**
	 * Invitation service.
	 *
	 * @var Invitation_Service
	 */
	private Invitation_Service $invitation_service;

	/**
	 * Rate limiter.
	 *
	 * @var Rate_Limiter
	 */
	private Rate_Limiter $rate_limiter;

	/**
	 * Mobile session service.
	 *
	 * @var Session_Service
	 */
	private Session_Service $session_service;

	/**
	 * Bearer token authentication.
	 *
	 * @var Bearer_Authentication
	 */
	private Bearer_Authentication $bearer;

	/**
	 * Member repository.
	 *
	 * @var Member_Repository
	 */
	private Member_Repository $members;

	/**
	 * Permission service.
	 *
	 * @var Permission_Service
	 */
	private Permission_Service $permissions;

	/**
	 * Ownership service.
	 *
	 * @var Ownership_Service
	 */
	private Ownership_Service $ownership;

	/**
	 * Configuration diagnostic.
	 *
	 * @var System_Status
	 */
	private System_Status $system_status;

	/**
	 * Returns the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Builds the service graph.
	 */
	private function __construct() {
		$this->product_mapper = new Product_Mapper();
		$this->catalog_engine = new WooCommerce_Adapter( $this->product_mapper );
		$this->members        = new Member_Repository();
		$this->permissions    = new Permission_Service( $this->members );
		$this->ownership      = new Ownership_Service( $this->members );
		$this->system_status  = new System_Status( $this->catalog_engine, $this->members );

		$media_store             = new WooCommerce_Media_Store();
		$this->product_service   = new Product_Service( new WooCommerce_Product_Store( $this->product_mapper, $media_store ), $this->catalog_engine );
		$this->category_service  = new Category_Service( new WooCommerce_Category_Store(), $media_store );
		$this->attribute_service = new Attribute_Service( new WooCommerce_Attribute_Store() );
		$this->media_service     = new Media_Service( $media_store );

		$this->member_service        = new Member_Service( $this->members );
		$this->invitation_repository = new Invitation_Repository();
		$this->invitation_service    = new Invitation_Service( $this->invitation_repository, $this->members, new Invitation_Mailer() );

		$this->rate_limiter    = new Rate_Limiter();
		$this->session_service = new Session_Service( new Session_Repository(), $this->members, $this->member_service, $this->rate_limiter );
		$this->bearer          = new Bearer_Authentication( $this->session_service );
	}

	/**
	 * Registers the hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'before_woocommerce_init', array( $this, 'declare_woocommerce_compatibility' ) );
		add_action( 'init', array( $this, 'load_textdomain' ) );
		// After the post types (init 0) and before anything reads the options: migrations may create pages.
		add_action( 'init', array( Upgrader::class, 'maybe_upgrade' ), 1 );

		// Business permissions do not depend on WooCommerce: they stay enforced even when the catalogue is unavailable.
		$this->permissions->register();

		// WooCommerce adaptations are always active, whatever the diagnostic says: the purchase funnel must never open.
		( new Purchase_Blocker() )->register();
		( new Stock_Neutralizer() )->register();
		( new Store_Visibility() )->register();
		( new Customer_Accounts() )->register();
		( new Price_Display( $this->product_mapper ) )->register();
		( new Public_Price_Data( $this->product_mapper ) )->register();

		$this->invitation_repository->register();
		$this->bearer->register();
		( new Session_Lifecycle( $this->session_service ) )->register();
		( new Invitation_Page( $this->invitation_service, $this->members ) )->register();
		( new Contact_Cart_Page() )->register();
		( new Public_Components() )->register();
		( new Add_To_Selection() )->register();
		( new Header_Cart() )->register();

		( new Rest_Api(
			new Products_Controller( $this->product_service, $this->members, $this->system_status ),
			new Variations_Controller( $this->product_service, $this->members, $this->system_status ),
			new Categories_Controller( $this->category_service, $this->members, $this->system_status ),
			new Attributes_Controller( $this->attribute_service, $this->members, $this->system_status ),
			new Media_Controller( $this->media_service, $this->rate_limiter, $this->members, $this->system_status ),
			new Auth_Controller( $this->session_service, $this->bearer, $this->members, $this->system_status ),
			new Users_Controller( $this->member_service, $this->members, $this->system_status ),
			new Invitations_Controller( $this->invitation_service, $this->member_service, $this->members, $this->system_status ),
			new Settings_Controller( new Settings_Service(), $this->members, $this->system_status ),
			new System_Controller( $this->members, $this->system_status )
		) )->register();

		if ( is_admin() ) {
			( new Setup_Wizard() )->register();
			( new Product_Compatibility_Column( $this->catalog_engine ) )->register();
			( new Setup_Screen( $this->ownership, $this->members, $this->system_status ) )->register();
			( new Admin_App( $this->member_service ) )->register();
			( new Admin_Notices( $this->system_status ) )->register();
		}
	}

	/**
	 * Declares compatibility with WooCommerce features MadaCommerce does not interfere with.
	 *
	 * MadaCommerce never reads or writes orders, so it is compatible with High-Performance Order Storage.
	 *
	 * @return void
	 */
	public function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MADACOMMERCE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MADACOMMERCE_FILE, true );
		}
	}

	/**
	 * Loads translations shipped in the languages folder.
	 *
	 * The plugin is not distributed on WordPress.org for the MVP, so translations are not loaded automatically.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'mada-commerce', false, dirname( plugin_basename( MADACOMMERCE_FILE ) ) . '/languages' );
	}

	/**
	 * Returns the catalogue engine.
	 *
	 * @return Catalog_Engine
	 */
	public function catalog_engine(): Catalog_Engine {
		return $this->catalog_engine;
	}

	/**
	 * Returns the product service.
	 *
	 * @return Product_Service
	 */
	public function product_service(): Product_Service {
		return $this->product_service;
	}

	/**
	 * Returns the mobile session service.
	 *
	 * @return Session_Service
	 */
	public function sessions(): Session_Service {
		return $this->session_service;
	}

	/**
	 * Returns the bearer token authentication.
	 *
	 * @return Bearer_Authentication
	 */
	public function bearer(): Bearer_Authentication {
		return $this->bearer;
	}

	/**
	 * Returns the member service.
	 *
	 * @return Member_Service
	 */
	public function member_service(): Member_Service {
		return $this->member_service;
	}

	/**
	 * Returns the invitation service.
	 *
	 * @return Invitation_Service
	 */
	public function invitations(): Invitation_Service {
		return $this->invitation_service;
	}

	/**
	 * Returns the member repository.
	 *
	 * @return Member_Repository
	 */
	public function members(): Member_Repository {
		return $this->members;
	}

	/**
	 * Returns the permission service.
	 *
	 * @return Permission_Service
	 */
	public function permissions(): Permission_Service {
		return $this->permissions;
	}

	/**
	 * Returns the ownership service.
	 *
	 * @return Ownership_Service
	 */
	public function ownership(): Ownership_Service {
		return $this->ownership;
	}

	/**
	 * Returns the configuration diagnostic.
	 *
	 * @return System_Status
	 */
	public function system_status(): System_Status {
		return $this->system_status;
	}
}
