/**
 * Success message shown once by the next view, for example "Product deleted." after leaving the deleted product.
 */

let message = null;

/**
 * Keeps a message for the next view.
 *
 * @param {string} text Message.
 */
export function setFlash( text ) {
	message = text;
}

/**
 * Takes the waiting message, if any.
 *
 * @return {string|null} Message.
 */
export function takeFlash() {
	const text = message;
	message = null;
	return text;
}
