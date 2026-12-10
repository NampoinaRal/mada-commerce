/**
 * External dependencies
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, waitFor, within } from '@testing-library/dom';
import userEvent from '@testing-library/user-event';

/**
 * Internal dependencies
 */
import { initContactCarts } from '../contact-cart';
import { buildMessage, whatsappUrl } from '../message';
import { createSelectionStore } from '../store';

const SHOP = 'https://tsena.example/';
const PHONE = '261340000000';
const MESSENGER = 'https://m.me/tsena';
const TEMPLATE = {
	intro: 'Hello, I would like information about these products from Tsena:',
	closing: '',
};
const BOTH = {
	whatsapp: { phone: PHONE },
	messenger: { url: MESSENGER },
};
const line = ( changes = {} ) => ( {
	product_id: 5,
	variation_id: null,
	variation_label: '',
	name: 'Lamba mena',
	quantity: 2,
	price_type: 'fixed',
	unit_price: '15000',
	url: 'https://tsena.example/product/lamba/',
	...changes,
} );

const start = ( { channels = BOTH, items = [ line() ] } = {} ) => {
	document.body.innerHTML =
		'<div data-madacommerce-contact-cart><div data-madacommerce-cart-content></div></div>';
	const store = createSelectionStore( { shop: SHOP } );
	items.forEach( ( item ) => store.add( item ) );
	const config = { channels, message: TEMPLATE };
	initContactCarts( document, store, config );
	return {
		store,
		view: within( document.body ),
		message: () => buildMessage( store.read().selection, TEMPLATE ),
	};
};
// After `userEvent.setup()`, which puts its own clipboard in place.
const refuseClipboard = () =>
	Object.defineProperty( window.navigator, 'clipboard', {
		value: { writeText: () => Promise.reject( new Error( 'denied' ) ) },
		configurable: true,
	} );
const link = ( view, name ) =>
	view.getByRole( 'link', { name: `${ name } (opens in a new tab)` } );

beforeEach( () => {
	window.localStorage.clear();
	// jsdom does not open links.
	document.addEventListener( 'click', ( event ) => event.preventDefault() );
} );

afterEach( () => {
	delete document.execCommand;
	delete window.navigator.clipboard;
} );

