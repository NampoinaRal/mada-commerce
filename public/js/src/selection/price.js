/**
 * Non-breaking space: thousands separator and space before the currency symbol, as on the server.
 */
const SPACE = ' ';

/**
 * Formats an amount in ariary as the server does, for example "35 000 Ar".
 *
 * @param {bigint|number|string} amount Whole amount.
 * @return {string} Formatted amount.
 */
export function formatPrice( amount ) {
	const digits = BigInt( amount ).toString();
	return digits.replace( /\B(?=(\d{3})+(?!\d))/g, SPACE ) + SPACE + 'Ar';
}
