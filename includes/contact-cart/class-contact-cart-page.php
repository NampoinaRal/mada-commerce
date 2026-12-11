<?php
/**
 * Contact cart page.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Contact_Cart;

use MadaCommerce\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * The page where buyers review their selection and send it to the shop.
 *
 * MadaCommerce creates it once, when its data is installed, with the contact cart block. Its ID is stored in the
 * `madacommerce_contact_cart_page_id` option. The site owner can edit it, move the block, or use the shortcode
 * instead. If the page is deleted, the diagnostic reports it and the setup screen offers to create it again: nothing
 * is recreated automatically.
 *
 * @since 0.1.0
 */
final class Contact_Cart_Page {

	/**
	 * Block of the contact cart.
	 */
	public const BLOCK = 'madacommerce/contact-cart';

	/**
	 * Shortcode of the contact cart.
	 */
	public const SHORTCODE = 'madacommerce_contact_cart';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'display_post_states', array( $this, 'post_states' ), 10, 2 );
	}

	/**
	 * ID of the published contact cart page, or 0.
	 *
	 * @return int
	 */
	public static function id(): int {
		$id = (int) get_option( Options::CONTACT_CART_PAGE_ID, 0 );

		return $id > 0 && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * URL of the contact cart page, or null when it does not exist.
	 *
	 * @return string|null
	 */
	public static function url(): ?string {
		$id = self::id();

		return 0 === $id ? null : (string) get_permalink( $id );
	}

	/**
	 * Creates the page unless a published one already exists.
	 *
	 * @return int|\WP_Error Page ID.
	 */
	public static function ensure() {
		$id = self::id();

		return 0 === $id ? self::create() : $id;
	}

	/**
	 * Creates a new contact cart page and stores its ID.
	 *
	 * @return int|\WP_Error Page ID.
	 */
	public static function create() {
		$id = wp_insert_post(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_title'     => __( 'My selection', 'mada-commerce' ),
				'post_name'      => _x( 'my-selection', 'contact cart page slug', 'mada-commerce' ),
				'post_content'   => '<!-- wp:' . self::BLOCK . ' /-->',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		update_option( Options::CONTACT_CART_PAGE_ID, $id );

		return $id;
	}

	/**
	 * Marks the page in the list of pages, as WooCommerce does for its own pages.
	 *
	 * @param string[]|mixed $states Post states.
	 * @param \WP_Post|mixed $post   Post.
	 * @return string[]|mixed
	 */
	public function post_states( $states, $post = null ) {
		if ( is_array( $states ) && $post instanceof \WP_Post && 0 !== self::id() && self::id() === $post->ID ) {
			$states['madacommerce_contact_cart'] = __( 'MadaCommerce contact cart page', 'mada-commerce' );
		}

		return $states;
	}
}
