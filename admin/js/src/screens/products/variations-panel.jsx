/**
 * WordPress dependencies
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Flex,
	Modal,
	Notice,
	RadioControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../../api/client';
import { deleteResource, useAllPages } from '../../api/use-all-pages';
import { ImageField, Thumbnail } from '../../catalog/image-fields';
import { compatibilityReason, productPrice } from '../../catalog/labels';
import { useMedia } from '../../catalog/media';
import { useTerms } from '../../catalog/terms';
import ApiErrorNotice from '../../components/api-error-notice';
import ConfirmDialog from '../../components/confirm-dialog';
import FieldError from '../../components/field-error';
import LoadingState from '../../components/loading-state';
import { useForm } from '../../components/use-form';
import { formatPrice, normalizePrice } from '../../format';

/**
 * Value of a variation for one attribute of the parent: a term ID or an option, '' for any value.
 *
 * @param {Object} variation Variation.
 * @param {Object} attribute Attribute of the parent.
 * @return {string} Value.
 */
function selectedValue( variation, attribute ) {
	const found = variation.attributes.find( ( item ) =>
		attribute.attribute_id
			? item.attribute_id === attribute.attribute_id
			: item.name === attribute.name
	);
	if ( ! found ) {
		return '';
	}
	const value = attribute.attribute_id ? found.term_id : found.option;

	return value === null || value === undefined ? '' : String( value );
}

/**
 * Describes a variation, such as "Colour: Red · Size: any".
 *
 * @param {Object}                   variation  Variation.
 * @param {Object[]}                 attributes Variation attributes of the parent.
 * @param {Object<number, Object[]>} terms      Values of the global attributes.
 * @return {string} Description.
 */
export function variationLabel( variation, attributes, terms ) {
	return attributes
		.map( ( attribute ) => {
			const value = selectedValue( variation, attribute );
			let label;
			if ( value === '' ) {
				label = __( 'any', 'mada-commerce' );
			} else if ( attribute.attribute_id ) {
				label =
					( terms[ attribute.attribute_id ] ?? [] ).find(
						( term ) => String( term.id ) === value
					)?.name ?? '…';
			} else {
				label = value;
			}
			return sprintf(
				/* translators: 1: attribute name, 2: value. */
				__( '%1$s: %2$s', 'mada-commerce' ),
				attribute.name,
				label
			);
		} )
		.join( ' · ' );
}

/**
 * Form values of a variation.
 *
 * @param {Object}   variation  Variation, or null for a new one.
 * @param {Object[]} attributes Variation attributes of the parent.
 * @return {Object} Values.
 */
function toVariationForm( variation, attributes ) {
	return {
		values: Object.fromEntries(
			attributes.map( ( attribute, index ) => [
				index,
				variation ? selectedValue( variation, attribute ) : '',
			] )
		),
		price_type: variation?.price_type ?? 'fixed',
		regular_price: variation?.regular_price ?? '',
		sku: variation?.sku ?? '',
		image_id: variation?.image_id ?? null,
	};
}

/**
 * Request body of a variation: every field for a new one, the changed ones otherwise.
 *
 * @param {Object}      values     Form values.
 * @param {Object|null} changed    Changed values, or null for a new variation.
 * @param {Object[]}    attributes Variation attributes of the parent.
 * @return {Object} Body.
 */
export function variationPayload( values, changed, attributes ) {
	const source = changed ?? values;
	const body = {};

	if ( 'values' in source ) {
		body.attributes = attributes.map( ( attribute, index ) => {
			const value = values.values[ index ];
			return attribute.attribute_id
				? {
						attribute_id: attribute.attribute_id,
						term_id: value === '' ? null : Number( value ),
					}
				: { name: attribute.name, option: value === '' ? null : value };
		} );
	}
	if ( 'price_type' in source || 'regular_price' in source ) {
		body.price_type = values.price_type;
		if ( values.price_type === 'fixed' ) {
			body.regular_price = normalizePrice( values.regular_price );
		}
	}
	[ 'sku', 'image_id' ].forEach( ( field ) => {
		if ( field in source ) {
			body[ field ] = values[ field ];
		}
	} );

	return body;
}

