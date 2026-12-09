/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import Link from '../components/link';

/**
 * Tabs of the catalogue page.
 *
 * @param {Object} props
 * @param {string} props.current `products`, `categories` or `attributes`.
 * @return {Element} Element.
 */
export default function CatalogTabs( { current } ) {
	const tabs = [
		{ tab: 'products', label: __( 'Products', 'mada-commerce' ), to: {} },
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
	];

	return (
		<nav
			className="nav-tab-wrapper madacommerce-tabs"
			aria-label={ __( 'Catalogue', 'mada-commerce' ) }
		>
			{ tabs.map( ( { tab, label, to } ) => (
				<Link
					key={ tab }
					to={ to }
					className={
						tab === current ? 'nav-tab nav-tab-active' : 'nav-tab'
					}
					aria-current={ tab === current ? 'page' : undefined }
				>
					{ label }
				</Link>
			) ) }
		</nav>
	);
}
