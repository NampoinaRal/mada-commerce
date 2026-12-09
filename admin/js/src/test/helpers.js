/**
 * Fake fetch Response, as api-fetch returns it with `parse: false`.
 *
 * @param {number}  status    HTTP status.
 * @param {unknown} [body]    JSON body.
 * @param {Object}  [headers] Headers.
 * @return {Object} Response.
 */
export function fakeResponse( status, body = null, headers = {} ) {
	return {
		status,
		ok: status >= 200 && status < 300,
		headers: {
			get: ( name ) => headers[ name ] ?? null,
		},
		json: () =>
			body === null
				? Promise.reject( new SyntaxError( 'Empty' ) )
				: Promise.resolve( body ),
	};
}

/**
 * Sets the start data of the application.
 *
 * @param {Object} data Data.
 */
export function setBootData( data ) {
	window.madaCommerceAdmin = {
		page: 'madacommerce',
		screen: 'overview',
		user: {
			id: 1,
			name: 'Hery',
			role: 'owner',
			capabilities: [ 'madacommerce_access' ],
		},
		pages: [],
		...data,
	};
}