describe( 'Sending the selection', () => {
	it( 'offers the channels of the shop, in new tabs', () => {
		const { view, message } = start();

		const whatsapp = link( view, 'Send on WhatsApp' );
		expect( whatsapp ).toHaveAttribute(
			'href',
			whatsappUrl( PHONE, message() )
		);
		expect( whatsapp ).toHaveAttribute( 'target', '_blank' );
		expect( whatsapp.rel ).toContain( 'noopener' );
		expect( link( view, 'Send on Messenger' ) ).toHaveAttribute(
			'href',
			MESSENGER
		);
	} );

	it( 'offers only the channels the shop set up', () => {
		const { view } = start( {
			channels: { messenger: { url: MESSENGER } },
		} );

		expect( link( view, 'Send on Messenger' ) ).toBeVisible();
		expect( view.queryByText( 'Send on WhatsApp' ) ).toBeNull();
	} );

	it( 'explains why the selection cannot be sent without a channel, and keeps the cart usable', () => {
		const { view, store } = start( { channels: {} } );

		const button = view.getByRole( 'button', {
			name: 'Send my selection',
		} );
		expect( button ).toBeDisabled();
		expect( button ).toHaveAccessibleDescription(
			/has not set up a way to contact it/
		);
		expect( view.queryByRole( 'link', { name: /Send on/ } ) ).toBeNull();

		fireEvent.change( view.getByRole( 'spinbutton' ), {
			target: { value: '3' },
		} );
		expect( store.read().selection.items[ 0 ].quantity ).toBe( 3 );
	} );

	it( 'disables the channels while the selection is empty', async () => {
		const user = userEvent.setup();
		const { view } = start();

		await user.click( view.getByRole( 'button', { name: /^Remove/ } ) );

		expect(
			view.getByRole( 'button', { name: 'Send on WhatsApp' } )
		).toBeDisabled();
		expect(
			view.getByRole( 'button', { name: 'Send on Messenger' } )
		).toBeDisabled();
		expect( view.queryByRole( 'link', { name: /Send on/ } ) ).toBeNull();
	} );

	it( 'pre-fills WhatsApp with the selection as it is now, and keeps it', async () => {
		const user = userEvent.setup();
		const { view, store, message } = start();

		fireEvent.change( view.getByRole( 'spinbutton' ), {
			target: { value: '4' },
		} );
		const whatsapp = link( view, 'Send on WhatsApp' );
		expect( decodeURIComponent( whatsapp.href ) ).toContain(
			'Quantity: 4'
		);

		await user.click( whatsapp );

		expect( whatsapp ).toHaveAttribute(
			'href',
			whatsappUrl( PHONE, message() )
		);
		expect( view.getByRole( 'status' ) ).toHaveTextContent(
			'WhatsApp opens with your message.'
		);
		expect( store.read().selection.items ).toHaveLength( 1 );
	} );

	it( 'copies the summary for Messenger and invites the buyer to paste it', async () => {
		const user = userEvent.setup();
		document.execCommand = vi.fn( () => true );
		const { view, store } = start();
		const messenger = link( view, 'Send on Messenger' );

		await user.click( messenger );

		expect( document.execCommand ).toHaveBeenCalledWith( 'copy' );
		await waitFor( () =>
			expect( view.getByRole( 'status' ) ).toHaveTextContent(
				'Your summary was copied. Paste it in the conversation to send your request to the shop.'
			)
		);
		expect( messenger ).toHaveFocus();
		expect(
			view.queryByRole( 'textbox', { name: 'Summary of your selection' } )
		).toBeNull();
		expect( store.read().selection.items ).toHaveLength( 1 );
		// The temporary field is gone.
		expect( document.querySelectorAll( 'textarea' ) ).toHaveLength( 1 );
	} );

	it( 'uses the clipboard of the browser when the immediate copy fails', async () => {
		const user = userEvent.setup();
		document.execCommand = vi.fn( () => false );
		const writeText = vi.fn( () => Promise.resolve() );
		Object.defineProperty( window.navigator, 'clipboard', {
			value: { writeText },
			configurable: true,
		} );
		const { view, message } = start();

		await user.click( link( view, 'Send on Messenger' ) );

		expect( writeText ).toHaveBeenCalledWith( message() );
		await waitFor( () =>
			expect( view.getByRole( 'status' ) ).toHaveTextContent(
				'Your summary was copied.'
			)
		);
	} );

	it( 'shows the summary to copy by hand when the copy fails', async () => {
		const user = userEvent.setup();
		refuseClipboard();
		const { view, message } = start();

		await user.click( link( view, 'Send on Messenger' ) );

		const summary = await view.findByRole( 'textbox', {
			name: 'Summary of your selection',
		} );
		expect( summary ).toHaveValue( message() );
		expect( summary ).toHaveAttribute( 'readonly' );
		expect( view.getByRole( 'status' ) ).toHaveTextContent(
			'could not be copied automatically. Copy it below'
		);

		// The summary follows the changes.
		fireEvent.change( view.getByRole( 'spinbutton' ), {
			target: { value: '5' },
		} );
		expect( summary.value ).toContain( 'Quantity: 5' );

		// Tried again: still refused, the text is selected for the buyer.
		await user.click(
			view.getByRole( 'button', { name: 'Copy the summary' } )
		);
		await waitFor( () => expect( summary ).toHaveFocus() );
		expect( view.getByRole( 'status' ) ).toHaveTextContent(
			'It is selected'
		);
	} );

	it( 'shortens a long WhatsApp message and copies the full summary', async () => {
		const user = userEvent.setup();
		document.execCommand = vi.fn( () => true );
		const items = Array.from( { length: 40 }, ( _, index ) =>
			line( {
				product_id: 100 + index,
				name: `Product number ${ index + 1 }`,
			} )
		);
		const { view, message } = start( { items } );
		const whatsapp = link( view, 'Send on WhatsApp' );

		await user.click( whatsapp );

		const prefilled = new URL( whatsapp.href ).searchParams.get( 'text' );
		expect( prefilled ).toMatch( /… and \d+ other products\.$/ );
		expect( prefilled.length ).toBeLessThan( message().length );
		await waitFor( () =>
			expect( view.getByRole( 'status' ) ).toHaveTextContent(
				'The full summary was copied'
			)
		);
		expect(
			view.getByRole( 'textbox', { name: 'Summary of your selection' } )
		).toHaveValue( message() );
	} );

	it( 'hides the summary once the selection is empty', async () => {
		const user = userEvent.setup();
		refuseClipboard();
		const { view } = start();
		await user.click( link( view, 'Send on Messenger' ) );
		await view.findByRole( 'textbox', {
			name: 'Summary of your selection',
		} );

		await user.click( view.getByRole( 'button', { name: /^Remove/ } ) );

		expect(
			view.queryByRole( 'textbox', { name: 'Summary of your selection' } )
		).toBeNull();
	} );
} );
