/**
 * Reads the emails Mailpit caught (bin/mailpit.sh).
 */
const MAILPIT = process.env.MAILPIT_URL || 'http://localhost:8025';

/**
 * Whether Mailpit runs.
 *
 * @return {Promise<boolean>} True when its API answers.
 */
async function mailpitRuns() {
	try {
		return ( await fetch( `${ MAILPIT }/api/v1/info` ) ).ok;
	} catch {
		return false;
	}
}

/**
 * Waits for the latest email sent to an address whose subject contains a text.
 *
 * @param {string} to      Recipient.
 * @param {string} subject Part of the subject.
 * @return {Promise<{Subject: string, Text: string}>} The email.
 */
async function waitForEmail( to, subject ) {
	const query = encodeURIComponent( `to:"${ to }" subject:"${ subject }"` );
	for ( let attempt = 0; attempt < 20; attempt++ ) {
		const found = await (
			await fetch( `${ MAILPIT }/api/v1/search?query=${ query }` )
		).json();
		if ( found.messages.length > 0 ) {
			return (
				await fetch(
					`${ MAILPIT }/api/v1/message/${ found.messages[ 0 ].ID }`
				)
			).json();
		}
		await new Promise( ( resolve ) => setTimeout( resolve, 500 ) );
	}
	throw new Error( `No email "${ subject }" for ${ to }.` );
}

/**
 * Waits for a number of emails sent to an address whose subject contains a text.
 *
 * @param {string} to      Recipient.
 * @param {string} subject Part of the subject.
 * @param {number} count   Number of emails.
 * @return {Promise<Array<{Subject: string, Text: string}>>} The emails, newest first.
 */
async function emailsTo( to, subject, count ) {
	const query = encodeURIComponent( `to:"${ to }" subject:"${ subject }"` );
	for ( let attempt = 0; attempt < 20; attempt++ ) {
		const found = await (
			await fetch( `${ MAILPIT }/api/v1/search?query=${ query }` )
		).json();
		if ( found.messages.length >= count ) {
			return Promise.all(
				found.messages.map( async ( message ) =>
					(
						await fetch(
							`${ MAILPIT }/api/v1/message/${ message.ID }`
						)
					).json()
				)
			);
		}
		await new Promise( ( resolve ) => setTimeout( resolve, 500 ) );
	}
	throw new Error(
		`Fewer than ${ count } emails "${ subject }" for ${ to }.`
	);
}

/**
 * The first link of a plain-text email that matches a pattern.
 *
 * @param {{Text: string}} email   Email.
 * @param {RegExp}         pattern Pattern of the link.
 * @return {string} The link.
 */
function linkIn( email, pattern ) {
	const link = ( email.Text.match( /https?:\/\/[^\s<>]+/g ) || [] ).find(
		( url ) => pattern.test( url )
	);
	if ( ! link ) {
		throw new Error( `No link ${ pattern } in:\n${ email.Text }` );
	}
	return link;
}

module.exports = { emailsTo, linkIn, mailpitRuns, waitForEmail };
