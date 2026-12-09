/**
 * WordPress dependencies
 */
import { Button, Notice, SearchControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { deleteResource } from '../../api/use-all-pages';
import { categoryTree, useCategories } from '../../catalog/categories';
import { Thumbnail } from '../../catalog/image-fields';
import { useMedia } from '../../catalog/media';
import ApiErrorNotice from '../../components/api-error-notice';
import ConfirmDialog from '../../components/confirm-dialog';
import LoadingState from '../../components/loading-state';
import Screen from '../../components/screen';
import CatalogTabs from '../catalog-tabs';
import CategoryForm from './category-form';

/**
 * Categories of the shop, as a tree, with their products count.
 *
 * @return {Element} Element.
 */
export default function CategoriesScreen() {
	const { categories, error, isLoading, reload } = useCategories();
	const [ search, setSearch ] = useState( '' );
	const [ editing, setEditing ] = useState( undefined );
	const [ deleting, setDeleting ] = useState( null );
	const [ deleteError, setDeleteError ] = useState( null );
	const [ isDeleting, setIsDeleting ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const media = useMedia(
		categories.map( ( category ) => category.image_id )
	);

	const needle = search.trim().toLocaleLowerCase();
	const rows = needle
		? categories
				.filter( ( category ) =>
					category.name.toLocaleLowerCase().includes( needle )
				)
				.sort( ( a, b ) => a.name.localeCompare( b.name ) )
				.map( ( category ) => ( { category, depth: 0 } ) )
		: categoryTree( categories );

	const confirmDelete = async () => {
		setIsDeleting( true );
		setDeleteError( null );
		try {
			await deleteResource( `/categories/${ deleting.id }` );
			setNotice(
				sprintf(
					/* translators: %s: category name. */
					__( 'Category “%s” deleted.', 'mada-commerce' ),
					deleting.name
				)
			);
			setDeleting( null );
			reload();
		} catch ( failure ) {
			setDeleteError( failure );
		} finally {
			setIsDeleting( false );
		}
	};

	return (
		<Screen
			title={ __( 'Categories', 'mada-commerce' ) }
			actions={
				<Button
					variant="secondary"
					className="page-title-action"
					onClick={ () => setEditing( null ) }
				>
					{ __( 'Add a category', 'mada-commerce' ) }
				</Button>
			}
		>
			<CatalogTabs current="categories" />
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( null ) }>
					{ notice }
				</Notice>
			) }
			<ApiErrorNotice error={ error } onRetry={ reload } />

			<div className="madacommerce-filters">
				<SearchControl
					__nextHasNoMarginBottom
					label={ __( 'Search categories', 'mada-commerce' ) }
					value={ search }
					onChange={ setSearch }
				/>
			</div>

			{ isLoading && categories.length === 0 && <LoadingState /> }

			{ ! isLoading && rows.length === 0 && (
				<div className="madacommerce-empty">
					<p>
						{ needle
							? __(
									'No categories match this search.',
									'mada-commerce'
								)
							: __( 'No categories yet.', 'mada-commerce' ) }
					</p>
				</div>
			) }

			{ rows.length > 0 && (
				<table className="wp-list-table widefat striped madacommerce-categories">
					<thead>
						<tr>
							<th scope="col" className="column-image">
								<span className="screen-reader-text">
									{ __( 'Image', 'mada-commerce' ) }
								</span>
							</th>
							<th scope="col">
								{ __( 'Name', 'mada-commerce' ) }
							</th>
							<th scope="col">
								{ __( 'Description', 'mada-commerce' ) }
							</th>
							<th scope="col" className="column-count">
								{ __( 'Products', 'mada-commerce' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ rows.map( ( { category, depth } ) => (
							<tr key={ category.id }>
								<td className="column-image">
									{ category.image_id ? (
										<Thumbnail
											id={ category.image_id }
											media={ media[ category.image_id ] }
										/>
									) : (
										<span className="madacommerce-thumbnail is-empty" />
									) }
								</td>
								<td>
									<strong>
										{ '— '.repeat( depth ) }
										<Button
											variant="link"
											className="row-title"
											onClick={ () =>
												setEditing( category.id )
											}
										>
											{ category.name }
										</Button>
									</strong>
									<div className="row-actions visible">
										<Button
											variant="link"
											onClick={ () =>
												setEditing( category.id )
											}
										>
											{ __( 'Edit', 'mada-commerce' ) }
										</Button>
										{ ' | ' }
										<Button
											variant="link"
											isDestructive
											onClick={ () => {
												setDeleteError( null );
												setDeleting( category );
											} }
										>
											{ __( 'Delete', 'mada-commerce' ) }
										</Button>
									</div>
								</td>
								<td>{ category.description }</td>
								<td className="column-count">
									{ category.product_count }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }

			{ editing !== undefined && (
				<CategoryForm
					id={ editing }
					categories={ categories }
					onSaved={ ( category ) => {
						setNotice(
							editing === null
								? sprintf(
										/* translators: %s: category name. */
										__(
											'Category “%s” added.',
											'mada-commerce'
										),
										category.name
									)
								: sprintf(
										/* translators: %s: category name. */
										__(
											'Category “%s” saved.',
											'mada-commerce'
										),
										category.name
									)
						);
						setEditing( undefined );
						reload();
					} }
					onClose={ () => setEditing( undefined ) }
				/>
			) }

			{ deleting && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: category name. */
						__( 'Delete the category “%s”?', 'mada-commerce' ),
						deleting.name
					) }
					message={ __(
						'Only a category without products or sub-categories can be deleted. Deletion is permanent.',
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
