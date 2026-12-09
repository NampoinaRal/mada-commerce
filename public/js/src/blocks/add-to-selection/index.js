/**
 * WordPress dependencies
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import metadata from './block.json';

/**
 * Preview in the editor. The product comes from the template or the page being shown.
 *
 * @return {Element} Element.
 */
function Edit() {
	const blockProps = useBlockProps( {
		className: 'madacommerce-add-to-selection is-single',
	} );

	return (
		<div { ...blockProps }>
			<span className="madacommerce-add-to-selection__controls">
				<span className="madacommerce-add-to-selection__quantity">
					<label htmlFor="madacommerce-quantity-preview">
						{ __( 'Quantity', 'mada-commerce' ) }
					</label>
					<input
						id="madacommerce-quantity-preview"
						type="number"
						value="1"
						readOnly
					/>
				</span>
				<button
					type="button"
					className="button wp-element-button madacommerce-add-to-selection__button"
					aria-disabled="true"
				>
					{ __( 'Add to my selection', 'mada-commerce' ) }
				</button>
			</span>
		</div>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
