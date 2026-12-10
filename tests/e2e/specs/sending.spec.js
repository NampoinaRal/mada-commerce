/**
 * The buyer sends the selection to the shop: WhatsApp, Messenger, or no channel set up.
 */
const { test, expect, expectNoHorizontalScroll } = require( '../fixtures' );
const { SHOP_SETTINGS, saveShopSettings } = require( '../wp-cli' );

const { whatsapp, messenger } = SHOP_SETTINGS.contact_channels;
const INTRO = `Hello, I would like information about these products from ${ SHOP_SETTINGS.shop_name }:`;
const NEW_TAB = ' (opens in a new tab)';

test.describe( 'Sending the selection', () => {
	test.beforeEach( async ( { page, context, catalog, productCard } ) => {
		// WhatsApp and Messenger are not opened for real.
		await context.route( /^https:\/\/(wa\.me|m\.me)\//, ( route ) =>
			route.fulfill( {
				contentType: 'text/html',
				body: '<title>Channel</title><p>Channel</p>',
			} )
		);

		await page.goto( '/' );
		await page.evaluate( () => window.localStorage.clear() );
		await page.goto( '/shop/' );
		for ( const name of [ catalog.simple.name, catalog.onRequest.name ] ) {
			const card = productCard( name );
			await card
				.getByRole( 'button', {
					name: `Add to my selection: ${ name }`,
				} )
				.click();
			await expect( card.getByRole( 'status' ) ).toContainText( 'added' );
		}
		await page.goto( '/my-selection/' );
	} );

	test( 'WhatsApp opens with the summary pre-filled, and the selection stays', async ( {
		page,
		catalog,
	} ) => {
		const link = page.getByRole( 'link', {
			name: `Send on WhatsApp${ NEW_TAB }`,
		} );
		await expect( link ).toBeVisible();
		await expectNoHorizontalScroll( page );

		const popup = page.waitForEvent( 'popup' );
		await link.click();
		const tab = await popup;

		const url = new URL( tab.url() );
		expect( url.origin + url.pathname ).toBe(
			`https://wa.me/${ whatsapp.phone }`
		);
		const text = url.searchParams.get( 'text' );
		expect(
			text.startsWith( `${ INTRO }\n\n1. ${ catalog.simple.name }` )
		).toBe( true );
		expect( text ).toContain(
			`2. ${ catalog.onRequest.name }\n   Quantity: 1\n`
		);
		expect( text ).toContain( 'Unit price: 15 000 Ar' );
		// A product without a fixed price: no total.
		expect( text ).not.toContain( 'Total' );

		await expect(
			page.locator( '.madacommerce-contact-cart__status' )
		).toContainText( 'WhatsApp opens with your message.' );
		await expect(
			page.locator( '.madacommerce-contact-cart__item' )
		).toHaveCount( 2 );
	} );

	test( 'Messenger opens and the summary is in the clipboard', async ( {
		page,
		context,
		catalog,
	} ) => {
		await context.grantPermissions( [
			'clipboard-read',
			'clipboard-write',
		] );

		const popup = page.waitForEvent( 'popup' );
		await page
			.getByRole( 'link', { name: `Send on Messenger${ NEW_TAB }` } )
			.click();
		expect( ( await popup ).url() ).toBe( `${ messenger.url }` );

		await page.bringToFront();
		await expect(
			page.locator( '.madacommerce-contact-cart__status' )
		).toHaveText(
			'Your summary was copied. Paste it in the conversation to send your request to the shop.'
		);
		const copied = await page.evaluate( () =>
			window.navigator.clipboard.readText()
		);
		expect( copied.startsWith( INTRO ) ).toBe( true );
		expect( copied ).toContain( catalog.simple.name );
		expect( copied ).toContain( catalog.onRequest.name );
		await expect(
			page.locator( '.madacommerce-contact-cart__item' )
		).toHaveCount( 2 );
	} );

	test.describe( 'without a contact channel', () => {
		test.beforeAll( () =>
			saveShopSettings( {
				whatsapp: { ...whatsapp, enabled: false },
				messenger: { ...messenger, enabled: false },
			} )
		);
		test.afterAll( () => saveShopSettings() );

		test( 'the cart stays usable and explains why it cannot be sent', async ( {
			page,
			catalog,
		} ) => {
			const send = page.getByRole( 'button', {
				name: 'Send my selection',
			} );
			await expect( send ).toBeDisabled();
			await expect(
				page.locator( '.madacommerce-contact-cart' )
			).toContainText(
				'The shop has not set up a way to contact it yet.'
			);
			await expect(
				page.getByRole( 'link', { name: /^Send on/ } )
			).toHaveCount( 0 );

			const quantity = page.getByRole( 'spinbutton', {
				name: `Quantity: ${ catalog.simple.name }`,
			} );
			await quantity.fill( '2' );
			await quantity.press( 'Enter' );
			await expect(
				page.locator( '.madacommerce-contact-cart__item' ).first()
			).toContainText( 'Subtotal: 30 000 Ar' );
			await expectNoHorizontalScroll( page );
		} );
	} );
} );
