/**
 * Emails followed through their links, in Mailpit: the invitation of a Collaborator and the WordPress email that sets
 * the password of the new account, a resent invitation, and the confirmation of a new email address. Needs Mailpit
 * (bin/mailpit.sh start); skipped without it.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { emailsTo, linkIn, mailpitRuns, waitForEmail } = require( '../mailpit' );
const { wp } = require( '../wp-cli' );

const OWNER_PASSWORD = 'Owner-E2E-2026!';
const PASSWORD = 'Collaborator-E2E-2026!';

// A visitor: the stored administrator session is left out.
test.use( { storageState: { cookies: [], origins: [] } } );

/**
 * An address no earlier run used.
 *
 * @param {string} name Start of the address.
 * @return {string} The address.
 */
function uniqueEmail( name ) {
	return `${ name }-${ Date.now() }@tsena.mg`;
}

/**
 * Creates an active Owner and signs in through the API.
 *
 * @param {import('@playwright/test').APIRequestContext} request Request context.
 * @return {Promise<{email: string, api: (method: string, route: string, options?: Object) => Promise<import('@playwright/test').APIResponse>}>} The Owner's address, and a function sending API requests as them.
 */
async function signedInOwner( request ) {
	const email = uniqueEmail( 'owner' );
	wp(
		`user create ${ email.split( '@' )[ 0 ] } ${ email } --role=subscriber --user_pass='${ OWNER_PASSWORD }'`
	);
	wp(
		`eval '\\MadaCommerce\\Plugin::instance()->members()->save( get_user_by( "email", "${ email }" )->ID, "owner", "active" );'`
	);

	const login = await request.post(
		'/?rest_route=/madacommerce/v1/auth/login',
		{ data: { email, password: OWNER_PASSWORD } }
	);
	expect( login.status() ).toBe( 200 );
	const token = ( await login.json() ).data.access_token;

	const api = ( method, route, options = {} ) =>
		request.fetch( `/?rest_route=/madacommerce/v1${ route }`, {
			method,
			...options,
			headers: {
				Authorization: `Bearer ${ token }`,
				...( options.headers || {} ),
			},
		} );

	return { email, api };
}

/**
 * Logs in on the WordPress login screen.
 *
 * @param {import('@playwright/test').Page} page     Page showing the login form.
 * @param {string}                          email    Address.
 * @param {string}                          password Password.
 */
async function logIn( page, email, password ) {
	await page.locator( '#user_login' ).fill( email );
	await page.locator( '#user_pass' ).fill( password );
	await page.getByRole( 'button', { name: 'Log In' } ).click();
}

