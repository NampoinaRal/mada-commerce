/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { formatPrice } from './price';
import { createSendArea, initSendArea, updateSendArea } from './send';
import { MAX_QUANTITY, lineKey, lineSubtotal, selectionTotal } from './store';

/**
 * Creates an element with a text.
 *
 * @param {string} tag       Tag.
 * @param {string} className Class.
 * @param {string} [text]    Text, never read as HTML.
 * @return {HTMLElement} Element.
 */
function element( tag, className, text ) {
	const node = document.createElement( tag );
	node.className = className;
	if ( text !== undefined ) {
		node.textContent = text;
	}
	return node;
}

/**
 * Name of a line for buttons and messages: the product, with its variation.
 *
 * @param {Object} item Line.
 * @return {string} Name, such as "Shirt (Size: XL)".
 */
function lineName( item ) {
	return item.variation_label
		? `${ item.name } (${ item.variation_label })`
		: item.name;
}

/**
 * Creates the elements of a line. `fillLine()` gives them their values.
 *
 * @param {Object} item Line.
 * @return {HTMLElement} Line.
 */
function createLine( item ) {
	const key = lineKey( item );
	const line = element( 'li', 'madacommerce-contact-cart__item' );
	line.dataset.key = key;

	const details = element( 'div', 'madacommerce-contact-cart__details' );
	const name = element( 'a', 'madacommerce-contact-cart__name' );
	const variation = element( 'span', 'madacommerce-contact-cart__variation' );
	const unitPrice = element(
		'span',
		'madacommerce-contact-cart__unit-price'
	);
	details.append( name, variation, unitPrice );

	const controls = element( 'div', 'madacommerce-contact-cart__controls' );
	const quantity = element( 'label', 'madacommerce-contact-cart__quantity' );
	const input = document.createElement( 'input' );
	Object.assign( input, {
		type: 'number',
		min: '1',
		max: String( MAX_QUANTITY ),
		step: '1',
		inputMode: 'numeric',
	} );
	input.dataset.control = 'quantity';
	quantity.append(
		element(
			'span',
			'madacommerce-contact-cart__quantity-label',
			__( 'Quantity', 'mada-commerce' )
		),
		input
	);

	const remove = element(
		'button',
		'madacommerce-contact-cart__remove',
		__( 'Remove', 'mada-commerce' )
	);
	remove.type = 'button';
	remove.dataset.control = 'remove';
	controls.append( quantity, remove );

	const subtotal = element( 'span', 'madacommerce-contact-cart__subtotal' );

	line.append( details, controls, subtotal );
	return line;
}

/**
 * Gives a line its values. The quantity field keeps the buyer's focus.
 *
 * @param {HTMLElement} line Line.
 * @param {Object}      item Line of the selection.
 */
function fillLine( line, item ) {
	const label = lineName( item );

	const name = line.querySelector( '.madacommerce-contact-cart__name' );
	name.textContent = item.name;
	name.href = item.url;

	const variation = line.querySelector(
		'.madacommerce-contact-cart__variation'
	);
	variation.textContent = item.variation_label;
	variation.hidden = ! item.variation_label;

	// A line without a fixed price shows no price at all: no mention, never a zero.
	const subtotal = lineSubtotal( item );
	const unitPrice = line.querySelector(
		'.madacommerce-contact-cart__unit-price'
	);
	unitPrice.hidden = subtotal === null;
	unitPrice.textContent =
		subtotal === null
			? ''
			: sprintf(
					/* translators: %s: price, such as "15 000 Ar". */
					__( 'Unit price: %s', 'mada-commerce' ),
					formatPrice( item.unit_price )
				);

	const subtotalText = line.querySelector(
		'.madacommerce-contact-cart__subtotal'
	);
	// Left empty rather than hidden, so that the controls of every line stay aligned.
	subtotalText.textContent =
		subtotal === null
			? ''
			: sprintf(
					/* translators: %s: price, such as "30 000 Ar". */
					__( 'Subtotal: %s', 'mada-commerce' ),
					formatPrice( subtotal )
				);

	const input = line.querySelector( '[data-control="quantity"]' );
	if ( input.value !== String( item.quantity ) ) {
		input.value = String( item.quantity );
	}
	input.setAttribute(
		'aria-label',
		/* translators: %s: product name, with its variation. */
		sprintf( __( 'Quantity: %s', 'mada-commerce' ), label )
	);

	line.querySelector( '[data-control="remove"]' ).setAttribute(
		'aria-label',
		/* translators: %s: product name, with its variation. */
		sprintf( __( 'Remove: %s', 'mada-commerce' ), label )
	);
}

