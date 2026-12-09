/**
 * WordPress dependencies
 */
import { CheckboxControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { categoryTree } from '../../catalog/categories';
import LoadingState from '../../components/loading-state';

/**
 * Categories of a product, as a tree of checkboxes.
 *
 * @param {Object}                  props
 * @param {Object[]}                props.categories Every category.
 * @param {boolean}                 props.isLoading  Whether the categories load.
 * @param {number[]}                props.value      Chosen category IDs.
 * @param {(ids: number[]) => void} props.onChange   Receives the new value.
 * @param {boolean}                 [props.disabled] Whether the field is read-only.
 * @return {Element} Element.
 */
export default function CategoryPicker( {
	categories,
	isLoading,
	value,
	onChange,
	disabled = false,
} ) {
	if ( isLoading ) {
		return <LoadingState />;
	}

	if ( categories.length === 0 ) {
		return (
			<p className="description">
				{ __( 'No categories yet.', 'mada-commerce' ) }
			</p>
		);
	}

	return (
		<div
			className="madacommerce-category-picker"
			role="group"
			aria-label={ __( 'Categories', 'mada-commerce' ) }
		>
			{ categoryTree( categories ).map( ( { category, depth } ) => (
				<div
					key={ category.id }
					style={ { paddingInlineStart: depth * 16 } }
				>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ category.name }
						checked={ value.includes( category.id ) }
						disabled={ disabled }
						onChange={ ( checked ) =>
							onChange(
								checked
									? [ ...value, category.id ]
									: value.filter(
											( id ) => id !== category.id
										)
							)
						}
					/>
				</div>
			) ) }
		</div>
	);
}
