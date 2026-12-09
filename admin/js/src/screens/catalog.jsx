/**
 * Internal dependencies
 */
import { useRoute } from '../router';
import AttributeDetail from './attributes/attribute-detail';
import AttributeList from './attributes/attribute-list';
import CategoriesScreen from './categories/categories-screen';
import ProductEditor from './products/product-editor';
import ProductList from './products/product-list';

/**
 * Positive whole number from the URL, or null.
 *
 * @param {string|undefined} value Value.
 * @return {number|null} Number.
 */
function idFrom( value ) {
	const id = parseInt( value ?? '', 10 );
	return id > 0 ? id : null;
}

/**
 * Catalogue page. Products (default): list, `view=new`, `view=edit&id=…`. `tab=categories`. `tab=attributes`, with
 * `attribute=…` for one attribute and its values.
 *
 * @return {Element} Element.
 */
export default function Catalog() {
	const route = useRoute();

	if ( route.tab === 'categories' ) {
		return <CategoriesScreen />;
	}

	if ( route.tab === 'attributes' ) {
		const attribute = idFrom( route.attribute );
		return attribute ? (
			<AttributeDetail key={ attribute } id={ attribute } />
		) : (
			<AttributeList />
		);
	}

	if ( route.view === 'new' ) {
		return <ProductEditor key="new" id={ null } />;
	}

	const id = idFrom( route.id );
	if ( route.view === 'edit' && id ) {
		return <ProductEditor key={ id } id={ id } />;
	}

	return <ProductList route={ route } />;
}
