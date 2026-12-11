/**
 * WordPress dependencies
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	RadioControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../../api/client';
import { useApi } from '../../api/use-api';
import { useCategories } from '../../catalog/categories';
import { GalleryField, ImageField } from '../../catalog/image-fields';
import { compatibilityReason, typeLabel } from '../../catalog/labels';
import ApiErrorNotice from '../../components/api-error-notice';
import ConfirmDialog from '../../components/confirm-dialog';
import FieldError from '../../components/field-error';
import Link from '../../components/link';
import LoadingState from '../../components/loading-state';
import Screen from '../../components/screen';
import { useUnsavedChangesGuard } from '../../components/use-unsaved-changes-guard';
import { setFlash, takeFlash } from '../../flash';
import { formatPrice, normalizePrice } from '../../format';
import { navigate } from '../../router';
import AttributesEditor, {
	attributesPayload,
	toAttributeRows,
} from './attributes-editor';
import CategoryPicker from './category-picker';
import VariationsPanel from './variations-panel';

/**
 * Fields of the form, as sent to the API.
 */
const FIELDS = [
	'name',
	'status',
	'price_type',
	'regular_price',
	'sku',
	'short_description',
	'description',
	'category_ids',
	'image_id',
	'gallery_ids',
	'attributes',
];

export const NEW_PRODUCT = {
	type: 'simple',
	name: '',
	status: 'publish',
	price_type: 'fixed',
	regular_price: '',
	sku: '',
	short_description: '',
	description: '',
	category_ids: [],
	image_id: null,
	gallery_ids: [],
	attributes: [],
	compatibility: { is_compatible: true, reasons: [] },
};

/**
 * Form values of a product.
 *
 * @param {Object} product Product.
 * @return {Object} Values.
 */
function toForm( product ) {
	return {
		name: product.name,
		status: product.status,
		price_type: product.price_type ?? 'fixed',
		regular_price: product.regular_price ?? '',
		sku: product.sku,
		short_description: product.short_description,
		description: product.description,
		category_ids: product.category_ids,
		image_id: product.image_id,
		gallery_ids: product.gallery_ids,
		attributes: toAttributeRows( product.attributes ),
	};
}

/**
 * Request body: every field for a new product, only the changed ones otherwise. Prices are left out for variable
 * products, whose variations carry them, and the fixed price is not sent for a product on request.
 *
 * @param {Object}      form    Form values.
 * @param {Object|null} initial Values when the product was loaded, or null for a new product.
 * @param {string}      type    Product type.
 * @return {Object} Body.
 */
export function productPayload( form, initial, type ) {
	const values = {
		...form,
		regular_price: normalizePrice( form.regular_price ),
		attributes: attributesPayload( form.attributes ),
	};
	const before = initial && {
		...initial,
		attributes: attributesPayload( initial.attributes ),
	};
	const fields = FIELDS.filter( ( field ) => {
		if (
			type === 'variable' &&
			[ 'price_type', 'regular_price' ].includes( field )
		) {
			return false;
		}
		if ( field === 'regular_price' && values.price_type !== 'fixed' ) {
			return false;
		}
		return (
			before === null ||
			JSON.stringify( values[ field ] ) !==
				JSON.stringify( before[ field ] )
		);
	} );

	// A new price needs its mode, which the server checks together.
	if (
		fields.includes( 'regular_price' ) &&
		! fields.includes( 'price_type' )
	) {
		fields.push( 'price_type' );
	}

	const body = Object.fromEntries(
		fields.map( ( field ) => [ field, values[ field ] ] )
	);
	if ( initial === null ) {
		body.type = type;
		// A new variable product has no variation yet: without a status, the server keeps it as a draft and
		// publishes it with its first valid variation. A draft chosen on purpose is sent.
		if ( type === 'variable' && body.status === 'publish' ) {
			delete body.status;
		}
	}

	return body;
}

