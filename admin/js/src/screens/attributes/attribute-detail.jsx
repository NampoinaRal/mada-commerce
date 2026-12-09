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
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../../api/client';
import { useApi } from '../../api/use-api';
import { deleteResource, useAllPages } from '../../api/use-all-pages';
import { forgetTerms } from '../../catalog/terms';
import ApiErrorNotice from '../../components/api-error-notice';
import ConfirmDialog from '../../components/confirm-dialog';
import FieldError from '../../components/field-error';
import Link from '../../components/link';
import LoadingState from '../../components/loading-state';
import Screen from '../../components/screen';
import { useForm } from '../../components/use-form';
import { setFlash, takeFlash } from '../../flash';
import { navigate } from '../../router';
import AttributeSettings, { EMPTY_ATTRIBUTE } from './attribute-settings';

const EMPTY_TERM = { name: '', description: '' };

/**
 * Edits a value of an attribute, in a dialog.
 *
 * @param {Object}                 props
 * @param {string}                 props.path    Route of the value.
 * @param {(term: Object) => void} props.onSaved Receives the saved value.
 * @param {() => void}             props.onClose Closes the dialog.
 * @return {Element} Element.
 */
function TermForm( { path, onSaved, onClose } ) {
	const loaded = useApi( path );
	const form = useForm( EMPTY_TERM );

	useEffect( () => {
		if ( loaded.data ) {
			form.reset( {
				name: loaded.data.name,
				description: loaded.data.description,
			} );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Reset when the value is read.
	}, [ loaded.data ] );

	const save = async ( event ) => {
		event.preventDefault();
		let saved = null;
		const succeeded = await form.submit( async () => {
			saved = (
				await request( path, {
					method: 'PATCH',
					data: form.changed,
					etag: loaded.etag,
				} )
			).data;
		} );
		if ( succeeded ) {
			onSaved( saved );
		}
	};

	return (
		<Modal
			title={ __( 'Edit the value', 'mada-commerce' ) }
			onRequestClose={ onClose }
		>
			<ApiErrorNotice error={ loaded.error } />
			{ loaded.isLoading && <LoadingState /> }
			{ loaded.data && (
				<form
					className="madacommerce-modal-form"
					onSubmit={ save }
					noValidate
				>
					<ApiErrorNotice
						error={ form.error }
						onReload={ loaded.reload }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Value', 'mada-commerce' ) }
						value={ form.values.name }
						onChange={ form.field( 'name' ) }
					/>
					<FieldError
						id="madacommerce-error-term-name"
						messages={ form.fieldErrors.name }
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Description', 'mada-commerce' ) }
						rows={ 3 }
						value={ form.values.description }
						onChange={ form.field( 'description' ) }
					/>
					<p className="description">
						{ __(
							'Renaming a value does not change its identifier, so existing variations keep it.',
							'mada-commerce'
						) }
					</p>
					<Flex justify="flex-end">
						<Button variant="tertiary" onClick={ onClose }>
							{ __( 'Cancel', 'mada-commerce' ) }
						</Button>
						<Button
							variant="primary"
							type="submit"
							isBusy={ form.isSaving }
							disabled={ form.isSaving || ! form.isDirty }
						>
							{ __( 'Save', 'mada-commerce' ) }
						</Button>
					</Flex>
				</form>
			) }
		</Modal>
	);
}

/**
 * Settings and values of a global attribute.
 *
 * @param {Object} props
 * @param {number} props.id Attribute ID.
 * @return {Element} Element.
 */
export default function AttributeDetail( { id } ) {
	const path = `/attributes/${ id }`;
	const loaded = useApi( path );
	const terms = useAllPages( `${ path }/terms` );
	const settings = useForm( EMPTY_ATTRIBUTE );
	const newTerm = useForm( EMPTY_TERM );
	const [ etag, setEtag ] = useState( null );
	const [ flash ] = useState( takeFlash );
	const [ notice, setNotice ] = useState( flash );
	const [ editingTerm, setEditingTerm ] = useState( null );
	const [ deleting, setDeleting ] = useState( null );
	const [ deleteError, setDeleteError ] = useState( null );
	const [ isDeleting, setIsDeleting ] = useState( false );

	useEffect( () => {
		if ( loaded.data ) {
			const {
				name,
				slug,
				order_by: orderBy,
				has_archives: hasArchives,
			} = loaded.data;
			settings.reset( {
				name,
				slug,
				order_by: orderBy,
				has_archives: hasArchives,
			} );
			setEtag( loaded.etag );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Reset when the attribute is read.
	}, [ loaded.data, loaded.etag ] );

	const termsChanged = ( message ) => {
		forgetTerms( id );
		terms.reload();
		setNotice( message );
	};

	if ( ! loaded.data ) {
		return (
			<Screen title={ __( 'Attribute', 'mada-commerce' ) }>
				<ApiErrorNotice
					error={ loaded.error }
					onRetry={ loaded.reload }
				/>
				{ loaded.isLoading && <LoadingState /> }
				{ loaded.error && (
					<Link to={ { tab: 'attributes' } }>
						{ __( 'Back to the attributes', 'mada-commerce' ) }
					</Link>
				) }
			</Screen>
		);
	}

	const saveSettings = async ( event ) => {
		event.preventDefault();
		await settings.submit( async () => {
			const response = await request( path, {
				method: 'PATCH',
				data: settings.changed,
				etag,
			} );
			const {
				name,
				slug,
				order_by: orderBy,
				has_archives: hasArchives,
			} = response.data;
			settings.reset( {
				name,
				slug,
				order_by: orderBy,
				has_archives: hasArchives,
			} );
			setEtag( response.etag );
			setNotice( __( 'Attribute saved.', 'mada-commerce' ) );
		} );
	};

	const addTerm = async ( event ) => {
		event.preventDefault();
		await newTerm.submit( async () => {
			const created = (
				await request( `${ path }/terms`, {
					method: 'POST',
					data: newTerm.values,
				} )
			).data;
			newTerm.reset( EMPTY_TERM );
			termsChanged(
				sprintf(
					/* translators: %s: attribute value, such as Red. */
					__( 'Value “%s” added.', 'mada-commerce' ),
					created.name
				)
			);
		} );
	};

	const confirmDelete = async () => {
		setIsDeleting( true );
		setDeleteError( null );
		try {
			if ( deleting.type === 'attribute' ) {
				await request( path, { method: 'DELETE', etag } );
				forgetTerms( id );
				setFlash(
					sprintf(
						/* translators: %s: attribute name. */
						__( 'Attribute “%s” deleted.', 'mada-commerce' ),
						loaded.data.name
					)
				);
				navigate( { tab: 'attributes' }, { force: true } );
				return;
			}
			await deleteResource( `${ path }/terms/${ deleting.term.id }` );
			setDeleting( null );
			termsChanged(
				sprintf(
					/* translators: %s: attribute value. */
					__( 'Value “%s” deleted.', 'mada-commerce' ),
					deleting.term.name
				)
			);
		} catch ( failure ) {
			setDeleteError( failure );
		} finally {
			setIsDeleting( false );
		}
	};

	return (
		<Screen
			title={ sprintf(
				/* translators: %s: attribute name. */
				__( 'Attribute: %s', 'mada-commerce' ),
				loaded.data.name
			) }
			actions={
				<Link to={ { tab: 'attributes' } }>
					{ __( '← All attributes', 'mada-commerce' ) }
				</Link>
			}
		>
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( null ) }>
					{ notice }
				</Notice>
			) }

			<div className="madacommerce-editor">
				<div className="madacommerce-editor__main">
					<Card>
						<CardHeader>
							<h2>{ __( 'Values', 'mada-commerce' ) }</h2>
						</CardHeader>
						<CardBody>
							<form
								className="madacommerce-inline-form"
								onSubmit={ addTerm }
								noValidate
							>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __( 'New value', 'mada-commerce' ) }
									value={ newTerm.values.name }
									onChange={ newTerm.field( 'name' ) }
								/>
								<Button
									variant="secondary"
									type="submit"
									__next40pxDefaultSize
									isBusy={ newTerm.isSaving }
									disabled={
										newTerm.isSaving ||
										newTerm.values.name.trim() === ''
									}
								>
									{ __( 'Add', 'mada-commerce' ) }
								</Button>
							</form>
							<ApiErrorNotice
								error={
									newTerm.error?.code === 'validation_error'
										? null
										: newTerm.error
								}
							/>
							<FieldError
								id="madacommerce-error-new-term"
								messages={ newTerm.fieldErrors.name }
							/>

							<ApiErrorNotice
								error={ terms.error }
								onRetry={ terms.reload }
							/>
							{ terms.isLoading && terms.items.length === 0 && (
								<LoadingState />
							) }
							{ ! terms.isLoading && terms.items.length === 0 && (
								<p className="description">
									{ __( 'No values yet.', 'mada-commerce' ) }
								</p>
							) }
							{ terms.items.length > 0 && (
								<table className="wp-list-table widefat striped madacommerce-terms">
									<thead>
										<tr>
											<th scope="col">
												{ __(
													'Value',
													'mada-commerce'
												) }
											</th>
											<th scope="col">
												{ __(
													'Description',
													'mada-commerce'
												) }
											</th>
										</tr>
									</thead>
									<tbody>
										{ terms.items.map( ( term ) => (
											<tr key={ term.id }>
												<td>
													<strong>
														{ term.name }
													</strong>
													<div className="row-actions visible">
														<Button
															variant="link"
															onClick={ () =>
																setEditingTerm(
																	term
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
																setDeleteError(
																	null
																);
																setDeleting( {
																	type: 'term',
																	term,
																} );
															} }
														>
															{ __(
																'Delete',
																'mada-commerce'
															) }
														</Button>
													</div>
												</td>
												<td>{ term.description }</td>
											</tr>
										) ) }
									</tbody>
								</table>
							) }
						</CardBody>
					</Card>
				</div>

				<div className="madacommerce-editor__side">
					<Card>
						<CardHeader>
							<h2>{ __( 'Settings', 'mada-commerce' ) }</h2>
						</CardHeader>
						<CardBody>
							<ApiErrorNotice
								error={ settings.error }
								onReload={ loaded.reload }
							/>
							<AttributeSettings
								form={ settings }
								isNew={ false }
								submitLabel={ __( 'Save', 'mada-commerce' ) }
								onSubmit={ saveSettings }
							/>
							<Button
								variant="tertiary"
								isDestructive
								className="madacommerce-delete-button"
								onClick={ () => {
									setDeleteError( null );
									setDeleting( { type: 'attribute' } );
								} }
							>
								{ __(
									'Delete the attribute',
									'mada-commerce'
								) }
							</Button>
						</CardBody>
					</Card>
				</div>
			</div>

			{ editingTerm && (
				<TermForm
					path={ `${ path }/terms/${ editingTerm.id }` }
					onSaved={ ( term ) => {
						setEditingTerm( null );
						termsChanged(
							sprintf(
								/* translators: %s: attribute value. */
								__( 'Value “%s” saved.', 'mada-commerce' ),
								term.name
							)
						);
					} }
					onClose={ () => setEditingTerm( null ) }
				/>
			) }

			{ deleting && (
				<ConfirmDialog
					title={
						deleting.type === 'attribute'
							? sprintf(
									/* translators: %s: attribute name. */
									__(
										'Delete the attribute “%s”?',
										'mada-commerce'
									),
									loaded.data.name
								)
							: sprintf(
									/* translators: %s: attribute value. */
									__(
										'Delete the value “%s”?',
										'mada-commerce'
									),
									deleting.term.name
								)
					}
					message={ __(
						'Only what no product or variation uses can be deleted. Deletion is permanent.',
						'mada-commerce'
					) }
					confirmLabel={ __( 'Delete', 'mada-commerce' ) }
					isBusy={ isDeleting }
					error={ deleteError }
					onConfirm={ confirmDelete }
					onCancel={ () => setDeleting( null ) }
				/>
			) }
		</Screen>
	);
}