test.describe( 'Emails and their links', () => {
	test.beforeAll( async ( {}, testInfo ) => {
		// Admin pages: the theme and the screen size make no difference.
		test.skip(
			testInfo.project.name !== 'twentytwentyfive-desktop',
			'Run once.'
		);
		test.skip( ! ( await mailpitRuns() ), 'Mailpit is not running.' );
	} );

	test( 'the invited person creates an account, sets a password and joins the shop', async ( {
		page,
		request,
	} ) => {
		const { api } = await signedInOwner( request );
		const email = uniqueEmail( 'soa' );

		// The Owner invites from the app.
		const invitation = await api( 'POST', '/invitations', {
			data: { email },
		} );
		expect( invitation.status() ).toBe( 201 );
		expect( ( await invitation.json() ).data.email_sent ).toBe( true );

		// The invitation email, and its link.
		const invited = await waitForEmail(
			email,
			'You are invited to manage'
		);
		const acceptance = linkIn( invited, /action=madacommerce_invitation/ );
		await page.goto( acceptance );
		await expect(
			page.getByRole( 'heading', { name: 'Create your account' } )
		).toBeVisible();
		await page.getByLabel( 'First name' ).fill( 'Soa' );
		await page.getByLabel( 'Last name' ).fill( 'Rabe' );
		await page.getByRole( 'button', { name: 'Create my account' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Check your inbox' } )
		).toBeVisible();

		// The WordPress email that sets the password.
		const details = await waitForEmail( email, 'Login Details' );
		await page.goto( linkIn( details, /action=rp/ ) );
		// The page asks the server for a suggested password and fills it in: replace it once it is there.
		await expect( page.locator( '#pass1' ) ).not.toHaveValue( '' );
		await page.locator( '#pass1' ).fill( PASSWORD );
		await expect( page.locator( '#pass1' ) ).toHaveValue( PASSWORD );
		await page.getByRole( 'button', { name: 'Save Password' } ).click();
		await expect(
			page.getByText( 'Your password has been reset' )
		).toBeVisible();

		// The invitation link again, then logging in.
		await page.goto( acceptance );
		await page.getByRole( 'link', { name: 'Log in', exact: true } ).click();
		await logIn( page, email, PASSWORD );
		await expect(
			page.getByRole( 'heading', { name: 'Join the shop' } )
		).toBeVisible();
		await page
			.getByRole( 'button', { name: 'Accept the invitation' } )
			.click();

		// A Collaborator, in the shop's admin.
		await expect( page ).toHaveURL( /page=madacommerce/ );
		const members = await api(
			'GET',
			`/users&search=${ encodeURIComponent( email ) }`
		);
		const [ member ] = ( await members.json() ).data;
		expect( member ).toMatchObject( {
			email,
			role: 'collaborator',
			status: 'active',
		} );
	} );

	test( 'a resent invitation has a new link, and the old one stops working', async ( {
		page,
		request,
	} ) => {
		const { api } = await signedInOwner( request );
		const email = uniqueEmail( 'hery' );

		const invitation = await api( 'POST', '/invitations', {
			data: { email },
		} );
		expect( invitation.status() ).toBe( 201 );
		const { id } = ( await invitation.json() ).data;
		const first = linkIn(
			await waitForEmail( email, 'You are invited to manage' ),
			/action=madacommerce_invitation/
		);

		const resent = await api( 'POST', `/invitations/${ id }/resend` );
		expect( resent.status() ).toBe( 200 );
		expect( ( await resent.json() ).data.email_sent ).toBe( true );
		const emails = await emailsTo( email, 'You are invited to manage', 2 );
		const second = linkIn( emails[ 0 ], /action=madacommerce_invitation/ );
		expect( second ).not.toBe( first );

		await page.goto( first );
		await expect(
			page.getByRole( 'heading', { name: 'Invitation unavailable' } )
		).toBeVisible();

		await page.goto( second );
		await expect(
			page.getByRole( 'heading', { name: 'Create your account' } )
		).toBeVisible();
	} );

	test( 'a new email address is confirmed by its link', async ( {
		page,
		request,
	} ) => {
		const { email, api } = await signedInOwner( request );
		const newEmail = uniqueEmail( 'owner-new' );

		// The change, from the app's profile screen.
		const etag = ( await api( 'GET', '/users/me' ) ).headers().etag;
		const change = await api( 'PATCH', '/users/me', {
			headers: { 'If-Match': etag },
			data: { email: newEmail },
		} );
		expect( change.status() ).toBe( 200 );
		expect( ( await change.json() ).data ).toMatchObject( {
			email,
			pending_email: newEmail,
		} );

		// The link of the email sent to the new address, opened while logged in.
		const changeEmail = await waitForEmail(
			newEmail,
			'Email change request'
		);
		const confirmation = linkIn( changeEmail, /newuseremail=/ );
		await page.goto( '/wp-login.php' );
		await logIn( page, email, OWNER_PASSWORD );
		await page.goto( confirmation );
		await expect( page ).toHaveURL( /profile\.php/ );

		const profile = await ( await api( 'GET', '/users/me' ) ).json();
		expect( profile.data ).toMatchObject( {
			email: newEmail,
			pending_email: null,
		} );
	} );
} );
