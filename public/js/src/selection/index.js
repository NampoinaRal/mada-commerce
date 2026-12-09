/**
 * WordPress dependencies
 */
import domReady from '@wordpress/dom-ready';

/**
 * Internal dependencies
 */
import { initAddToSelection } from './add-to-selection';
import { initContactCarts } from './contact-cart';
import { updateCounters } from './counter';
import { createSelectionStore } from './store';
import './style.scss';

domReady( () => {
	const config = window.madaCommercePublic ?? {};
	const store = createSelectionStore( { shop: config.shop ?? '' } );
	const refresh = ( selection ) => updateCounters( document, selection );

	refresh( store.read().selection );
	store.subscribe( refresh );
	initContactCarts( document, store, config );
	initAddToSelection( document, store, config );

	// A page restored from the back-forward cache shows the selection as it was when the buyer left it.
	window.addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) {
			refresh( store.read().selection );
		}
	} );
} );