/**
 * Help of the visibility switch while it is on.
 *
 * @param {boolean} isNew Whether the product is not created yet.
 * @param {string}  type  Product type.
 * @return {string} Help.
 */
function publishHelp( isNew, type ) {
	if ( isNew && type === 'variable' ) {
		return __(
			'Visitors will see this product once it has a valid variation.',
			'mada-commerce'
		);
	}

	return __( 'Visitors can see this product.', 'mada-commerce' );
}

/**
 * Creates or edits a product.
 *
 * @param {Object}      props
 * @param {number|null} props.id Product ID, or null for a new product.
 * @return {Element} Element.
 */
export default function ProductEditor( { id } ) {
	const isNew = id === null;
	const loaded = useApi( isNew ? null : `/products/${ id }` );
	const categories = useCategories();

	const [ product, setProduct ] = useState( isNew ? NEW_PRODUCT : null );
	const [ newType, setNewType ] = useState( 'simple' );
	const [ etag, setEtag ] = useState( null );
	const [ initial, setInitial ] = useState( isNew ? null : undefined );
	const [ form, setForm ] = useState( toForm( NEW_PRODUCT ) );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ flash ] = useState( takeFlash );
	const [ notice, setNotice ] = useState( flash );
	const [ isDeleting, setIsDeleting ] = useState( false );
	const [ deleteError, setDeleteError ] = useState( null );
	const [ confirmingDelete, setConfirmingDelete ] = useState( false );

	// Each read of the product, including a reload after a conflict, starts again from the stored values.
	useEffect( () => {
		if ( loaded.data ) {
			setProduct( loaded.data );
			setEtag( loaded.etag );
			setInitial( toForm( loaded.data ) );
			setForm( toForm( loaded.data ) );
			setError( null );
		}
	}, [ loaded.data, loaded.etag ] );

	const payload = useMemo(
		() =>
			product
				? productPayload(
						form,
						initial ?? null,
						isNew ? newType : product.type
					)
				: {},
		[ form, initial, product, isNew, newType ]
	);
	const isDirty = isNew
		? JSON.stringify( form ) !== JSON.stringify( toForm( NEW_PRODUCT ) )
		: Object.keys( payload ).length > 0;
	useUnsavedChangesGuard(
		isDirty && ! isSaving,
		__(
			'The changes to this product are not saved. Leave anyway?',
			'mada-commerce'
		)
	);

	if ( ! isNew && ! product ) {
		return (
			<Screen title={ __( 'Edit product', 'mada-commerce' ) }>
				<ApiErrorNotice
					error={ loaded.error }
					onRetry={ loaded.reload }
				/>
				{ loaded.isLoading && <LoadingState /> }
				{ loaded.error && (
					<Link to={ {} }>
						{ __( 'Back to the products', 'mada-commerce' ) }
					</Link>
				) }
			</Screen>
		);
	}

	const productType = isNew ? newType : product.type;
	const isVariable = productType === 'variable';
	const attributesChanged = 'attributes' in payload;
	const isReadOnly = ! product.compatibility.is_compatible;
	const fieldErrors =
		error?.code === 'validation_error' ? error.fieldErrors : {};
	const change = ( field ) => ( value ) =>
		setForm( ( previous ) => ( { ...previous, [ field ]: value } ) );
	const describedBy = ( field ) =>
		fieldErrors[ field ] ? `madacommerce-error-${ field }` : undefined;
	const price = normalizePrice( form.regular_price );

	const save = async ( event ) => {
		event.preventDefault();
		// Dialogs inside the form (variations) are rendered elsewhere in the page, but React still passes their
		// submit events up to this form.
		if ( event.target !== event.currentTarget ) {
			return;
		}
		setIsSaving( true );
		setError( null );
		setNotice( null );

		try {
			if ( isNew ) {
				const response = await request( '/products', {
					method: 'POST',
					data: payload,
				} );
				setFlash( __( 'Product created.', 'mada-commerce' ) );
				navigate(
					{ view: 'edit', id: response.data.id },
					{ replace: true, force: true }
				);
				return;
			}

			const response = await request( `/products/${ id }`, {
				method: 'PATCH',
				data: payload,
				etag,
			} );
			setProduct( response.data );
			setEtag( response.etag );
			setInitial( toForm( response.data ) );
			setForm( toForm( response.data ) );
			setNotice( __( 'Product saved.', 'mada-commerce' ) );
		} catch ( failure ) {
			setError( failure );
		} finally {
			setIsSaving( false );
		}
	};

	const remove = async () => {
		setIsDeleting( true );
		setDeleteError( null );
		try {
			await request( `/products/${ id }`, { method: 'DELETE', etag } );
			setFlash(
				sprintf(
					/* translators: %s: product name. */
					__( '“%s” was moved to the trash.', 'mada-commerce' ),
					product.name
				)
			);
			navigate( {}, { force: true } );
		} catch ( failure ) {
			setDeleteError( failure );
			setIsDeleting( false );
		}
	};

	const otherErrors = Object.entries( fieldErrors ).filter(
		( [ field ] ) => ! FIELDS.includes( field )
	);

	return (
		<Screen
			title={
				isNew
					? __( 'Add a product', 'mada-commerce' )
					: __( 'Edit product', 'mada-commerce' )
			}
			actions={
				<Link to={ {} }>
					{ __( '← All products', 'mada-commerce' ) }
				</Link>
			}
		>
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( null ) }>
					{ notice }
				</Notice>
			) }
			<ApiErrorNotice error={ error } onReload={ loaded.reload } />
			{ otherErrors.map( ( [ field, messages ] ) => (
				<FieldError
					key={ field }
					id={ `madacommerce-error-${ field }` }
					messages={ messages }
				/>
			) ) }

			{ isReadOnly && (
				<Notice status="warning" isDismissible={ false }>
					<p>
						{ __(
							'This product was changed in WooCommerce in a way MadaCommerce does not support, so it cannot be edited here. Fix it in WooCommerce, or delete it.',
							'mada-commerce'
						) }
					</p>
					<ul className="madacommerce-reasons">
						{ product.compatibility.reasons.map( ( reason ) => (
							<li key={ reason }>
								{ compatibilityReason( reason ) }
							</li>
						) ) }
					</ul>
				</Notice>
			) }

			<form className="madacommerce-editor" onSubmit={ save } noValidate>
				<div className="madacommerce-editor__main">
					<Card>
						<CardBody>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __( 'Name', 'mada-commerce' ) }
								value={ form.name }
								onChange={ change( 'name' ) }
								disabled={ isReadOnly }
								required
								aria-describedby={ describedBy( 'name' ) }
							/>
							<FieldError
								id="madacommerce-error-name"
								messages={ fieldErrors.name }
							/>

							<TextareaControl
								__nextHasNoMarginBottom
								label={ __(
									'Short description',
									'mada-commerce'
								) }
								help={ __(
									'Shown next to the price on the product page.',
									'mada-commerce'
								) }
								rows={ 3 }
								value={ form.short_description }
								onChange={ change( 'short_description' ) }
								disabled={ isReadOnly }
								aria-describedby={ describedBy(
									'short_description'
								) }
							/>
							<FieldError
								id="madacommerce-error-short_description"
								messages={ fieldErrors.short_description }
							/>

							<TextareaControl
								__nextHasNoMarginBottom
								label={ __( 'Description', 'mada-commerce' ) }
								rows={ 8 }
								value={ form.description }
								onChange={ change( 'description' ) }
								disabled={ isReadOnly }
								aria-describedby={ describedBy(
									'description'
								) }
							/>
							<FieldError
								id="madacommerce-error-description"
								messages={ fieldErrors.description }
							/>
						</CardBody>
					</Card>

					<Card>
						<CardHeader>
							<h2>{ __( 'Price', 'mada-commerce' ) }</h2>
						</CardHeader>
						<CardBody>
							{ isVariable ? (
								<p>
									{ isNew
										? __(
												'Each variation of this product has its own price. Choose the attributes below, create the product, then add its variations.',
												'mada-commerce'
											)
										: __(
												'Each variation of this product has its own price: see the variations below.',
												'mada-commerce'
											) }
								</p>
							) : (
								<>
									<RadioControl
										label={ __(
											'Price mode',
											'mada-commerce'
										) }
										hideLabelFromVision
										selected={ form.price_type }
										options={ [
											{
												label: __(
													'Fixed price',
													'mada-commerce'
												),
												value: 'fixed',
											},
											{
												label: __(
													'Price on request: no price is shown, buyers ask for it',
													'mada-commerce'
												),
												value: 'on_request',
											},
										] }
										onChange={ change( 'price_type' ) }
										disabled={ isReadOnly }
									/>
									<FieldError
										id="madacommerce-error-price_type"
										messages={ fieldErrors.price_type }
									/>

									{ form.price_type === 'fixed' && (
										<>
											<TextControl
												__next40pxDefaultSize
												__nextHasNoMarginBottom
												label={ __(
													'Price in ariary',
													'mada-commerce'
												) }
												inputMode="numeric"
												value={ form.regular_price }
												onChange={ change(
													'regular_price'
												) }
												disabled={ isReadOnly }
												help={
													/^\d+$/.test( price ) &&
													Number( price ) > 0
														? sprintf(
																/* translators: %s: formatted price, such as 35 000 Ar. */
																__(
																	'Shown as %s.',
																	'mada-commerce'
																),
																formatPrice(
																	price
																)
															)
														: __(
																'A whole number, without decimals.',
																'mada-commerce'
															)
												}
												aria-describedby={ describedBy(
													'regular_price'
												) }
											/>
											<FieldError
												id="madacommerce-error-regular_price"
												messages={
													fieldErrors.regular_price
												}
											/>
										</>
									) }
								</>
							) }
						</CardBody>
					</Card>

					<Card>
						<CardHeader>
							<h2>{ __( 'Reference', 'mada-commerce' ) }</h2>
						</CardHeader>
						<CardBody>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Reference (SKU)',
									'mada-commerce'
								) }
								help={ __(
									'Optional. Must be unique in the shop.',
									'mada-commerce'
								) }
								value={ form.sku }
								onChange={ change( 'sku' ) }
								disabled={ isReadOnly }
								aria-describedby={ describedBy( 'sku' ) }
							/>
							<FieldError
								id="madacommerce-error-sku"
								messages={ fieldErrors.sku }
							/>
						</CardBody>
					</Card>

					<AttributesEditor
						value={ form.attributes }
						onChange={ change( 'attributes' ) }
						type={ productType }
						disabled={ isReadOnly }
						errors={ fieldErrors.attributes }
					/>

					{ ! isNew && isVariable && (
						<VariationsPanel
							product={ product }
							attributesChanged={ attributesChanged }
							disabled={ isReadOnly }
							onChanged={ () => {
								// The product's compatibility depends on its variations. Unsaved changes are kept.
								if ( ! isDirty ) {
									loaded.reload();
								}
							} }
						/>
					) }
				</div>

				<div className="madacommerce-editor__side">
					<Card>
						<CardHeader>
							<h2>{ __( 'Publication', 'mada-commerce' ) }</h2>
						</CardHeader>
						<CardBody>
							{ isNew ? (
								<RadioControl
									label={ __(
										'Type of product',
										'mada-commerce'
									) }
									selected={ newType }
									options={ [
										{
											label: typeLabel( 'simple' ),
											value: 'simple',
										},
										{
											label: __(
												'Variable product: several versions, such as sizes or colours, each with its own price',
												'mada-commerce'
											),
											value: 'variable',
										},
									] }
									onChange={ setNewType }
									help={ __(
										'The type cannot change after creation.',
										'mada-commerce'
									) }
								/>
							) : (
								<p>{ typeLabel( product.type ) }</p>
							) }
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Visible in the shop',
									'mada-commerce'
								) }
								help={
									form.status === 'publish'
										? publishHelp( isNew, productType )
										: __(
												'Draft: only shop members can see it.',
												'mada-commerce'
											)
								}
								checked={ form.status === 'publish' }
								onChange={ ( visible ) =>
									change( 'status' )(
										visible ? 'publish' : 'draft'
									)
								}
								disabled={ isReadOnly }
							/>
							<FieldError
								id="madacommerce-error-status"
								messages={ fieldErrors.status }
							/>
							{ ! isNew && product.status === 'publish' && (
								<p>
									<a
										href={ product.permalink }
										target="_blank"
										rel="noreferrer"
									>
										{ __(
											'View in the shop',
											'mada-commerce'
										) }
									</a>
								</p>
							) }
							<div className="madacommerce-editor__buttons">
								{ ! isReadOnly && (
									<Button
										variant="primary"
										type="submit"
										isBusy={ isSaving }
										disabled={ isSaving || ! isDirty }
										__next40pxDefaultSize
									>
										{ isNew
											? __(
													'Create the product',
													'mada-commerce'
												)
											: __( 'Save', 'mada-commerce' ) }
									</Button>
								) }
								{ ! isNew && (
									<Button
										variant="tertiary"
										isDestructive
										onClick={ () => {
											setDeleteError( null );
											setConfirmingDelete( true );
										} }
									>
										{ __( 'Delete', 'mada-commerce' ) }
									</Button>
								) }
							</div>
						</CardBody>
					</Card>

					<Card>
						<CardHeader>
							<h2>{ __( 'Categories', 'mada-commerce' ) }</h2>
						</CardHeader>
						<CardBody>
							<ApiErrorNotice
								error={ categories.error }
								onRetry={ categories.reload }
							/>
							<CategoryPicker
								categories={ categories.categories }
								isLoading={ categories.isLoading }
								value={ form.category_ids }
								onChange={ change( 'category_ids' ) }
								disabled={ isReadOnly }
							/>
							<FieldError
								id="madacommerce-error-category_ids"
								messages={ fieldErrors.category_ids }
							/>
							<p className="description">
								{ __(
									'Without a category, WooCommerce puts the product in the default category of the shop.',
									'mada-commerce'
								) }
							</p>
						</CardBody>
					</Card>

					<Card>
						<CardHeader>
							<h2>{ __( 'Product image', 'mada-commerce' ) }</h2>
						</CardHeader>
						<CardBody>
							<ImageField
								value={ form.image_id }
								onChange={ change( 'image_id' ) }
								disabled={ isReadOnly }
							/>
							<FieldError
								id="madacommerce-error-image_id"
								messages={ fieldErrors.image_id }
							/>
						</CardBody>
					</Card>

					<Card>
						<CardHeader>
							<h2>{ __( 'Gallery', 'mada-commerce' ) }</h2>
						</CardHeader>
						<CardBody>
							<GalleryField
								value={ form.gallery_ids }
								onChange={ change( 'gallery_ids' ) }
								disabled={ isReadOnly }
							/>
							<FieldError
								id="madacommerce-error-gallery_ids"
								messages={ fieldErrors.gallery_ids }
							/>
						</CardBody>
					</Card>
				</div>
			</form>

			{ confirmingDelete && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: product name. */
						__( 'Delete “%s”?', 'mada-commerce' ),
						product.name
					) }
					message={ __(
						'The product is moved to the trash and disappears from the shop. A site administrator can restore it from WooCommerce.',
						'mada-commerce'
					) }
					confirmLabel={ __( 'Delete', 'mada-commerce' ) }
					isBusy={ isDeleting }
					error={ deleteError }
					onConfirm={ remove }
					onCancel={ () => setConfirmingDelete( false ) }
				/>
			) }
		</Screen>
	);
}
