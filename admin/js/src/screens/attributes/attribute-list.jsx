/**
 * WordPress dependencies
 */
import { Button, Modal, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../../api/client';
import { useAllPages } from '../../api/use-all-pages';
import { orderByLabel } from '../../catalog/attribute-labels';
import ApiErrorNotice from '../../components/api-error-notice';
import Link from '../../components/link';
import LoadingState from '../../components/loading-state';
import Screen from '../../components/screen';
import { useForm } from '../../components/use-form';
import { setFlash, takeFlash } from '../../flash';
import { navigate } from '../../router';
import CatalogTabs from '../catalog-tabs';
import AttributeSettings, { EMPTY_ATTRIBUTE } from './attribute-settings';

/**
 * Global attributes of the shop, shared by every product.
 *
 * @return {Element} Element.
 */
export default function AttributeList() {
	const attributes = useAllPages( '/attributes' );
	const [ isAdding, setIsAdding ] = useState( false );
	// Set by the attribute screen after a deletion.
	const [ notice, setNotice ] = useState( takeFlash );
	const form = useForm( EMPTY_ATTRIBUTE );

	const create = async ( event ) => {
		event.preventDefault();
		let created = null;
		const succeeded = await form.submit( async () => {
			const values = { ...form.values };
			if ( values.slug.trim() === '' ) {
				delete values.slug;
			}
			created = (
				await request( '/attributes', { method: 'POST', data: values } )
			).data;
		} );
		if ( succeeded ) {
			setFlash(
				__( 'Attribute added. Now add its values.', 'mada-commerce' )
			);
			navigate( { tab: 'attributes', attribute: created.id } );
		}
	};

	return (
		<Screen
			title={ __( 'Attributes', 'mada-commerce' ) }
			actions={
				<Button
					variant="secondary"
					className="page-title-action"
					onClick={ () => {
						form.reset( EMPTY_ATTRIBUTE );
						setIsAdding( true );
					} }
				>
					{ __( 'Add an attribute', 'mada-commerce' ) }
				</Button>
			}
		>
			<CatalogTabs current="attributes" />
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( null ) }>
					{ notice }
				</Notice>
			) }
			<p className="description">
				{ __(
					'Attributes such as Colour or Size are shared by all products. Each product chooses its values, and variable products use them to build their variations.',
					'mada-commerce'
				) }
			</p>
			<ApiErrorNotice
				error={ attributes.error }
				onRetry={ attributes.reload }
			/>
			{ attributes.isLoading && <LoadingState /> }

			{ ! attributes.isLoading &&
				attributes.items.length === 0 &&
				! attributes.error && (
					<div className="madacommerce-empty">
						<p>{ __( 'No attributes yet.', 'mada-commerce' ) }</p>
					</div>
				) }

			{ attributes.items.length > 0 && (
				<table className="wp-list-table widefat striped">
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Name', 'mada-commerce' ) }
							</th>
							<th scope="col">
								{ __( 'Identifier', 'mada-commerce' ) }
							</th>
							<th scope="col">
								{ __( 'Order of the values', 'mada-commerce' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ attributes.items.map( ( attribute ) => (
							<tr key={ attribute.id }>
								<td>
									<strong>
										<Link
											className="row-title"
											to={ {
												tab: 'attributes',
												attribute: attribute.id,
											} }
										>
											{ attribute.name }
										</Link>
									</strong>
								</td>
								<td>{ attribute.slug }</td>
								<td>{ orderByLabel( attribute.order_by ) }</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }

			{ isAdding && (
				<Modal
					title={ __( 'Add an attribute', 'mada-commerce' ) }
					onRequestClose={ () => setIsAdding( false ) }
				>
					<ApiErrorNotice error={ form.error } />
					<AttributeSettings
						form={ form }
						isNew
						submitLabel={ __(
							'Add the attribute',
							'mada-commerce'
						) }
						onCancel={ () => setIsAdding( false ) }
						onSubmit={ create }
					/>
				</Modal>
			) }
		</Screen>
	);
}