/**
 * Summary of the selection: the total when every line has a fixed price, and a reminder that prices may change.
 *
 * @param {Object} selection Selection.
 * @return {HTMLElement} Summary.
 */
function createSummary( selection ) {
	const summary = element( 'div', 'madacommerce-contact-cart__summary' );

	const total = selectionTotal( selection );
	if ( total !== null ) {
		summary.append(
			element(
				'p',
				'madacommerce-contact-cart__total',
				sprintf(
					/* translators: %s: price, such as "45 000 Ar". */
					__( 'Total: %s', 'mada-commerce' ),
					formatPrice( total )
				)
			)
		);
	}

	if ( selection.items.some( ( item ) => lineSubtotal( item ) !== null ) ) {
		summary.append(
			element(
				'p',
				'madacommerce-contact-cart__note',
				__(
					'Prices are indicative, as they were when you selected the products.',
					'mada-commerce'
				)
			)
		);
	}

	return summary;
}

/**
 * Shows the selection in a contact cart.
 *
 * When the lines are the same as those shown, only their values change, so that the buyer keeps the focus in the
 * quantity field they are using. Otherwise the cart is drawn again, and the focus goes back to the control it was on
 * when that control is still there.
 *
 * @param {HTMLElement} container        Contact cart.
 * @param {Object}      state
 * @param {Object}      state.selection  Selection.
 * @param {string|null} state.problem    Problem met while reading the stored selection.
 * @param {Object}      config
 * @param {string}      [config.shopUrl] Address of the shop page.
 */
export function renderContactCart( container, { selection, problem }, config ) {
	const content =
		container.querySelector( '[data-madacommerce-cart-content]' ) ??
		container;
	renderContent( content, { selection, problem }, config );

	const send = container.querySelector( '.madacommerce-contact-cart__send' );
	if ( send ) {
		updateSendArea( send, selection, config );
	}
}

/**
 * Shows the lines and the summary of the selection.
 *
 * @param {HTMLElement} content          Content of the contact cart.
 * @param {Object}      state
 * @param {Object}      state.selection  Selection.
 * @param {string|null} state.problem    Problem met while reading the stored selection.
 * @param {Object}      config
 * @param {string}      [config.shopUrl] Address of the shop page.
 */
function renderContent( content, { selection, problem }, config ) {
	const list = content.querySelector( '.madacommerce-contact-cart__items' );
	const shown = list
		? [ ...list.children ].map( ( line ) => line.dataset.key )
		: null;
	const keys = selection.items.map( lineKey );

	if (
		! problem &&
		shown !== null &&
		keys.length > 0 &&
		shown.join( ',' ) === keys.join( ',' )
	) {
		selection.items.forEach( ( item, index ) =>
			fillLine( list.children[ index ], item )
		);
		content
			.querySelector( '.madacommerce-contact-cart__summary' )
			.replaceWith( createSummary( selection ) );
		return;
	}

	const active = content.ownerDocument.activeElement;
	const focused =
		active && content.contains( active ) && active.dataset.control
			? {
					key: active.closest( '[data-key]' )?.dataset.key,
					control: active.dataset.control,
				}
			: null;

	content.replaceChildren();

	if ( problem ) {
		const notice = element(
			'p',
			'madacommerce-contact-cart__notice',
			__(
				'Your previous selection could not be read, so it was emptied. Add the products again.',
				'mada-commerce'
			)
		);
		notice.setAttribute( 'role', 'status' );
		content.append( notice );
	}

	if ( selection.items.length === 0 ) {
		const empty = element(
			'p',
			'madacommerce-contact-cart__empty',
			__( 'Your selection is empty.', 'mada-commerce' )
		);
		empty.tabIndex = -1;
		content.append( empty );
		if ( config.shopUrl ) {
			const link = element(
				'a',
				'madacommerce-contact-cart__shop-link',
				__( 'Browse the products', 'mada-commerce' )
			);
			link.href = config.shopUrl;
			content.append( link );
		}
		return;
	}

	const items = element( 'ul', 'madacommerce-contact-cart__items' );
	selection.items.forEach( ( item ) => {
		const line = createLine( item );
		fillLine( line, item );
		items.append( line );
	} );
	content.append( items, createSummary( selection ) );

	if ( focused ) {
		items
			.querySelector(
				`[data-key="${ focused.key }"] [data-control="${ focused.control }"]`
			)
			?.focus();
	}
}

