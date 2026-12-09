/**
 * WordPress dependencies
 */
import { dateI18n, getSettings } from '@wordpress/date';

const NBSP = '\u00A0';

/**
 * Price in ariary, as on the public site (`Mga_Price::format()`): "35 000 Ar", with non-breaking spaces.
 *
 * @param {string|number} amount Whole number of ariary.
 * @return {string} Price.
 */
export function formatPrice( amount ) {
	return (
		String( amount ).replace( /\B(?=(\d{3})+(?!\d))/g, NBSP ) + NBSP + 'Ar'
	);
}

/**
 * Reads a price typed by the merchant: digits, with spaces allowed between groups.
 *
 * @param {string} value Typed value.
 * @return {string} Digits only, or the value unchanged when it holds anything else, so that the server explains.
 */
export function normalizePrice( value ) {
	const compact = value.replace( /[\s\u00A0\u202F]/g, '' );

	return /^\d+$/.test( compact ) ? compact : value.trim();
}

/**
 * Date of the site's format, from an ISO 8601 date in UTC.
 *
 * @param {string} iso Date.
 * @return {string} Date.
 */
export function formatDate( iso ) {
	return iso ? dateI18n( getSettings().formats.date, iso ) : '';
}
