/**
 * WordPress dependencies
 */
import {
	Button,
	Flex,
	Modal,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../../api/client';
import { categoryTree, descendantIds } from '../../catalog/categories';
import { ImageField } from '../../catalog/image-fields';
import ApiErrorNotice from '../../components/api-error-notice';
import FieldError from '../../components/field-error';
import LoadingState from '../../components/loading-state';
import { useForm } from '../../components/use-form';

const EMPTY = { name: '', parent: null, description: '', image_id: null };

/**
 * Creates or edits a category, in a dialog.
 *
 * @param {Object}                     props
 * @param {number|null}                props.id         Category ID, or null for a new one.
 * @param {Object[]}                   props.categories Every category, for the parent.
 * @param {(category: Object) => void} props.onSaved    Receives the saved category.
 * @param {() => void}                 props.onClose    Closes the dialog.
 * @return {Element} Element.
 */
export default function CategoryForm( { id, categories, onSaved, onClose } ) {
	const form = useForm( EMPTY );
	const [ etag, setEtag ] = useState( null );
	const [ loadError, setLoadError ] = useState( null );
	const [ isLoading, setIsLoading ] = useState( id !== null );

	useEffect( () => {
		if ( id === null ) {
			return;
		}
		request( `/categories/${ id }` ).then(
			( response ) => {
				form.reset( {
					name: response.data.name,
					parent: response.data.parent,
					description: response.data.description,
					image_id: response.data.image_id,
				} );
				setEtag( response.etag );
				setIsLoading( false );
			},
			( failure ) => {
				setLoadError( failure );
				setIsLoading( false );
			}
		);
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Loaded once per opened category.
	}, [ id ] );

	const excluded = id === null ? new Set() : descendantIds( categories, id );
	const { values, fieldErrors } = form;

	const save = async ( event ) => {
		event.preventDefault();
		let saved = null;
		const succeeded = await form.submit( async () => {
			const response =
				id === null
					? await request( '/categories', {
							method: 'POST',
							data: values,
						} )
					: await request( `/categories/${ id }`, {
							method: 'PATCH',
							data: form.changed,
							etag,
						} );
			saved = response.data;
		} );
		if ( succeeded ) {
			onSaved( saved );
		}
	};

	return (
		<Modal
			title={
				id === null
					? __( 'Add a category', 'mada-commerce' )
					: __( 'Edit the category', 'mada-commerce' )
			}
			onRequestClose={ onClose }
		>
			<ApiErrorNotice error={ loadError } />
			{ isLoading && <LoadingState /> }
			{ ! isLoading && ! loadError && (
				<form
					onSubmit={ save }
					className="madacommerce-modal-form"
					noValidate
				>
					<ApiErrorNotice error={ form.error } />
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Name', 'mada-commerce' ) }
						value={ values.name }
						onChange={ form.field( 'name' ) }
						aria-describedby={
							fieldErrors.name
								? 'madacommerce-error-category-name'
								: undefined
						}
					/>
					<FieldError
						id="madacommerce-error-category-name"
						messages={ fieldErrors.name }
					/>

					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Parent category', 'mada-commerce' ) }
						value={
							values.parent === null
								? ''
								: String( values.parent )
						}
						options={ [
							{
								label: __(
									'None (top level)',
									'mada-commerce'
								),
								value: '',
							},
							...categoryTree( categories )
								.filter(
									( { category } ) =>
										! excluded.has( category.id )
								)
								.map( ( { category, depth } ) => ( {
									label: '— '.repeat( depth ) + category.name,
									value: String( category.id ),
								} ) ),
						] }
						onChange={ ( value ) =>
							form.field( 'parent' )(
								value === '' ? null : Number( value )
							)
						}
					/>
					<FieldError
						id="madacommerce-error-category-parent"
						messages={ fieldErrors.parent }
					/>

					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Description', 'mada-commerce' ) }
						rows={ 3 }
						value={ values.description }
						onChange={ form.field( 'description' ) }
					/>
					<FieldError
						id="madacommerce-error-category-description"
						messages={ fieldErrors.description }
					/>

					<div className="components-base-control">
						<p className="madacommerce-label">
							{ __( 'Image', 'mada-commerce' ) }
						</p>
						<ImageField
							value={ values.image_id }
							onChange={ form.field( 'image_id' ) }
							title={ __( 'Category image', 'mada-commerce' ) }
						/>
						<FieldError
							id="madacommerce-error-category-image"
							messages={ fieldErrors.image_id }
						/>
					</div>

					<Flex justify="flex-end">
						<Button variant="tertiary" onClick={ onClose }>
							{ __( 'Cancel', 'mada-commerce' ) }
						</Button>
						<Button
							variant="primary"
							type="submit"
							isBusy={ form.isSaving }
							disabled={
								form.isSaving ||
								( id !== null && ! form.isDirty )
							}
						>
							{ id === null
								? __( 'Add the category', 'mada-commerce' )
								: __( 'Save', 'mada-commerce' ) }
						</Button>
					</Flex>
				</form>
			) }
		</Modal>
	);
}
