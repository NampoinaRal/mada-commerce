/**
 * Labels of catalogue values.
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { formatPrice } from '../format';

/**
 * Label of a publication status.
 *
 * @param {string} status `draft` or `publish`.
 * @return {string} Label.
 */
export function statusLabel( status ) {
	return status === 'publish'
		? __( 'Published', 'mada-commerce' )
		: __( 'Draft', 'mada-commerce' );
}

/**
 * Label of a product type.
 *
 * @param {string} type `simple` or `variable`.
 * @return {string} Label.
 */
export function typeLabel( type ) {
	return type === 'variable'
		? __( 'Variable product', 'mada-commerce' )
		: __( 'Simple product', 'mada-commerce' );
}

/**
 * Price of a product as shown to the merchant.
 *
 * @param {Object} product Product.
 * @return {string} Price.
 */
export function productPrice( product ) {
	if ( product.type === 'variable' ) {
		return __( 'Price per variation', 'mada-commerce' );
	}
	if ( product.price_type === 'on_request' ) {
		return __( 'Price on request', 'mada-commerce' );
	}
	return product.regular_price ? formatPrice( product.regular_price ) : '—';
}

/**
 * Explanation of a compatibility reason (`Compatibility_Report`).
 *
 * @param {string} reason Reason code.
 * @return {string} Explanation.
 */
export function compatibilityReason( reason ) {
	switch ( reason ) {
		case 'unsupported_type':
			return __(
				'This type of product is not managed by MadaCommerce.',
				'mada-commerce'
			);
		case 'invalid_price':
			return __(
				'The price is not a whole number of ariary.',
				'mada-commerce'
			);
		case 'price_on_request_has_price':
			return __(
				'The product is on request but still has a price.',
				'mada-commerce'
			);
		case 'sale_price_not_supported':
			return __(
				'The product has a sale price, which MadaCommerce does not use.',
				'mada-commerce'
			);
		case 'parent_price_not_supported':
			return __(
				'The variable product has its own price; prices belong to its variations.',
				'mada-commerce'
			);
		case 'invalid_variation_attributes':
			return __(
				'A variation does not match the attributes of the product.',
				'mada-commerce'
			);
		case 'no_valid_variation':
			return __(
				'The product is published without any valid variation.',
				'mada-commerce'
			);
		default:
			return reason;
	}
}
