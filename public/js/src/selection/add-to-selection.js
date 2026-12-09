/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { MAX_QUANTITY } from './store';

/**
 * Quantity typed by the buyer, kept between 1 and the maximum.
 *
 * @param {HTMLInputElement|null} input Quantity field, absent in product lists.
 * @return {number} Quantity.
 */
export function readQuantity( input ) {
	if ( ! input ) {
		return 1;
	}
	const quantity = Number.parseInt( input.value, 10 );

	return Number.isNaN( quantity )
		? 1
		: Math.min( Math.max( quantity, 1 ), MAX_QUANTITY );
}

/**
 * Text of the label of a field, without the "Clear" link WooCommerce may add.
 *
 * @param {HTMLFormElement}   form  Variation form.
 * @param {HTMLSelectElement} field Field.
 * @return {string} Label.
 */
function labelOf( form, field ) {
	const label = field.id
		? form.querySelector(
				`label[for="${ window.CSS.escape( field.id ) }"]`
			)
		: null;
	const text = label?.textContent.trim() ?? '';

	return text === ''
		? field.name.replace( /^attribute_(pa_)?/, '' ).replace( /[-_]/g, ' ' )
		: text;
}

/**
 * Options chosen in a WooCommerce variation form, as shown to the buyer: "Size: XL, Colour: Blue".
 *
 * @param {HTMLFormElement} form Variation form.
 * @return {string} Label.
 */
export function variationLabel( form ) {
	return Array.from( form.querySelectorAll( 'select[name^="attribute_"]' ) )
		.filter( ( field ) => field.value !== '' )
		.map( ( field ) =>
			sprintf(
				/* translators: 1: attribute name, 2: chosen value. */
				__( '%1$s: %2$s', 'mada-commerce' ),
				labelOf( form, field ),
				field.selectedOptions[ 0 ]?.textContent.trim() ?? field.value
			)
		)
		.join( ', ' );
}

/**
 * Data of the variation chosen in a WooCommerce variation form.
 *
 * WooCommerce writes the data of every variation in the form, or loads the chosen one when there are many; the
 * loaded data comes with its `found_variation` event.
 *
 * @param {HTMLFormElement} form  Variation form.
 * @param {Object|null}     found Data received with the latest `found_variation` event.
 * @return {Object|null} Variation data, with `price_type` and `unit_price` added by MadaCommerce.
 */
export function chosenVariation( form, found ) {
	const id = Number.parseInt(
		form.querySelector( 'input[name="variation_id"]' )?.value ?? '',
		10
	);
	if ( ! ( id > 0 ) ) {
		return null;
	}
	if ( found && found.variation_id === id ) {
		return found;
	}

	let variations = [];
	try {
		variations = JSON.parse( form.dataset.product_variations ?? '[]' );
	} catch {
		variations = [];
	}

	return (
		( Array.isArray( variations ) ? variations : [] ).find(
			( variation ) => variation?.variation_id === id
		) ?? null
	);
}

/**
 * The selection line a button adds, or null when the buyer has not chosen a variation yet.
 *
 * @param {HTMLElement} container Button wrapper, holding the product data.
 * @param {Object|null} found     Data received with the latest `found_variation` event.
 * @return {Object|null} Line.
 */
export function lineFor( container, found = null ) {
	const product = JSON.parse(
		container.dataset.madacommerceAddToSelection ?? '{}'
	);
	const quantity = readQuantity(
		container.querySelector( 'input[type="number"]' )
	);
	const base = {
		product_id: product.product_id,
		name: product.name,
		url: product.url,
		quantity,
	};

	if ( ! container.hasAttribute( 'data-madacommerce-variable' ) ) {
		return {
			...base,
			variation_id: null,
			variation_label: '',
			price_type: product.price_type,
			unit_price: product.unit_price ?? null,
		};
	}

	const form = container.closest( 'form' );
	const variation = form ? chosenVariation( form, found ) : null;
	if ( ! variation ) {
		return null;
	}

	return {
		...base,
		variation_id: variation.variation_id,
		variation_label: variationLabel( form ),
		price_type: variation.price_type === 'fixed' ? 'fixed' : 'on_request',
		unit_price:
			typeof variation.unit_price === 'string'
				? variation.unit_price
				: null,
	};
}

/**
 * Shows a message in the status region of a button, so that screen readers announce it.
 *
 * @param {HTMLElement} container       Button wrapper.
 * @param {string}      text            Message.
 * @param {Object}      [options]
 * @param {string|null} [options.link]  Address of the contact cart, linked after the message.
 * @param {boolean}     [options.error] Whether the message reports a problem.
 */
function announce( container, text, { link = null, error = false } = {} ) {
	const feedback = container.querySelector( '[data-madacommerce-feedback]' );
	if ( ! feedback ) {
		return;
	}

	// Emptied first, so that the same message is announced again on a second addition.
	feedback.replaceChildren();
	feedback.classList.toggle( 'is-error', error );
	window.setTimeout( () => {
		feedback.append( text );
		if ( link ) {
			const anchor = document.createElement( 'a' );
			anchor.href = link;
			anchor.textContent = __( 'See my selection', 'mada-commerce' );
			feedback.append( ' ', anchor );
		}
	}, 50 );
}

/**
 * Adds the line of a button to the selection and tells the buyer.
 *
 * @param {HTMLElement} container Button wrapper.
 * @param {Object}      store     Selection store.
 * @param {Object}      config    Public configuration.
 * @param {Object|null} found     Data received with the latest `found_variation` event.
 */
export function addToSelection( container, store, config, found = null ) {
	const line = lineFor( container, found );
	if ( ! line ) {
		announce(
			container,
			__( 'Choose the options of the product first.', 'mada-commerce' ),
			{ error: true }
		);
		return;
	}

	store.add( line );

	const name =
		line.variation_label === ''
			? line.name
			: `${ line.name } (${ line.variation_label })`;
	let text = sprintf(
		/* translators: 1: quantity, 2: product name, with the chosen options. */
		__( '%1$d × %2$s added to your selection.', 'mada-commerce' ),
		line.quantity,
		name
	);
	if ( ! store.isPersistent() ) {
		text +=
			' ' +
			__(
				'Your browser does not keep it: it will be lost when you leave this page.',
				'mada-commerce'
			);
	}

	announce( container, text, {
		link: store.isPersistent() ? ( config.cartUrl ?? null ) : null,
	} );
}

/**
 * Makes the "Add to my selection" buttons of a page work.
 *
 * @param {Document|Element} root   Root.
 * @param {Object}           store  Selection store.
 * @param {Object}           config Public configuration.
 */
export function initAddToSelection( root, store, config ) {
	root.querySelectorAll( '[data-madacommerce-add-to-selection]' ).forEach(
		( container ) => {
			const form =
				container.tagName === 'FORM'
					? container
					: container.closest( 'form' );
			if ( ! form || form.dataset.madacommerceBound ) {
				return;
			}
			form.dataset.madacommerceBound = 'true';

			let found = null;
			// WooCommerce announces the chosen variation through jQuery events.
			const $ = window.jQuery;
			if ( $ && form !== container ) {
				$( form )
					.on( 'found_variation', ( event, variation ) => {
						found = variation;
					} )
					.on( 'reset_data', () => {
						found = null;
					} );
			}

			form.addEventListener( 'submit', ( event ) => {
				event.preventDefault();
				addToSelection( container, store, config, found );
			} );
		}
	);
}
