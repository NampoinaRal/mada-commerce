/**
 * Internal dependencies
 */
import { useRoute } from '../router';
import ProductEditor from './products/product-editor';
import ProductList from './products/product-list';

/**
 * Catalogue page: list of products (default), `view=new`, or `view=edit&id=…`.
 *
 * @return {Element} Element.
 */
export default function Catalog() {
	const route = useRoute();

	if ( route.view === 'new' ) {
		return <ProductEditor key="new" id={ null } />;
	}

	const id = parseInt( route.id ?? '', 10 );
	if ( route.view === 'edit' && id > 0 ) {
		return <ProductEditor key={ id } id={ id } />;
	}

	return <ProductList route={ route } />;
}
