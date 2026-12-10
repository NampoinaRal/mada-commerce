/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { formatPrice } from './price';
import { lineSubtotal, selectionTotal } from './store';

/**
 * Most characters of a pre-filled WhatsApp message, before encoding: longer links may not open.
 */
export const WHATSAPP_LIMIT = 1500;

const INDENT = '   ';

/**
 * Text of a line of the message: its number, the product, the quantity, the prices when it has a fixed price, and
 * the address of the product.
 *
 * @param {Object} item   Line of the selection.
 * @param {number} number Number of the line, from 1.
 * @return {string} Text.
 */
export function messageLine( item, number ) {
	const title = item.variation_label
		? `${ item.name } — ${ item.variation_label }`
		: item.name;

	const details = [
		/* translators: %d: quantity. */
		sprintf( __( 'Quantity: %d', 'mada-commerce' ), item.quantity ),
	];
	const subtotal = lineSubtotal( item );
	// A line without a fixed price gives its quantity only: no mention of a price.
	if ( subtotal !== null ) {
		details.push(
			sprintf(
				/* translators: %s: price, such as "15 000 Ar". */
				__( 'Unit price: %s', 'mada-commerce' ),
				formatPrice( item.unit_price )
			),
			sprintf(
				/* translators: %s: price, such as "30 000 Ar". */
				__( 'Subtotal: %s', 'mada-commerce' ),
				formatPrice( subtotal )
			)
		);
	}

	return [
		`${ number }. ${ title }`,
		INDENT + details.join( ' — ' ),
		INDENT + item.url,
	].join( '\n' );
}

/**
 * Joins the parts of a message, separated by empty lines, leaving out the empty ones.
 *
 * @param {Array<string>} parts Parts.
 * @return {string} Message.
 */
function join( parts ) {
	return parts.filter( ( part ) => part !== '' ).join( '\n\n' );
}

/**
 * Lines of the selection, then the total and the note on prices.
 *
 * @param {Object} selection Selection.
 * @return {string} Text.
 */
function body( selection ) {
	const total = selectionTotal( selection );
	const priced = selection.items.some(
		( item ) => lineSubtotal( item ) !== null
	);

	return join( [
		selection.items
			.map( ( item, index ) => messageLine( item, index + 1 ) )
			.join( '\n' ),
		total === null
			? ''
			: sprintf(
					/* translators: %s: price, such as "45 000 Ar". */
					__( 'Total: %s', 'mada-commerce' ),
					formatPrice( total )
				),
		priced
			? __(
					'Prices as shown when the products were selected.',
					'mada-commerce'
				)
			: '',
	] );
}

/**
 * The summary of the selection sent to the shop.
 *
 * @param {Object} selection        Selection, with at least one line.
 * @param {Object} template
 * @param {string} template.intro   Introduction.
 * @param {string} template.closing Closing text.
 * @return {string} Plain text.
 */
export function buildMessage( selection, { intro = '', closing = '' } = {} ) {
	return join( [ intro, body( selection ), closing ] );
}

/**
 * Number of characters of a text, as people count them.
 *
 * @param {string} text Text.
 * @return {number} Length.
 */
function length( text ) {
	return Array.from( text ).length;
}

/**
 * The message pre-filled in WhatsApp.
 *
 * When the whole summary is longer than the limit, the message keeps the first lines that fit and tells how many
 * other products the summary holds. The total is left out then: it would not match the lines shown.
 *
 * @param {Object} selection Selection, with at least one line.
 * @param {Object} template  Introduction and closing text.
 * @param {number} [limit]   Most characters.
 * @return {{text: string, complete: boolean}} Message, and whether it holds the whole summary.
 */
export function whatsappMessage( selection, template, limit = WHATSAPP_LIMIT ) {
	const full = buildMessage( selection, template );
	if ( length( full ) <= limit ) {
		return { text: full, complete: true };
	}

	const lines = selection.items.map( ( item, index ) =>
		messageLine( item, index + 1 )
	);
	const shorten = ( count ) => {
		const others = lines.length - count;
		return join( [
			template?.intro ?? '',
			lines.slice( 0, count ).join( '\n' ),
			sprintf(
				/* translators: %d: number of products left out of the message. */
				_n(
					'… and %d other product.',
					'… and %d other products.',
					others,
					'mada-commerce'
				),
				others
			),
		] );
	};

	let count = lines.length - 1;
	while ( count > 0 && length( shorten( count ) ) > limit ) {
		count--;
	}

	return { text: shorten( count ), complete: false };
}

/**
 * Address opening a WhatsApp conversation with the shop, with the message pre-filled.
 *
 * @param {string} phone International number, digits only.
 * @param {string} text  Message.
 * @return {string} Address.
 */
export function whatsappUrl( phone, text ) {
	return `https://wa.me/${ phone }?text=${ encodeURIComponent( text ) }`;
}
