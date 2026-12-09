/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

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
 * Shows the selection in a contact cart.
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
		content.append(
			element(
				'p',
				'madacommerce-contact-cart__empty',
				__( 'Your selection is empty.', 'mada-commerce' )
			)
		);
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

	const list = element( 'ul', 'madacommerce-contact-cart__items' );
	selection.items.forEach( ( item ) => {
		const line = element( 'li', 'madacommerce-contact-cart__item' );
		const name = element(
			'a',
			'madacommerce-contact-cart__name',
			item.name
		);
		name.href = item.url;
		line.append( name );
		if ( item.variation_label ) {
			line.append(
				element(
					'span',
					'madacommerce-contact-cart__variation',
					item.variation_label
				)
			);
		}
		line.append(
			element(
				'span',
				'madacommerce-contact-cart__quantity',
				/* translators: %d: quantity. */
				sprintf( __( 'Quantity: %d', 'mada-commerce' ), item.quantity )
			)
		);
		list.append( line );
	} );
	content.append( list );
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

	const state = store.read();
	containers.forEach( ( container ) =>
		renderContactCart( container, state, config )
	);
	// The buyer was told: an unreadable selection is now replaced by an empty one.
	store.clearUnreadable();

	store.subscribe( ( selection ) =>
		containers.forEach( ( container ) =>
			renderContactCart( container, { selection, problem: null }, config )
		)
	);
}
