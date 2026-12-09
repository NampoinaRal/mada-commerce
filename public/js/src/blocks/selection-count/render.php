<?php
/**
 * Server rendering of the "My selection" block.
 *
 * @package MadaCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
echo \MadaCommerce\Front\Public_Components::selection_count_html( get_block_wrapper_attributes( array( 'class' => 'madacommerce-selection-count' ) ) );
