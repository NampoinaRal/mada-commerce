/**
 * Client of the MadaCommerce REST API.
 *
 * Every screen goes through this client: it reads the `data` / `meta` envelope and the ETag, sends `If-Match`, and
 * turns every failure into an `ApiError` with a stable `code`.
 */

/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

export const NAMESPACE = '/madacommerce/v1';

/**
 * Error returned by the API, or raised when the server cannot be reached.
 */
export class ApiError extends Error {
	/**
	 * @param {Object} error
	 * @param {string} error.code    Stable error code, such as `validation_error`.
	 * @param {string} error.message Translated message.
	 * @param {number} error.status  HTTP status, 0 when the server was not reached.
	 * @param {Object} [error.data]  Details: `errors` by field, `checks`, `retry_after`…
	 */
	constructor( { code, message, status, data = {} } ) {
		super( message );
		this.name = 'ApiError';
		this.code = code;
		this.status = status;
		this.data = data;
	}

	/**
	 * Messages by field of a `validation_error`.
	 *
	 * @return {Object<string, string[]>} Field name => messages.
	 */
	get fieldErrors() {
		return this.data?.errors ?? {};
	}
}

/**
 * Whether a value is a fetch Response, which api-fetch throws when `parse` is false.
 *
 * @param {unknown} value Value.
 * @return {boolean} Whether it is a response.
 */
function isResponse( value ) {
	return (
		!! value &&
		typeof value.status === 'number' &&
		typeof value.json === 'function'
	);
}

/**
 * Body of a response, or null when it is empty or not JSON.
 *
 * @param {Response} response Response.
 * @return {Promise<Object|null>} Body.
 */
async function readJson( response ) {
	if ( response.status === 204 ) {
		return null;
	}

	try {
		return await response.json();
	} catch {
		return null;
	}
}

/**
 * Gets a new REST nonce when the page stayed open longer than its validity.
 *
 * api-fetch does this by itself only when it parses the response, which this client cannot let it do: it needs the
 * ETag header.
 *
 * @return {Promise<boolean>} Whether a new nonce was set.
 */
async function refreshNonce() {
	if ( ! apiFetch.nonceEndpoint || ! apiFetch.nonceMiddleware ) {
		return false;
	}

	try {
		const response = await window.fetch( apiFetch.nonceEndpoint );
		if ( ! response.ok ) {
			return false;
		}
		apiFetch.nonceMiddleware.nonce = await response.text();
		return true;
	} catch {
		return false;
	}
}

/**
 * Sends a request to the MadaCommerce API.
 *
 * @param {string}   path              Route, without the namespace, such as `/products`.
 * @param {Object}   [options]
 * @param {string}   [options.method]  HTTP method.
 * @param {Object}   [options.query]   Query arguments.
 * @param {Object}   [options.data]    JSON body.
 * @param {FormData} [options.body]    Multipart body, for uploads.
 * @param {string}   [options.etag]    ETag of the version being changed, sent as `If-Match`.
 * @param {boolean}  [options.retried] Internal: whether the nonce was already refreshed.
 * @return {Promise<{data: unknown, meta: Object|null, etag: string|null, status: number}>} Response.
 * @throws {ApiError} When the request fails.
 */
export async function request( path, options = {} ) {
	const {
		method = 'GET',
		query,
		data,
		body,
		etag,
		retried = false,
	} = options;

	const fetchOptions = {
		path: addQueryArgs( NAMESPACE + path, query ),
		method,
		parse: false,
	};
	if ( data !== undefined ) {
		fetchOptions.data = data;
	}
	if ( body !== undefined ) {
		fetchOptions.body = body;
	}
	if ( etag ) {
		fetchOptions.headers = { 'If-Match': etag };
	}

	let response;
	try {
		response = await apiFetch( fetchOptions );
	} catch ( failure ) {
		if ( ! isResponse( failure ) ) {
			throw new ApiError( {
				code: 'network_error',
				message: __(
					'The server could not be reached. Check your connection and try again.',
					'mada-commerce'
				),
				status: 0,
			} );
		}

		const json = await readJson( failure );

		if (
			json?.code === 'rest_cookie_invalid_nonce' &&
			! retried &&
			( await refreshNonce() )
		) {
			return request( path, { ...options, retried: true } );
		}

		throw new ApiError( {
			code: json?.code ?? 'unknown_error',
			message:
				json?.message ??
				__(
					'The server returned an unexpected error. Try again in a moment.',
					'mada-commerce'
				),
			status: failure.status,
			data: json?.data ?? {},
		} );
	}

	const json = await readJson( response );

	return {
		data: json?.data ?? null,
		meta: json?.meta ?? null,
		etag: response.headers?.get?.( 'ETag' ) ?? null,
		status: response.status,
	};
}
