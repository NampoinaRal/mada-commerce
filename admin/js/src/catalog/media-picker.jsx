/**
 * WordPress dependencies
 */
import {
	Button,
	Flex,
	FormFileUpload,
	Modal,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../api/client';
import ApiErrorNotice from '../components/api-error-notice';
import LoadingState from '../components/loading-state';
import { rememberMedia } from './media';

const PER_PAGE = 24;
const ACCEPT = 'image/jpeg,image/png,image/webp';

/**
 * Chooses images of the catalogue, or uploads a new one.
 *
 * WordPress's own media library is not used: shop members cannot open it, and MadaCommerce only shows the images it
 * uploaded or that the catalogue uses.
 *
 * @param {Object}                  props
 * @param {string}                  props.title      Title of the dialog.
 * @param {boolean}                 [props.multiple] Whether several images can be chosen.
 * @param {(ids: number[]) => void} props.onSelect   Receives the chosen IDs.
 * @param {() => void}              props.onClose    Closes the dialog.
 * @return {Element} Element.
 */
export default function MediaPicker( {
	title,
	multiple = false,
	onSelect,
	onClose,
} ) {
	const [ items, setItems ] = useState( [] );
	const [ meta, setMeta ] = useState( null );
	const [ page, setPage ] = useState( 1 );
	const [ attempt, setAttempt ] = useState( 0 );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ error, setError ] = useState( null );
	const [ selected, setSelected ] = useState( [] );
	const [ altText, setAltText ] = useState( '' );
	const [ isUploading, setIsUploading ] = useState( false );

	useEffect( () => {
		let current = true;
		setIsLoading( true );
		setError( null );

		request( '/media', { query: { page, per_page: PER_PAGE } } ).then(
			( response ) => {
				if ( ! current ) {
					return;
				}
				rememberMedia( response.data );
				setItems( ( previous ) => {
					const known = new Set(
						previous.map( ( item ) => item.id )
					);
					return [
						...previous,
						...response.data.filter(
							( item ) => ! known.has( item.id )
						),
					];
				} );
				setMeta( response.meta );
				setIsLoading( false );
			},
			( failure ) => {
				if ( current ) {
					setError( failure );
					setIsLoading( false );
				}
			}
		);

		return () => {
			current = false;
		};
	}, [ page, attempt ] );

	const toggle = ( id ) => {
		if ( ! multiple ) {
			setSelected( [ id ] );
			return;
		}
		setSelected( ( previous ) =>
			previous.includes( id )
				? previous.filter( ( other ) => other !== id )
				: [ ...previous, id ]
		);
	};

	const upload = async ( event ) => {
		const file = event.target.files?.[ 0 ];
		event.target.value = '';
		if ( ! file ) {
			return;
		}

		const body = new window.FormData();
		body.append( 'file', file );
		if ( altText.trim() !== '' ) {
			body.append( 'alt_text', altText.trim() );
		}

		setIsUploading( true );
		setError( null );
		try {
			const response = await request( '/media', {
				method: 'POST',
				body,
			} );
			rememberMedia( [ response.data ] );
			setItems( ( previous ) => [ response.data, ...previous ] );
			setMeta( ( previous ) =>
				previous ? { ...previous, total: previous.total + 1 } : previous
			);
			setAltText( '' );
			toggle( response.data.id );
		} catch ( failure ) {
			setError( failure );
		} finally {
			setIsUploading( false );
		}
	};

	const hasMore = meta && page < meta.total_pages;

	return (
		<Modal
			title={ title }
			onRequestClose={ onClose }
			size="large"
			className="madacommerce-media-picker"
		>
			<div className="madacommerce-media-picker__upload">
				<TextControl
					__next40pxDefaultSize
					label={ __(
						'Description of the next image (optional)',
						'mada-commerce'
					) }
					help={ __(
						'Read aloud to visitors who cannot see the image.',
						'mada-commerce'
					) }
					value={ altText }
					onChange={ setAltText }
				/>
				<FormFileUpload
					__next40pxDefaultSize
					accept={ ACCEPT }
					onChange={ upload }
					variant="secondary"
					isBusy={ isUploading }
					disabled={ isUploading }
				>
					{ isUploading
						? __( 'Uploading…', 'mada-commerce' )
						: __( 'Upload an image', 'mada-commerce' ) }
				</FormFileUpload>
				<p className="description">
					{ __( 'JPEG, PNG or WebP.', 'mada-commerce' ) }
				</p>
			</div>

			<ApiErrorNotice
				error={ error }
				onRetry={ () => setAttempt( ( a ) => a + 1 ) }
			/>

			{ ! isLoading && items.length === 0 && ! error && (
				<p>
					{ __(
						'No images yet. Upload the first one.',
						'mada-commerce'
					) }
				</p>
			) }

			<ul className="madacommerce-media-grid">
				{ items.map( ( item ) => {
					const isSelected = selected.includes( item.id );
					return (
						<li key={ item.id }>
							<button
								type="button"
								className={
									isSelected
										? 'madacommerce-media-grid__item is-selected'
										: 'madacommerce-media-grid__item'
								}
								aria-pressed={ isSelected }
								onClick={ () => toggle( item.id ) }
							>
								<img
									src={ item.thumbnail_url || item.url }
									alt={
										item.alt_text ||
										sprintf(
											/* translators: %d: image ID. */
											__( 'Image %d', 'mada-commerce' ),
											item.id
										)
									}
								/>
							</button>
						</li>
					);
				} ) }
			</ul>

			{ isLoading && <LoadingState /> }
			{ hasMore && ! isLoading && (
				<Button
					variant="secondary"
					onClick={ () => setPage( page + 1 ) }
				>
					{ __( 'Show more images', 'mada-commerce' ) }
				</Button>
			) }

			<Flex
				justify="flex-end"
				className="madacommerce-media-picker__footer"
			>
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'mada-commerce' ) }
				</Button>
				<Button
					variant="primary"
					disabled={ selected.length === 0 }
					onClick={ () => onSelect( selected ) }
				>
					{ multiple && selected.length > 0
						? sprintf(
								/* translators: %d: number of images. */
								_n(
									'Use %d image',
									'Use %d images',
									selected.length,
									'mada-commerce'
								),
								selected.length
							)
						: __( 'Use this image', 'mada-commerce' ) }
				</Button>
			</Flex>
		</Modal>
	);
}
