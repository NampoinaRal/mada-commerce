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
 * Preview in the editor. The number of articles is only known in the buyer's browser.
 *
 * @return {Element} Element.
 */
function Edit() {
	const blockProps = useBlockProps( {
		className: 'madacommerce-selection-count',
	} );

	return (
		<span { ...blockProps }>
			<span className="madacommerce-selection-count__label">
				{ __( 'My selection', 'mada-commerce' ) }
			</span>
			<span className="madacommerce-selection-count__number">2</span>
		</span>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