/**
 * Reads the quantity typed by the buyer.
 *
 * @param {string} value Value of the field.
 * @return {number|null} Whole number, or null when the field holds none.
 */
function typedQuantity( value ) {
	return /^\s*\d+\s*$/.test( value ) ? Number( value ) : null;
}

/**
 * Starts a contact cart: its quantity fields, its "Remove" buttons, its sending area, and the messages announced
 * after them.
 *
 * @param {HTMLElement} container Contact cart.
 * @param {Object}      store     Selection store.
 * @param {Object}      config    Public configuration.
 */
function initContactCart( container, store, config ) {
	let content = container.querySelector( '[data-madacommerce-cart-content]' );
	if ( ! content ) {
		content = element( 'div', 'madacommerce-contact-cart__content' );
		content.dataset.madacommerceCartContent = '';
		container.prepend( content );
	}

	// Outside the content drawn again, so that screen readers announce only the message, and the buyer keeps
	// the focus on the channel chosen.
	const send = createSendArea( config );
	const status = element( 'p', 'madacommerce-contact-cart__status' );
	status.setAttribute( 'role', 'status' );
	content.after( send, status );
	const announce = ( message ) => {
		status.textContent = message;
	};

	const itemOf = ( control ) => {
		const key = control.closest( '[data-key]' )?.dataset.key;
		return store
			.read()
			.selection.items.find( ( item ) => lineKey( item ) === key );
	};

	content.addEventListener( 'change', ( event ) => {
		const input = event.target;
		if ( input.dataset?.control !== 'quantity' ) {
			return;
		}
		const item = itemOf( input );
		if ( ! item ) {
			return;
		}

		const quantity = typedQuantity( input.value );
		if ( quantity === null ) {
			input.value = String( item.quantity );
			announce(
				sprintf(
					/* translators: %d: largest quantity. */
					__( 'Enter a whole number from 1 to %d.', 'mada-commerce' ),
					MAX_QUANTITY
				)
			);
			return;
		}

		if ( quantity < 1 ) {
			announce(
				__(
					'The quantity is at least 1. Use "Remove" to take the product out of your selection.',
					'mada-commerce'
				)
			);
		} else if ( quantity > MAX_QUANTITY ) {
			announce(
				sprintf(
					/* translators: %d: largest quantity. */
					__( 'The quantity is at most %d.', 'mada-commerce' ),
					MAX_QUANTITY
				)
			);
		} else {
			announce( '' );
		}

		store.setQuantity( lineKey( item ), quantity );
		// Brought back within the limits, or unchanged: the field shows the quantity kept.
		const kept = itemOf( input );
		if ( kept ) {
			input.value = String( kept.quantity );
		}
	} );

	content.addEventListener( 'click', ( event ) => {
		const button = event.target.closest?.( '[data-control="remove"]' );
		if ( ! button || ! content.contains( button ) ) {
			return;
		}
		const item = itemOf( button );
		if ( ! item ) {
			return;
		}

		// The focus moves to the "Remove" button of the next line, of the previous one, or to the empty selection.
		const line = button.closest( '[data-key]' );
		const neighbour = (
			line.nextElementSibling ?? line.previousElementSibling
		)?.dataset.key;

		store.remove( lineKey( item ) );
		announce(
			sprintf(
				/* translators: %s: product name, with its variation. */
				__( '%s removed from your selection.', 'mada-commerce' ),
				lineName( item )
			)
		);

		const target = neighbour
			? content.querySelector(
					`[data-key="${ neighbour }"] [data-control="remove"]`
				)
			: content.querySelector( '.madacommerce-contact-cart__empty' );
		target?.focus();
	} );

	initSendArea( send, store, config, announce );
	renderContactCart( container, store.read(), config );
}

/**
 * Starts every contact cart of the page.
 *
 * @param {Document|Element} root   Part of the page.
 * @param {Object}           store  Selection store.
 * @param {Object}           config Public configuration.
 */
export function initContactCarts( root, store, config ) {
	const containers = [
		...root.querySelectorAll( '[data-madacommerce-contact-cart]' ),
	];
	if ( containers.length === 0 ) {
		return;
	}

	containers.forEach( ( container ) =>
		initContactCart( container, store, config )
	);
	// The buyer was told: an unreadable selection is now replaced by an empty one.
	store.clearUnreadable();

	store.subscribe( ( selection ) =>
		containers.forEach( ( container ) =>
			renderContactCart( container, { selection, problem: null }, config )
		)
	);
}
