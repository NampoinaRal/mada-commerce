/**
 * WordPress dependencies
 */
import { Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { useMedia } from './media';
import MediaPicker from './media-picker';

/**
 * Thumbnail of a media, or a placeholder while it loads.
 *
 * @param {Object} props
 * @param {Object} [props.media] Media.
 * @param {number} props.id      Media ID.
 * @return {Element} Element.
 */
export function Thumbnail( { media, id } ) {
	if ( ! media ) {
		return (
			<span className="madacommerce-thumbnail is-placeholder">
				<span className="screen-reader-text">
					{ sprintf(
						/* translators: %d: image ID. */
						__( 'Image %d', 'mada-commerce' ),
						id
					) }
				</span>
			</span>
		);
	}

	return (
		<img
			className="madacommerce-thumbnail"
			src={ media.thumbnail_url || media.url }
			alt={ media.alt_text }
		/>
	);
}

/**
 * Main image of a product, a variation or a category.
 *
 * @param {Object}                    props
 * @param {number|null}               props.value      Media ID.
 * @param {(id: number|null) => void} props.onChange   Receives the new value.
 * @param {boolean}                   [props.disabled] Whether the field is read-only.
 * @param {string}                    [props.title]    Title of the picker.
 * @return {Element} Element.
 */
export function ImageField( { value, onChange, disabled = false, title } ) {
	const [ isPicking, setIsPicking ] = useState( false );
	const media = useMedia( value ? [ value ] : [] );

	return (
		<div className="madacommerce-image-field">
			{ value ? (
				<Thumbnail id={ value } media={ media[ value ] } />
			) : (
				<p className="description">
					{ __( 'No image.', 'mada-commerce' ) }
				</p>
			) }
			{ ! disabled && (
				<div className="madacommerce-image-field__actions">
					<Button
						variant="secondary"
						size="compact"
						onClick={ () => setIsPicking( true ) }
					>
						{ value
							? __( 'Replace', 'mada-commerce' )
							: __( 'Choose an image', 'mada-commerce' ) }
					</Button>
					{ value && (
						<Button
							variant="tertiary"
							size="compact"
							isDestructive
							onClick={ () => onChange( null ) }
						>
							{ __( 'Remove', 'mada-commerce' ) }
						</Button>
					) }
				</div>
			) }
			{ isPicking && (
				<MediaPicker
					title={ title ?? __( 'Product image', 'mada-commerce' ) }
					onSelect={ ( ids ) => {
						onChange( ids[ 0 ] );
						setIsPicking( false );
					} }
					onClose={ () => setIsPicking( false ) }
				/>
			) }
		</div>
	);
}

/**
 * Gallery of a product: additional images, in order.
 *
 * @param {Object}                  props
 * @param {number[]}                props.value      Media IDs.
 * @param {(ids: number[]) => void} props.onChange   Receives the new value.
 * @param {boolean}                 [props.disabled] Whether the field is read-only.
 * @return {Element} Element.
 */
export function GalleryField( { value, onChange, disabled = false } ) {
	const [ isPicking, setIsPicking ] = useState( false );
	const media = useMedia( value );

	const move = ( index, offset ) => {
		const next = [ ...value ];
		[ next[ index ], next[ index + offset ] ] = [
			next[ index + offset ],
			next[ index ],
		];
		onChange( next );
	};

	return (
		<div className="madacommerce-gallery-field">
			{ value.length === 0 && (
				<p className="description">
					{ __( 'No additional images.', 'mada-commerce' ) }
				</p>
			) }
			<ul>
				{ value.map( ( id, index ) => (
					<li key={ id }>
						<Thumbnail id={ id } media={ media[ id ] } />
						{ ! disabled && (
							<span className="madacommerce-gallery-field__actions">
								<Button
									size="small"
									disabled={ index === 0 }
									onClick={ () => move( index, -1 ) }
									label={ __(
										'Move earlier',
										'mada-commerce'
									) }
									icon="arrow-left-alt2"
								/>
								<Button
									size="small"
									disabled={ index === value.length - 1 }
									onClick={ () => move( index, 1 ) }
									label={ __(
										'Move later',
										'mada-commerce'
									) }
									icon="arrow-right-alt2"
								/>
								<Button
									size="small"
									isDestructive
									onClick={ () =>
										onChange(
											value.filter(
												( other ) => other !== id
											)
										)
									}
									label={ __(
										'Remove from the gallery',
										'mada-commerce'
									) }
									icon="no-alt"
								/>
							</span>
						) }
					</li>
				) ) }
			</ul>
			{ ! disabled && (
				<Button
					variant="secondary"
					size="compact"
					onClick={ () => setIsPicking( true ) }
				>
					{ __( 'Add images', 'mada-commerce' ) }
				</Button>
			) }
			{ isPicking && (
				<MediaPicker
					multiple
					title={ __( 'Gallery images', 'mada-commerce' ) }
					onSelect={ ( ids ) => {
						onChange( [
							...value,
							...ids.filter( ( id ) => ! value.includes( id ) ),
						] );
						setIsPicking( false );
					} }
					onClose={ () => setIsPicking( false ) }
				/>
			) }
		</div>
	);
}