/**
 * Creates or edits a variation, in a dialog.
 *
 * @param {Object}                    props
 * @param {string}                    props.basePath   Route of the variations.
 * @param {number|null}               props.id         Variation ID, or null for a new one.
 * @param {Object[]}                  props.attributes Variation attributes of the parent.
 * @param {Object<number, Object[]>}  props.terms      Values of the global attributes.
 * @param {(message: string) => void} props.onSaved    Receives a success message.
 * @param {() => void}                props.onClose    Closes the dialog.
 * @return {Element} Element.
 */
function VariationForm( {
	basePath,
	id,
	attributes,
	terms,
	onSaved,
	onClose,
} ) {
	const form = useForm( toVariationForm( null, attributes ) );
	const [ etag, setEtag ] = useState( null );
	const [ isLoading, setIsLoading ] = useState( id !== null );
	const [ loadError, setLoadError ] = useState( null );
	const { values, fieldErrors } = form;

	useEffect( () => {
		if ( id === null ) {
			return;
		}
		request( `${ basePath }/${ id }` ).then(
			( response ) => {
				form.reset( toVariationForm( response.data, attributes ) );
				setEtag( response.etag );
				setIsLoading( false );
			},
			( failure ) => {
				setLoadError( failure );
				setIsLoading( false );
			}
		);
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Loaded once per opened variation.
	}, [ id ] );

	const price = normalizePrice( values.regular_price );

	const save = async ( event ) => {
		event.preventDefault();
		// The dialog sits inside the product form in the React tree: its submit must not save the product.
		event.stopPropagation();
		const succeeded = await form.submit( () =>
			id === null
				? request( basePath, {
						method: 'POST',
						data: variationPayload( values, null, attributes ),
					} )
				: request( `${ basePath }/${ id }`, {
						method: 'PATCH',
						data: variationPayload(
							values,
							form.changed,
							attributes
						),
						etag,
					} )
		);
		if ( succeeded ) {
			onSaved(
				id === null
					? __( 'Variation added.', 'mada-commerce' )
					: __( 'Variation saved.', 'mada-commerce' )
			);
		}
	};

	return (
		<Modal
			title={
				id === null
					? __( 'Add a variation', 'mada-commerce' )
					: __( 'Edit the variation', 'mada-commerce' )
			}
			onRequestClose={ onClose }
		>
			<ApiErrorNotice error={ loadError } />
			{ isLoading && <LoadingState /> }
			{ ! isLoading && ! loadError && (
				<form
					className="madacommerce-modal-form"
					onSubmit={ save }
					noValidate
				>
					<ApiErrorNotice error={ form.error } />
					<FieldError
						id="madacommerce-error-variation-attributes"
						messages={ fieldErrors.attributes }
					/>
					{ attributes.map( ( attribute, index ) => (
						<SelectControl
							key={ attribute.attribute_id ?? attribute.name }
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ attribute.name }
							value={ values.values[ index ] }
							options={ [
								{
									label: sprintf(
										/* translators: %s: attribute name. */
										__( 'Any %s', 'mada-commerce' ),
										attribute.name
									),
									value: '',
								},
								...( attribute.attribute_id
									? ( terms[ attribute.attribute_id ] ?? [] )
											.filter( ( term ) =>
												attribute.term_ids.includes(
													term.id
												)
											)
											.map( ( term ) => ( {
												label: term.name,
												value: String( term.id ),
											} ) )
									: attribute.options.map( ( option ) => ( {
											label: option,
											value: option,
										} ) ) ),
							] }
							onChange={ ( value ) =>
								form.field( 'values' )( {
									...values.values,
									[ index ]: value,
								} )
							}
						/>
					) ) }

					<RadioControl
						label={ __( 'Price mode', 'mada-commerce' ) }
						selected={ values.price_type }
						options={ [
							{
								label: __( 'Fixed price', 'mada-commerce' ),
								value: 'fixed',
							},
							{
								label: __(
									'Price on request',
									'mada-commerce'
								),
								value: 'on_request',
							},
						] }
						onChange={ form.field( 'price_type' ) }
					/>
					<FieldError
						id="madacommerce-error-variation-price_type"
						messages={ fieldErrors.price_type }
					/>
					{ values.price_type === 'fixed' && (
						<>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Price in ariary',
									'mada-commerce'
								) }
								inputMode="numeric"
								value={ values.regular_price }
								onChange={ form.field( 'regular_price' ) }
								help={
									/^\d+$/.test( price ) && Number( price ) > 0
										? sprintf(
												/* translators: %s: formatted price, such as 35 000 Ar. */
												__(
													'Shown as %s.',
													'mada-commerce'
												),
												formatPrice( price )
											)
										: __(
												'A whole number, without decimals.',
												'mada-commerce'
											)
								}
							/>
							<FieldError
								id="madacommerce-error-variation-regular_price"
								messages={ fieldErrors.regular_price }
							/>
						</>
					) }

					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Reference (SKU)', 'mada-commerce' ) }
						value={ values.sku }
						onChange={ form.field( 'sku' ) }
					/>
					<FieldError
						id="madacommerce-error-variation-sku"
						messages={ fieldErrors.sku }
					/>

					<div className="components-base-control">
						<p className="madacommerce-label">
							{ __( 'Image', 'mada-commerce' ) }
						</p>
						<ImageField
							value={ values.image_id }
							onChange={ form.field( 'image_id' ) }
							title={ __( 'Variation image', 'mada-commerce' ) }
						/>
						<FieldError
							id="madacommerce-error-variation-image"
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
								? __( 'Add the variation', 'mada-commerce' )
								: __( 'Save', 'mada-commerce' ) }
						</Button>
					</Flex>
				</form>
			) }
		</Modal>
	);
}

