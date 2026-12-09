/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Orders of attribute values on the shop.
 *
 * @return {Array<{label: string, value: string}>} Options.
 */
export function orderByOptions() {
	return [
		{ label: __( 'Custom order', 'mada-commerce' ), value: 'menu_order' },
		{ label: __( 'Name', 'mada-commerce' ), value: 'name' },
		{
			label: __( 'Name (numbers in order)', 'mada-commerce' ),
			value: 'name_num',
		},
		{ label: __( 'Creation order', 'mada-commerce' ), value: 'id' },
	];
}

/**
 * Label of an order of values.
 *
 * @param {string} orderBy Order.
 * @return {string} Label.
 */
export function orderByLabel( orderBy ) {
	return (
		orderByOptions().find( ( option ) => option.value === orderBy )
			?.label ?? orderBy
	);
}
