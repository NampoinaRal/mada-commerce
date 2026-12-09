/**
 * WordPress dependencies
 */
import {
	Button,
	Notice,
	SearchControl,
	SelectControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../../api/client';
import { useApi } from '../../api/use-api';
import { categoryTree, useCategories } from '../../catalog/categories';
import { Thumbnail } from '../../catalog/image-fields';
import { productPrice, statusLabel, typeLabel } from '../../catalog/labels';
import { useMedia } from '../../catalog/media';
import ApiErrorNotice from '../../components/api-error-notice';
import ConfirmDialog from '../../components/confirm-dialog';
import Link from '../../components/link';
import LoadingState from '../../components/loading-state';
import Pagination from '../../components/pagination';
import Screen from '../../components/screen';
import { takeFlash } from '../../flash';
import { formatDate } from '../../format';
import { navigate } from '../../router';
import CatalogTabs from '../catalog-tabs';

export const PER_PAGE = 20;

/**
 * Filters read from the URL.
 */
const FILTERS = [ 'search', 'status', 'type', 'category', 'price_type' ];

/**
 * Waits for typing to pause before searching.
 *
 * @param {string} value Value.
 * @param {number} delay Milliseconds.
 * @return {string} Value after the pause.
 */
function useDebounced( value, delay ) {
	const [ debounced, setDebounced ] = useState( value );

	useEffect( () => {
		const timer = setTimeout( () => setDebounced( value ), delay );
		return () => clearTimeout( timer );
	}, [ value, delay ] );

	return debounced;
}

/**
 * List of products, with search, filters and pages.
 *
 * @param {Object} props
 * @param {Object} props.route Arguments of the URL.
 * @return {Element} Element.
 */
export default function ProductList( { route } ) {
	const filters = Object.fromEntries(
		FILTERS.filter( ( name ) => route[ name ] ).map( ( name ) => [
			name,
			route[ name ],
		] )
	);
	const page = Math.max( 1, parseInt( route.paged ?? '1', 10 ) || 1 );

	const [ flash ] = useState( takeFlash );
	const [ notice, setNotice ] = useState( flash );
	const [ search, setSearch ] = useState( filters.search ?? '' );
	const debouncedSearch = useDebounced( search, 400 );
	const [ deleting, setDeleting ] = useState( null );
	const [ isDeleting, setIsDeleting ] = useState( false );
	const [ deleteError, setDeleteError ] = useState( null );

	const products = useApi( '/products', {
		...filters,
		page,
		per_page: PER_PAGE,
	} );
	const { categories } = useCategories();
	const media = useMedia(
		( products.data ?? [] ).map( ( product ) => product.image_id )
	);

	const setFilters = ( changes, options = { replace: true } ) =>
		navigate( { ...filters, ...changes, paged: undefined }, options );

	useEffect( () => {
		if ( debouncedSearch !== ( filters.search ?? '' ) ) {
			setFilters( { search: debouncedSearch } );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Runs when the typed search settles.
	}, [ debouncedSearch ] );

	const categoryNames = Object.fromEntries(
		categories.map( ( category ) => [ category.id, category.name ] )
	);
	const hasFilters = Object.keys( filters ).length > 0;

	const confirmDelete = async () => {
		setIsDeleting( true );
		setDeleteError( null );
		try {
			// The list carries no ETag: read the product to delete the version shown.
			const current = await request( `/products/${ deleting.id }` );
			await request( `/products/${ deleting.id }`, {
				method: 'DELETE',
				etag: current.etag,
			} );
			setNotice(
				sprintf(
					/* translators: %s: product name. */
					__( '“%s” was moved to the trash.', 'mada-commerce' ),
					deleting.name
				)
			);
			setDeleting( null );
			products.reload();
		} catch ( failure ) {
			setDeleteError( failure );
		} finally {
			setIsDeleting( false );
		}
	};

	return (
		<Screen
			title={ __( 'Products', 'mada-commerce' ) }
			actions={
				<Link className="page-title-action" to={ { view: 'new' } }>
					{ __( 'Add a product', 'mada-commerce' ) }
				</Link>
			}
		>
			<CatalogTabs current="products" />
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( null ) }>
					{ notice }
				</Notice>
			) }

			<div className="madacommerce-filters">
				<SearchControl
					__nextHasNoMarginBottom
					label={ __( 'Search products', 'mada-commerce' ) }
					placeholder={ __(
						'Name, description or reference',
						'mada-commerce'
					) }
					value={ search }
					onChange={ setSearch }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Status', 'mada-commerce' ) }
					value={ filters.status ?? '' }
					options={ [
						{ label: __( 'All', 'mada-commerce' ), value: '' },
						{ label: statusLabel( 'publish' ), value: 'publish' },
						{ label: statusLabel( 'draft' ), value: 'draft' },
					] }
					onChange={ ( status ) => setFilters( { status } ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Type', 'mada-commerce' ) }
					value={ filters.type ?? '' }
					options={ [
						{ label: __( 'All', 'mada-commerce' ), value: '' },
						{ label: typeLabel( 'simple' ), value: 'simple' },
						{ label: typeLabel( 'variable' ), value: 'variable' },
					] }
					onChange={ ( type ) => setFilters( { type } ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Category', 'mada-commerce' ) }
					value={ filters.category ?? '' }
					options={ [
						{ label: __( 'All', 'mada-commerce' ), value: '' },
						...categoryTree( categories ).map(
							( { category, depth } ) => ( {
								label: '— '.repeat( depth ) + category.name,
								value: String( category.id ),
							} )
						),
					] }
					onChange={ ( category ) => setFilters( { category } ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Price', 'mada-commerce' ) }
					value={ filters.price_type ?? '' }
					options={ [
						{ label: __( 'All', 'mada-commerce' ), value: '' },
						{
							label: __( 'Fixed price', 'mada-commerce' ),
							value: 'fixed',
						},
						{
							label: __( 'Price on request', 'mada-commerce' ),
							value: 'on_request',
						},
					] }
					onChange={ ( priceType ) =>
						setFilters( { price_type: priceType } )
					}
				/>
			</div>

			<ApiErrorNotice
				error={ products.error }
				onRetry={ products.reload }
			/>

			{ products.isLoading && ! products.data && <LoadingState /> }

			{ products.data && products.data.length === 0 && (
				<div className="madacommerce-empty">
					{ hasFilters ? (
						<>
							<p>
								{ __(
									'No products match these filters.',
									'mada-commerce'
								) }
							</p>
							<Button
								variant="secondary"
								onClick={ () => {
									setSearch( '' );
									navigate( {}, { replace: true } );
								} }
							>
								{ __( 'Clear the filters', 'mada-commerce' ) }
							</Button>
						</>
					) : (
						<>
							<p>{ __( 'No products yet.', 'mada-commerce' ) }</p>
							<Link
								className="button button-primary"
								to={ { view: 'new' } }
							>
								{ __(
									'Add your first product',
									'mada-commerce'
								) }
							</Link>
						</>
					) }
				</div>
			) }

			{ products.data && products.data.length > 0 && (
				<>
					<table
						className="wp-list-table widefat striped madacommerce-products"
						aria-busy={ products.isLoading }
					>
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
									{ __( 'Price', 'mada-commerce' ) }
								</th>
								<th scope="col">
									{ __( 'Categories', 'mada-commerce' ) }
								</th>
								<th scope="col">
									{ __( 'Status', 'mada-commerce' ) }
								</th>
								<th scope="col">
									{ __( 'Last modified', 'mada-commerce' ) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ products.data.map( ( product ) => (
								<tr key={ product.id }>
									<td className="column-image">
										{ product.image_id ? (
											<Thumbnail
												id={ product.image_id }
												media={
													media[ product.image_id ]
												}
											/>
										) : (
											<span className="madacommerce-thumbnail is-empty" />
										) }
									</td>
									<td>
										<strong>
											<Link
												to={ {
													view: 'edit',
													id: product.id,
												} }
												className="row-title"
											>
												{ product.name ||
													__(
														'(no name)',
														'mada-commerce'
													) }
											</Link>
										</strong>
										<div className="madacommerce-product-meta">
											{ typeLabel( product.type ) }
											{ product.sku &&
												` · ${ product.sku }` }
										</div>
										{ ! product.compatibility
											.is_compatible && (
											<span className="madacommerce-badge is-warning">
												{ __(
													'To fix in WooCommerce',
													'mada-commerce'
												) }
											</span>
										) }
										<div className="row-actions visible">
											<Link
												to={ {
													view: 'edit',
													id: product.id,
												} }
											>
												{ __(
													'Edit',
													'mada-commerce'
												) }
											</Link>
											{ product.status === 'publish' && (
												<>
													{ ' | ' }
													<a
														href={
															product.permalink
														}
														target="_blank"
														rel="noreferrer"
													>
														{ __(
															'View',
															'mada-commerce'
														) }
													</a>
												</>
											) }
											{ ' | ' }
											<Button
												variant="link"
												isDestructive
												onClick={ () => {
													setDeleteError( null );
													setDeleting( product );
												} }
											>
												{ __(
													'Delete',
													'mada-commerce'
												) }
											</Button>
										</div>
									</td>
									<td>{ productPrice( product ) }</td>
									<td>
										{ product.category_ids
											.map(
												( id ) => categoryNames[ id ]
											)
											.filter( Boolean )
											.join( ', ' ) }
									</td>
									<td>{ statusLabel( product.status ) }</td>
									<td>
										{ formatDate( product.date_modified ) }
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
					{ products.meta && (
						<Pagination
							meta={ products.meta }
							onChangePage={ ( paged ) =>
								navigate( { ...filters, paged } )
							}
						/>
					) }
				</>
			) }

			{ deleting && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: product name. */
						__( 'Delete “%s”?', 'mada-commerce' ),
						deleting.name
					) }
					message={ __(
						'The product is moved to the trash and disappears from the shop. A site administrator can restore it from WooCommerce.',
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