/**
 * Variations of a variable product.
 *
 * @param {Object}     props
 * @param {Object}     props.product           Product as last saved: variations use its saved attributes.
 * @param {boolean}    props.attributesChanged Whether the attributes have unsaved changes.
 * @param {boolean}    props.disabled          Whether the product is read-only.
 * @param {() => void} props.onChanged         Called after a variation changed.
 * @return {Element} Element.
 */
export default function VariationsPanel( {
	product,
	attributesChanged,
	disabled,
	onChanged,
} ) {
	const basePath = `/products/${ product.id }/variations`;
	const variations = useAllPages( basePath );
	const attributes = product.attributes.filter(
		( attribute ) => attribute.variation
	);
	const { terms } = useTerms(
		attributes
			.filter( ( attribute ) => attribute.attribute_id )
			.map( ( attribute ) => attribute.attribute_id )
	);
	const media = useMedia(
		variations.items.map( ( variation ) => variation.image_id )
	);
	const [ editing, setEditing ] = useState( undefined );
	const [ deleting, setDeleting ] = useState( null );
	const [ deleteError, setDeleteError ] = useState( null );
	const [ isDeleting, setIsDeleting ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const changed = ( message ) => {
		setNotice( message );
		variations.reload();
		onChanged();
	};

	const confirmDelete = async () => {
		setIsDeleting( true );
		setDeleteError( null );
		try {
			await deleteResource( `${ basePath }/${ deleting.id }` );
			setDeleting( null );
			changed( __( 'Variation deleted.', 'mada-commerce' ) );
		} catch ( failure ) {
			setDeleteError( failure );
		} finally {
			setIsDeleting( false );
		}
	};

	return (
		<Card>
			<CardHeader>
				<h2>{ __( 'Variations', 'mada-commerce' ) }</h2>
				{ ! disabled && attributes.length > 0 && (
					<Button
						variant="secondary"
						size="compact"
						onClick={ () => setEditing( null ) }
					>
						{ __( 'Add a variation', 'mada-commerce' ) }
					</Button>
				) }
			</CardHeader>
			<CardBody>
				{ notice && (
					<Notice
						status="success"
						onRemove={ () => setNotice( null ) }
					>
						{ notice }
					</Notice>
				) }
				{ attributesChanged && (
					<Notice status="info" isDismissible={ false }>
						{ __(
							'Save the product to use the changed attributes in its variations.',
							'mada-commerce'
						) }
					</Notice>
				) }
				{ attributes.length === 0 && (
					<p>
						{ __(
							'Mark at least one attribute as used for variations, then save the product, to add variations.',
							'mada-commerce'
						) }
					</p>
				) }
				<ApiErrorNotice
					error={ variations.error }
					onRetry={ variations.reload }
				/>
				{ variations.isLoading && variations.items.length === 0 && (
					<LoadingState />
				) }
				{ ! variations.isLoading &&
					variations.items.length === 0 &&
					attributes.length > 0 && (
						<p>
							{ __(
								'No variations yet. A variable product needs at least one valid variation to be visible in the shop.',
								'mada-commerce'
							) }
						</p>
					) }

				{ variations.items.length > 0 && (
					<table className="wp-list-table widefat striped madacommerce-variations">
						<thead>
							<tr>
								<th scope="col" className="column-image">
									<span className="screen-reader-text">
										{ __( 'Image', 'mada-commerce' ) }
									</span>
								</th>
								<th scope="col">
									{ __( 'Variation', 'mada-commerce' ) }
								</th>
								<th scope="col">
									{ __( 'Price', 'mada-commerce' ) }
								</th>
								<th scope="col">
									{ __( 'Reference', 'mada-commerce' ) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ variations.items.map( ( variation ) => (
								<tr key={ variation.id }>
									<td className="column-image">
										{ variation.image_id ? (
											<Thumbnail
												id={ variation.image_id }
												media={
													media[ variation.image_id ]
												}
											/>
										) : (
											<span className="madacommerce-thumbnail is-empty" />
										) }
									</td>
									<td>
										<strong>
											{ variationLabel(
												variation,
												attributes,
												terms
											) }
										</strong>
										{ ! variation.is_valid && (
											<ul className="madacommerce-reasons">
												{ variation.reasons.map(
													( reason ) => (
														<li key={ reason }>
															{ compatibilityReason(
																reason
															) }
														</li>
													)
												) }
											</ul>
										) }
										{ ! disabled && (
											<div className="row-actions visible">
												<Button
													variant="link"
													onClick={ () =>
														setEditing(
															variation.id
														)
													}
												>
													{ __(
														'Edit',
														'mada-commerce'
													) }
												</Button>
												{ ' | ' }
												<Button
													variant="link"
													isDestructive
													onClick={ () => {
														setDeleteError( null );
														setDeleting(
															variation
														);
													} }
												>
													{ __(
														'Delete',
														'mada-commerce'
													) }
												</Button>
											</div>
										) }
									</td>
									<td>
										{ productPrice( {
											...variation,
											type: 'simple',
										} ) }
									</td>
									<td>{ variation.sku }</td>
								</tr>
							) ) }
						</tbody>
					</table>
				) }
			</CardBody>

			{ editing !== undefined && (
				<VariationForm
					basePath={ basePath }
					id={ editing }
					attributes={ attributes }
					terms={ terms }
					onSaved={ ( message ) => {
						setEditing( undefined );
						changed( message );
					} }
					onClose={ () => setEditing( undefined ) }
				/>
			) }

			{ deleting && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: variation description, such as "Colour: Red". */
						__( 'Delete the variation “%s”?', 'mada-commerce' ),
						variationLabel( deleting, attributes, terms )
					) }
					message={ __(
						'Deleting a variation is permanent.',
						'mada-commerce'
					) }
					confirmLabel={ __( 'Delete', 'mada-commerce' ) }
					isBusy={ isDeleting }
					error={ deleteError }
					onConfirm={ confirmDelete }
					onCancel={ () => setDeleting( null ) }
				/>
			) }
		</Card>
	);
}
