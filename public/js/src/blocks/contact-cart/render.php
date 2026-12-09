<?php
/**
 * Server rendering of the "Contact cart" block.
 *
 * @package MadaCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
echo \MadaCommerce\Front\Public_Components::contact_cart_html( get_block_wrapper_attributes( array( 'class' => 'madacommerce-contact-cart' ) ) );
