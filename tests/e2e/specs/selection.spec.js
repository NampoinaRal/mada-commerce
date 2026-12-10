/**
 * The buyer's path on the public site: from the catalogue to the contact cart.
 */
const { test, expect, expectNoHorizontalScroll } = require( '../fixtures' );

const feedbackOf = ( scope ) => scope.getByRole( 'status' );
const quantityOf = ( page, name ) =>
	page.getByRole( 'spinbutton', { name: `Quantity: ${ name }` } );
// The button of the product shown, not those of the related products.
const productForm = ( page ) =>
	page.locator( '.madacommerce-add-to-selection.is-single' );
const addButton = ( page ) =>
	productForm( page ).getByRole( 'button', {
		name: 'Add to my selection',
		exact: true,
	} );

test.describe( 'Selection', () => {
	test.beforeEach( async ( { page } ) => {
		// Each test starts with an empty selection.
		await page.goto( '/' );
		await page.evaluate( () => window.localStorage.clear() );
	} );

	test( 'the shop lists prices and adds a simple product', async ( {
		page,
		catalog,
		productCard,
	} ) => {
		await page.goto( '/shop/' );

		const simple = productCard( catalog.simple.name );
		await expect( simple ).toContainText( '15 000 Ar' );
		await expect( productCard( catalog.onRequest.name ) ).not.toContainText(
			'Ar'
		);
		await expect(
			productCard( catalog.variable.name ).getByRole( 'link', {
				name: `Choose options: ${ catalog.variable.name }`,
			} )
		).toBeVisible();

		const button = simple.getByRole( 'button', {
			name: `Add to my selection: ${ catalog.simple.name }`,
		} );
		await expect( button ).toBeVisible();
		await button.click();
		await expect( feedbackOf( simple ) ).toHaveText(
			`1 × ${ catalog.simple.name } added to your selection. See my selection`
		);
		await expectNoHorizontalScroll( page );

		await feedbackOf( simple )
			.getByRole( 'link', { name: 'See my selection' } )
			.click();
		await expect( quantityOf( page, catalog.simple.name ) ).toHaveValue(
			'1'
		);
	} );

	test( 'a product page adds the chosen quantity', async ( {
		page,
		catalog,
	} ) => {
		await page.goto( catalog.simple.url );

		await page.getByRole( 'spinbutton', { name: 'Quantity' } ).fill( '3' );
		await addButton( page ).click();
		await expect( feedbackOf( productForm( page ) ) ).toContainText(
			`3 × ${ catalog.simple.name } added to your selection.`
		);
		await expectNoHorizontalScroll( page );

		// Added again: the quantities add up on one line.
		await page.getByRole( 'spinbutton', { name: 'Quantity' } ).fill( '2' );
		await page
			.getByRole( 'spinbutton', { name: 'Quantity' } )
			.press( 'Enter' );
		await expect( feedbackOf( productForm( page ) ) ).toContainText(
			`2 × ${ catalog.simple.name }`
		);

		await feedbackOf( productForm( page ) )
			.getByRole( 'link', { name: 'See my selection' } )
			.click();
		const lines = page.locator( '.madacommerce-contact-cart__item' );
		await expect( lines ).toHaveCount( 1 );
		await expect( quantityOf( page, catalog.simple.name ) ).toHaveValue(
			'5'
		);
	} );

	test( 'a variable product adds the chosen variation', async ( {
		page,
		catalog,
	} ) => {
		await page.goto( catalog.variable.url );
		const add = addButton( page );
		const feedback = feedbackOf( productForm( page ) );

		await add.click();
		await expect( feedback ).toHaveText(
			'Choose the options of the product first.'
		);

		await page.getByLabel( 'Size' ).selectOption( 'S' );
		await expect(
			page.locator( '.woocommerce-variation-price' )
		).toContainText( '30 000 Ar' );
		await add.click();
		await expect( feedback ).toContainText(
			`1 × ${ catalog.variable.name } (Size: S) added to your selection.`
		);

		await page.getByLabel( 'Size' ).selectOption( 'XL' );
		await expect(
			page.locator( '.woocommerce-variation-price' )
		).not.toContainText( 'Ar' );
		await add.click();
		await expect( feedback ).toContainText( '(Size: XL)' );
		await expectNoHorizontalScroll( page );

		await feedbackOf( productForm( page ) )
			.getByRole( 'link', { name: 'See my selection' } )
			.click();
		const lines = page.locator( '.madacommerce-contact-cart__item' );
		await expect( lines ).toHaveCount( 2 );
		await expect( lines.nth( 0 ) ).toContainText( 'Size: S' );
		await expect( lines.nth( 1 ) ).toContainText( 'Size: XL' );
		await expectNoHorizontalScroll( page );
	} );

	test( 'the header counter follows the selection and leads to it', async ( {
		page,
		catalog,
	} ) => {
		await page.goto( catalog.simple.url );
		// The counter of the header, or of the bar at the bottom of phone screens.
		const counter = page
			.locator( '[data-madacommerce-selection-count]:visible' )
			.first();
		await expect( counter ).toHaveAccessibleName(
			'My selection, 0 articles'
		);

		await page.getByRole( 'spinbutton', { name: 'Quantity' } ).fill( '4' );
		await addButton( page ).click();
		await expect( counter ).toHaveAccessibleName(
			'My selection, 4 articles'
		);
		await expect( page.getByText( /\d+ items?/ ) ).toHaveCount( 0 );

		await counter.click();
		await expect( page ).toHaveURL( /\/my-selection\/$/ );
		await expect( quantityOf( page, catalog.simple.name ) ).toHaveValue(
			'4'
		);
	} );

	test( 'the contact cart changes quantities, removes lines and adds up prices', async ( {
		page,
		catalog,
		productCard,
	} ) => {
		await page.goto( '/shop/' );
		for ( const name of [ catalog.simple.name, catalog.onRequest.name ] ) {
			const card = productCard( name );
			await card
				.getByRole( 'button', {
					name: `Add to my selection: ${ name }`,
				} )
				.click();
			await expect( feedbackOf( card ) ).toContainText( 'added' );
		}

		await page.goto( '/my-selection/' );
		const cart = page.locator( '.madacommerce-contact-cart' );
		const lines = cart.locator( '.madacommerce-contact-cart__item' );
		await expect( lines ).toHaveCount( 2 );
		await expect( lines.nth( 0 ) ).toContainText( 'Unit price: 15 000 Ar' );
		await expect( lines.nth( 1 ) ).not.toContainText( 'Ar' );
		// A line without a fixed price: no total.
		await expect( cart ).not.toContainText( 'Total' );
		await expectNoHorizontalScroll( page );

		const quantity = quantityOf( page, catalog.simple.name );
		await quantity.fill( '3' );
		await quantity.press( 'Enter' );
		await expect( lines.nth( 0 ) ).toContainText( 'Subtotal: 45 000 Ar' );
		await expect( quantity ).toBeFocused();

		const remove = cart.getByRole( 'button', {
			name: `Remove: ${ catalog.onRequest.name }`,
		} );
		await remove.click();
		await expect( cart.getByRole( 'status' ) ).toHaveText(
			`${ catalog.onRequest.name } removed from your selection.`
		);
		await expect( lines ).toHaveCount( 1 );
		await expect( cart ).toContainText( 'Total: 45 000 Ar' );
		await expect( cart ).toContainText( 'Prices are indicative' );
		await expectNoHorizontalScroll( page );

		// Kept after a reload, and in the header counter.
		await page.reload();
		await expect( quantity ).toHaveValue( '3' );
		await expect(
			page
				.locator( '[data-madacommerce-selection-count]:visible' )
				.first()
		).toHaveAccessibleName( 'My selection, 3 articles' );

		await cart
			.getByRole( 'button', { name: `Remove: ${ catalog.simple.name }` } )
			.click();
		await expect(
			page.getByText( 'Your selection is empty.' )
		).toBeFocused();
	} );

	test( 'the pages of the WooCommerce cart are not offered', async ( {
		page,
	} ) => {
		await page.goto( '/shop/' );

		await expect(
			page.getByRole( 'link', { name: 'Cart', exact: true } )
		).toHaveCount( 0 );
		await expect(
			page.getByRole( 'link', { name: 'Checkout', exact: true } )
		).toHaveCount( 0 );
	} );

	test( 'WooCommerce cart pages lead to the contact cart', async ( {
		page,
	} ) => {
		await page.goto( '/cart/' );

		await expect( page ).toHaveURL( /\/my-selection\/$/ );
		await expect(
			page.getByText( 'Your selection is empty.' )
		).toBeVisible();
		await expectNoHorizontalScroll( page );
	} );
} );
