/**
 * The invitation of a Collaborator, followed through its emails: the invitation, then the WordPress email that sets
 * the password of the new account. Needs Mailpit (bin/mailpit.sh start); skipped without it.
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { linkIn, mailpitRuns, waitForEmail } = require( '../mailpit' );
const { wp } = require( '../wp-cli' );

const OWNER = { email: 'owner-e2e@tsena.mg', password: 'Owner-E2E-2026!' };
const PASSWORD = 'Collaborator-E2E-2026!';

// A visitor: the stored administrator session is left out.
test.use( { storageState: { cookies: [], origins: [] } } );

test.describe( 'Inviting a Collaborator', () => {
	test.beforeAll( async ( {}, testInfo ) => {
		// Admin pages: the theme and the screen size make no difference.
		test.skip(
			testInfo.project.name !== 'twentytwentyfive-desktop',
			'Run once.'
		);
		test.skip( ! ( await mailpitRuns() ), 'Mailpit is not running.' );

		// The Owner of an earlier run, if any.
		wp(
			`eval 'require_once ABSPATH . "wp-admin/includes/user.php"; $owner = get_user_by( "email", "${ OWNER.email }" ); if ( $owner ) { wp_delete_user( $owner->ID ); }'`
		);
		wp(
			`user create owner-e2e ${ OWNER.email } --role=subscriber --user_pass='${ OWNER.password }'`
		);
		wp(
			`eval '\\MadaCommerce\\Plugin::instance()->members()->save( get_user_by( "email", "${ OWNER.email }" )->ID, "owner", "active" );'`
		);
	} );

	test( 'the invited person creates an account, sets a password and joins the shop', async ( {
		page,
		request,
	} ) => {
		const email = `soa-${ Date.now() }@tsena.mg`;

		// The Owner invites from the app.
		const login = await request.post(
			'/?rest_route=/madacommerce/v1/auth/login',
			{ data: { email: OWNER.email, password: OWNER.password } }
		);
		expect( login.status() ).toBe( 200 );
		const token = ( await login.json() ).data.access_token;
		const invitation = await request.post(
			'/?rest_route=/madacommerce/v1/invitations',
			{
				headers: { Authorization: `Bearer ${ token }` },
				data: { email },
			}
		);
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
		await page.locator( '#user_login' ).fill( email );
		await page.locator( '#user_pass' ).fill( PASSWORD );
		await page.getByRole( 'button', { name: 'Log In' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Join the shop' } )
		).toBeVisible();
		await page
			.getByRole( 'button', { name: 'Accept the invitation' } )
			.click();

		// A Collaborator, in the shop's admin.
		await expect( page ).toHaveURL( /page=madacommerce/ );
		const members = await request.get(
			`/?rest_route=/madacommerce/v1/users&search=${ encodeURIComponent( email ) }`,
			{ headers: { Authorization: `Bearer ${ token }` } }
		);
		const [ member ] = ( await members.json() ).data;
		expect( member ).toMatchObject( {
			email,
			role: 'collaborator',
			status: 'active',
		} );
	} );
} );
