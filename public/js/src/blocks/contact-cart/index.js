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
 * Placeholder in the editor: the selection only exists in the buyer's browser.
 *
 * @return {Element} Element.
 */
function Edit() {
	const blockProps = useBlockProps( {
		className: 'madacommerce-contact-cart',
	} );

	return (
		<div { ...blockProps }>
			<p>
				<strong>{ __( 'Contact cart', 'mada-commerce' ) }</strong>
			</p>
			<p>
				{ __(
					'Buyers see their selection here, and send it to the shop.',
					'mada-commerce'
				) }
			</p>
		</div>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
