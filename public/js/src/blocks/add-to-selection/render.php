<?php
/**
 * Server rendering of the "Add to my selection" block.
 *
 * @package MadaCommerce
 *
 * @var \WP_Block $block Block instance.
 */

use MadaCommerce\Front\Add_To_Selection;

defined( 'ABSPATH' ) || exit;

$madacommerce_product_id = 'product' === ( $block->context['postType'] ?? '' ) ? (int) ( $block->context['postId'] ?? 0 ) : 0;

$madacommerce_wrapper = get_block_wrapper_attributes( array( 'class' => Add_To_Selection::wrapper_class( Add_To_Selection::CONTEXT_SINGLE ) ) );

echo Add_To_Selection::html_for_post( $madacommerce_product_id, $madacommerce_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
