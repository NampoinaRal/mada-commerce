<?php
/**
 * Technical setup screen.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Admin;

use MadaCommerce\Contact_Cart\Contact_Cart_Page;
use MadaCommerce\Core\Options;
use MadaCommerce\Permissions\Roles;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Member_Repository;
use MadaCommerce\Users\Ownership_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Settings > MadaCommerce: technical screen reserved to the WordPress administrator.
 *
 * It shows the configuration diagnostic, lets the administrator designate the first Owner or recover ownership, and
 * holds the "delete data on uninstall" option. It grants no business permission to the administrator.
 *
 * @since 0.1.0
 */
final class Setup_Screen {

	public const PAGE_SLUG        = 'madacommerce-setup';
	public const ACTION_OWNER     = 'madacommerce_designate_owner';
	public const ACTION_UNINSTALL = 'madacommerce_uninstall_option';
	public const ACTION_CART_PAGE = 'madacommerce_create_contact_cart_page';

	/**
	 * Capability required: technical administration of the site.
	 */
	public const CAPABILITY = 'manage_options';

	/**
	 * Ownership service.
	 *
	 * @var Ownership_Service
	 */
	private Ownership_Service $ownership;

	/**
	 * Member repository.
	 *
	 * @var Member_Repository
	 */
	private Member_Repository $members;

	/**
	 * Configuration diagnostic.
	 *
	 * @var System_Status
	 */
	private System_Status $status;

