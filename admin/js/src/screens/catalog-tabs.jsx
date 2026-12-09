/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import PageTabs from '../components/page-tabs';

/**
 * Tabs of the catalogue page.
 *
 * @param {Object} props
 * @param {string} props.current `products`, `categories` or `attributes`.
 * @return {Element} Element.
 */
export default function CatalogTabs( { current } ) {
	return (
		<PageTabs
			label={ __( 'Catalogue', 'mada-commerce' ) }
			current={ current }
			tabs={ [
				{
					tab: 'products',
					label: __( 'Products', 'mada-commerce' ),
					to: {},
				},
				{
					tab: 'categories',
					label: __( 'Categories', 'mada-commerce' ),
					to: { tab: 'categories' },
				},
				{
					tab: 'attributes',
					label: __( 'Attributes', 'mada-commerce' ),
					to: { tab: 'attributes' },
				},
			] }
		/>
	);
}