	/**
	 * Constructor.
	 *
	 * @param Ownership_Service $ownership Ownership service.
	 * @param Member_Repository $members   Member repository.
	 * @param System_Status     $status    Configuration diagnostic.
	 */
	public function __construct( Ownership_Service $ownership, Member_Repository $members, System_Status $status ) {
		$this->ownership = $ownership;
		$this->members   = $members;
		$this->status    = $status;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION_OWNER, array( $this, 'handle_owner_designation' ) );
		add_action( 'admin_post_' . self::ACTION_UNINSTALL, array( $this, 'handle_uninstall_option' ) );
		add_action( 'admin_post_' . self::ACTION_CART_PAGE, array( $this, 'handle_contact_cart_page' ) );
	}

	/**
	 * URL of the screen.
	 *
	 * @param array<string, string> $args Extra query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE_SLUG ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Adds the page under Settings.
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_options_page(
			__( 'MadaCommerce setup', 'mada-commerce' ),
			__( 'MadaCommerce', 'mada-commerce' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Handles the first Owner designation and ownership recovery.
	 *
	 * @return void
	 */
	public function handle_owner_designation(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to designate shop Owners.', 'mada-commerce' ), 403 );
		}

		check_admin_referer( self::ACTION_OWNER );

		$user_id = isset( $_POST['madacommerce_owner'] ) ? absint( wp_unslash( $_POST['madacommerce_owner'] ) ) : 0;
		$confirm = ! empty( $_POST['madacommerce_confirm'] );

		if ( 0 === $user_id || ! $confirm ) {
			$this->redirect_with( 'confirmation_required' );
		}

		$result = $this->ownership->needs_first_owner()
			? $this->ownership->designate_first_owner( $user_id )
			: $this->ownership->recover_ownership( $user_id );

		$this->redirect_with( is_wp_error( $result ) ? $result->get_error_code() : 'owner_designated' );
	}

	/**
	 * Handles the "delete data on uninstall" option.
	 *
	 * @return void
	 */
	public function handle_uninstall_option(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change this option.', 'mada-commerce' ), 403 );
		}

		check_admin_referer( self::ACTION_UNINSTALL );

		update_option( Options::DELETE_DATA_ON_UNINSTALL, ! empty( $_POST['madacommerce_delete_data'] ), false );

		$this->redirect_with( 'option_saved' );
	}

	/**
	 * Creates the contact cart page again, after it was deleted.
	 *
	 * @return void
	 */
	public function handle_contact_cart_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to create pages here.', 'mada-commerce' ), 403 );
		}

		check_admin_referer( self::ACTION_CART_PAGE );

		$this->redirect_with( is_wp_error( Contact_Cart_Page::ensure() ) ? 'cart_page_failed' : 'cart_page_created' );
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'MadaCommerce setup', 'mada-commerce' ) . '</h1>';

		$this->render_message();
		$this->render_status();
		$this->render_contact_cart_page();
		$this->render_owners();
		$this->render_uninstall_option();

		echo '</div>';
	}

	/**
	 * Renders the result of the last action.
	 *
	 * @return void
	 */
	private function render_message(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only status code set by our own redirect.
		$code = isset( $_GET['madacommerce_result'] ) ? sanitize_key( wp_unslash( $_GET['madacommerce_result'] ) ) : '';

		$messages = array(
			'owner_designated'          => array( 'success', __( 'The Owner has been designated.', 'mada-commerce' ) ),
			'option_saved'              => array( 'success', __( 'The option has been saved.', 'mada-commerce' ) ),
			'cart_page_created'         => array( 'success', __( 'The contact cart page is published.', 'mada-commerce' ) ),
			'cart_page_failed'          => array( 'error', __( 'The contact cart page could not be created. Try again, or create a page with the "My selection" block.', 'mada-commerce' ) ),
			'confirmation_required'     => array( 'error', __( 'Select a user and confirm the operation.', 'mada-commerce' ) ),
			'owner_already_initialized' => array( 'error', __( 'The first Owner has already been designated.', 'mada-commerce' ) ),
			'already_owner'             => array( 'error', __( 'This user is already an active Owner.', 'mada-commerce' ) ),
			'user_not_found'            => array( 'error', __( 'The selected user does not exist.', 'mada-commerce' ) ),
		);

		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $messages[ $code ][0] ),
			esc_html( $messages[ $code ][1] )
		);
	}

	/**
	 * Renders the configuration diagnostic.
	 *
	 * @return void
	 */
	private function render_status(): void {
		echo '<h2>' . esc_html__( 'Configuration', 'mada-commerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'MadaCommerce never changes these settings automatically. Fix any failed check in WooCommerce or below.', 'mada-commerce' ) . '</p>';

		Status_Table::render( $this->status->checks() );
	}

	/**
	 * Renders the contact cart page: a link to it, or a button to create it again.
	 *
	 * @return void
	 */
	private function render_contact_cart_page(): void {
		echo '<h2>' . esc_html__( 'Contact cart page', 'mada-commerce' ) . '</h2>';

		$id = Contact_Cart_Page::id();
		if ( 0 !== $id ) {
			printf(
				'<p>%1$s <a href="%2$s">%3$s</a> · <a href="%4$s">%5$s</a></p>',
				esc_html__( 'Buyers review and send their selection on this page.', 'mada-commerce' ),
				esc_url( (string) get_permalink( $id ) ),
				esc_html__( 'View', 'mada-commerce' ),
				esc_url( (string) get_edit_post_link( $id ) ),
				esc_html__( 'Edit', 'mada-commerce' )
			);
			return;
		}

		echo '<p>' . esc_html__( 'The contact cart page is missing: buyers cannot review or send their selection, and the WooCommerce cart pages lead to the shop instead. Create it again: the new page holds the "My selection" block, which you can move or style like any block.', 'mada-commerce' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_CART_PAGE ) . '" />';
		wp_nonce_field( self::ACTION_CART_PAGE );
		submit_button( __( 'Create the contact cart page', 'mada-commerce' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Renders the Owner designation form.
	 *
	 * @return void
	 */
	private function render_owners(): void {
		$first = $this->ownership->needs_first_owner();

		echo '<h2>' . esc_html__( 'Shop Owners', 'mada-commerce' ) . '</h2>';

		if ( $first ) {
			echo '<p>' . esc_html__( 'Designate the first Owner of the shop. The Owner manages the catalogue, the shop settings and the members. You do not become Owner unless you select yourself.', 'mada-commerce' ) . '</p>';
		} else {
			$this->render_owner_list();
			echo '<p>' . esc_html__( 'Ownership recovery: if the Owners lost access or are unavailable, designate an existing user as an additional Owner. This gives no extra WordPress privilege.', 'mada-commerce' ) . '</p>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_OWNER ) . '" />';
		wp_nonce_field( self::ACTION_OWNER );

		echo '<p><label for="madacommerce_owner">' . esc_html__( 'User', 'mada-commerce' ) . '</label><br />';
		wp_dropdown_users(
			array(
				'name'              => 'madacommerce_owner',
				'id'                => 'madacommerce_owner',
				'show_option_none'  => __( '— Select a user —', 'mada-commerce' ),
				'option_none_value' => '0',
				'show'              => 'display_name_with_login',
			)
		);
		echo '</p>';

		echo '<p><label><input type="checkbox" name="madacommerce_confirm" value="1" /> ' . esc_html__( 'I confirm that this user becomes an Owner of the shop.', 'mada-commerce' ) . '</label></p>';

		submit_button( $first ? __( 'Designate the first Owner', 'mada-commerce' ) : __( 'Designate as Owner', 'mada-commerce' ) );
		echo '</form>';
	}

	/**
	 * Renders the list of active Owners.
	 *
	 * @return void
	 */
	private function render_owner_list(): void {
		$ids = $this->members->active_owner_ids();

		if ( array() === $ids ) {
			echo '<p><strong>' . esc_html__( 'There is no active Owner.', 'mada-commerce' ) . '</strong></p>';
			return;
		}

		echo '<p>' . esc_html__( 'Active Owners:', 'mada-commerce' ) . '</p><ul class="ul-disc">';
		foreach ( $ids as $id ) {
			$user = get_userdata( $id );
			if ( $user instanceof \WP_User ) {
				echo '<li>' . esc_html( $user->display_name . ' (' . $user->user_login . ') — ' . Roles::label( Roles::OWNER ) ) . '</li>';
			}
		}
		echo '</ul>';
	}

	/**
	 * Renders the uninstall option.
	 *
	 * @return void
	 */
	private function render_uninstall_option(): void {
		echo '<h2>' . esc_html__( 'Uninstallation', 'mada-commerce' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_UNINSTALL ) . '" />';
		wp_nonce_field( self::ACTION_UNINSTALL );

		echo '<p><label><input type="checkbox" name="madacommerce_delete_data" value="1" ' . checked( Options::delete_data_on_uninstall(), true, false ) . ' /> ';
		echo esc_html__( 'Delete all MadaCommerce data (settings, members, sessions, invitations) when the plugin is deleted.', 'mada-commerce' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'Products, variations, categories, attributes and media are never deleted: they belong to WooCommerce and to the site.', 'mada-commerce' ) . '</p>';

		submit_button( __( 'Save', 'mada-commerce' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Redirects back to the screen with a result code, then stops.
	 *
	 * @param string $code Result code.
	 * @return never
	 */
	private function redirect_with( string $code ): never {
		wp_safe_redirect( self::url( array( 'madacommerce_result' => $code ) ) );
		exit;
	}
}
