/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { buildMessage, whatsappMessage, whatsappUrl } from './message';

/**
 * Channels, in the order they are offered.
 */
const CHANNELS = [ 'whatsapp', 'messenger' ];

let instances = 0;

/**
 * Creates an element with a text.
 *
 * @param {string} tag       Tag.
 * @param {string} className Class.
 * @param {string} [text]    Text, never read as HTML.
 * @return {HTMLElement} Element.
 */
function element( tag, className, text ) {
	const node = document.createElement( tag );
	node.className = className;
	if ( text !== undefined ) {
		node.textContent = text;
	}
	return node;
}

/**
 * Text of the control of a channel.
 *
 * @param {string} channel Channel.
 * @return {string} Text.
 */
function channelLabel( channel ) {
	return channel === 'whatsapp'
		? __( 'Send on WhatsApp', 'mada-commerce' )
		: __( 'Send on Messenger', 'mada-commerce' );
}

/**
 * Channels the shop offers.
 *
 * @param {Object} config Public configuration.
 * @return {Array<string>} Channels.
 */
function offeredChannels( config ) {
	const channels = config.channels ?? {};
	return CHANNELS.filter( ( channel ) =>
		channel === 'whatsapp'
			? typeof channels.whatsapp?.phone === 'string'
			: typeof channels.messenger?.url === 'string'
	);
}

/**
 * Copies a text to the clipboard.
 *
 * The text is first copied at once, while the page still has the focus: the channel opens in a new tab right after
 * the click, and the asynchronous clipboard of the browser may then refuse to write. The asynchronous clipboard is
 * used when the immediate copy fails.
 *
 * @param {string}           text    Text.
 * @param {HTMLElement}      host    Element receiving the temporary field.
 * @param {HTMLElement|null} restore Element getting the focus back.
 * @return {Promise<boolean>} Whether the text was copied.
 */
export function copyText( text, host, restore ) {
	let copied = false;
	if ( typeof document.execCommand === 'function' ) {
		const field = document.createElement( 'textarea' );
		field.value = text;
		field.setAttribute( 'readonly', '' );
		// Out of sight, and large enough for phones not to zoom in.
		Object.assign( field.style, {
			position: 'fixed',
			top: '0',
			left: '-9999px',
			fontSize: '12pt',
		} );
		host.append( field );
		field.select();
		field.setSelectionRange( 0, text.length );
		try {
			copied = document.execCommand( 'copy' );
		} catch {
			copied = false;
		}
		field.remove();
		restore?.focus();
	}

	if ( copied ) {
		return Promise.resolve( true );
	}
	if ( window.navigator.clipboard?.writeText ) {
		return window.navigator.clipboard.writeText( text ).then(
			() => true,
			() => false
		);
	}
	return Promise.resolve( false );
}

/**
 * Creates the area where the buyer sends the selection: one control per channel the shop offers, an explanation
 * when it offers none, and the summary to copy by hand when the clipboard cannot be used.
 *
 * @param {Object} config Public configuration.
 * @return {HTMLElement} Area.
 */
export function createSendArea( config ) {
	instances++;
	const send = element( 'div', 'madacommerce-contact-cart__send' );
	const channels = offeredChannels( config );

	const intro = element(
		'p',
		'madacommerce-contact-cart__send-intro',
		channels.length > 0
			? __(
					'Send your selection to the shop, then continue the conversation with the seller. Nothing is ordered or paid here.',
					'mada-commerce'
				)
			: __(
					'The shop has not set up a way to contact it yet. Your selection is kept in this browser: come back later to send it.',
					'mada-commerce'
				)
	);
	intro.id = `madacommerce-send-intro-${ instances }`;

	const controls = element( 'div', 'madacommerce-contact-cart__channels' );

	const copy = element( 'div', 'madacommerce-contact-cart__copy' );
	copy.hidden = true;
	const label = element(
		'label',
		'madacommerce-contact-cart__copy-label',
		__( 'Summary of your selection', 'mada-commerce' )
	);
	const summary = element(
		'textarea',
		'madacommerce-contact-cart__copy-text'
	);
	summary.id = `madacommerce-summary-${ instances }`;
	summary.readOnly = true;
	summary.rows = 8;
	label.htmlFor = summary.id;
	const again = element(
		'button',
		'madacommerce-contact-cart__copy-button',
		__( 'Copy the summary', 'mada-commerce' )
	);
	again.type = 'button';
	again.dataset.control = 'copy';
	copy.append( label, summary, again );

	send.append( intro, controls, copy );
	return send;
}

/**
 * Creates the controls of the channels: links when the selection can be sent, disabled buttons otherwise.
 *
 * @param {HTMLElement}   controls Container of the controls.
 * @param {Array<string>} channels Channels offered.
 * @param {boolean}       ready    Whether the selection can be sent.
 * @param {Object}        config   Public configuration.
 * @param {string}        describe ID of the explanation of the area.
 */
function createControls( controls, channels, ready, config, describe ) {
	controls.replaceChildren();

	if ( channels.length === 0 || ! ready ) {
		( channels.length === 0 ? [ null ] : channels ).forEach(
			( channel ) => {
				const button = element(
					'button',
					'madacommerce-contact-cart__channel wp-element-button button',
					channel === null
						? __( 'Send my selection', 'mada-commerce' )
						: channelLabel( channel )
				);
				button.type = 'button';
				button.disabled = true;
				button.setAttribute( 'aria-describedby', describe );
				controls.append( button );
			}
		);
		return;
	}

	channels.forEach( ( channel ) => {
		const link = element(
			'a',
			`madacommerce-contact-cart__channel is-${ channel } wp-element-button button`,
			channelLabel( channel )
		);
		link.dataset.channel = channel;
		// A new tab keeps the selection on screen, for a second channel or for later changes.
		link.target = '_blank';
		link.rel = 'noopener noreferrer';
		if ( channel === 'messenger' ) {
			link.href = config.channels.messenger.url;
		}
		link.append(
			element(
				'span',
				'screen-reader-text',
				__( '(opens in a new tab)', 'mada-commerce' )
			)
		);
		controls.append( link );
	} );
}

/**
 * Brings the sending area in line with the selection.
 *
 * @param {HTMLElement} send      Sending area.
 * @param {Object}      selection Selection.
 * @param {Object}      config    Public configuration.
 */
export function updateSendArea( send, selection, config ) {
	const channels = offeredChannels( config );
	const ready = selection.items.length > 0;
	const mode = channels.length === 0 ? 'none' : String( ready );
	const controls = send.querySelector(
		'.madacommerce-contact-cart__channels'
	);
	const copy = send.querySelector( '.madacommerce-contact-cart__copy' );

	if ( send.dataset.mode !== mode ) {
		send.dataset.mode = mode;
		createControls(
			controls,
			channels,
			ready,
			config,
			send.querySelector( '.madacommerce-contact-cart__send-intro' ).id
		);
	}

	if ( ! ready ) {
		copy.hidden = true;
		return;
	}

	const template = config.message ?? {};
	send.querySelector( '.madacommerce-contact-cart__copy-text' ).value =
		buildMessage( selection, template );

	const whatsapp = controls.querySelector( '[data-channel="whatsapp"]' );
	if ( whatsapp ) {
		whatsapp.href = whatsappUrl(
			config.channels.whatsapp.phone,
			whatsappMessage( selection, template ).text
		);
	}
}

/**
 * Starts the sending area: what happens when the buyer chooses a channel or copies the summary.
 *
 * The selection is never emptied: opening WhatsApp or Messenger does not mean the message was sent.
 *
 * @param {HTMLElement}               send     Sending area.
 * @param {Object}                    store    Selection store.
 * @param {Object}                    config   Public configuration.
 * @param {(message: string) => void} announce Shows and announces a message.
 */
export function initSendArea( send, store, config, announce ) {
	const copy = send.querySelector( '.madacommerce-contact-cart__copy' );
	const summary = send.querySelector(
		'.madacommerce-contact-cart__copy-text'
	);

	const showSummary = () => {
		copy.hidden = false;
	};

	send.addEventListener( 'click', ( event ) => {
		const target = event.target.closest?.(
			'[data-channel], [data-control="copy"]'
		);
		if ( ! target || ! send.contains( target ) ) {
			return;
		}

		const { selection } = store.read();
		if ( selection.items.length === 0 ) {
			event.preventDefault();
			return;
		}
		const template = config.message ?? {};
		const text = buildMessage( selection, template );
		summary.value = text;

		if ( target.dataset.control === 'copy' ) {
			copyText( text, send, target ).then( ( copied ) => {
				if ( copied ) {
					announce( __( 'Summary copied.', 'mada-commerce' ) );
				} else {
					summary.focus();
					summary.select();
					announce(
						__(
							'The summary could not be copied. It is selected: copy it with your device, then paste it in the conversation.',
							'mada-commerce'
						)
					);
				}
			} );
			return;
		}

		if ( target.dataset.channel === 'whatsapp' ) {
			const message = whatsappMessage( selection, template );
			// The link opens after this handler: it takes the selection as it is now.
			target.href = whatsappUrl(
				config.channels.whatsapp.phone,
				message.text
			);
			if ( message.complete ) {
				announce(
					__(
						'WhatsApp opens with your message. Send it to start the conversation with the shop; your selection is kept here.',
						'mada-commerce'
					)
				);
				return;
			}

			copyText( text, send, target ).then( ( copied ) => {
				showSummary();
				announce(
					copied
						? __(
								'Your selection is too long for one WhatsApp message: the message lists the first products. The full summary was copied: paste it in the conversation to complete your request.',
								'mada-commerce'
							)
						: __(
								'Your selection is too long for one WhatsApp message: the message lists the first products. Copy the full summary below and paste it in the conversation to complete your request.',
								'mada-commerce'
							)
				);
			} );
			return;
		}

		copyText( text, send, target ).then( ( copied ) => {
			if ( copied ) {
				announce(
					__(
						'Your summary was copied. Paste it in the conversation to send your request to the shop.',
						'mada-commerce'
					)
				);
			} else {
				showSummary();
				announce(
					__(
						'The summary could not be copied automatically. Copy it below, then paste it in the conversation to send your request to the shop.',
						'mada-commerce'
					)
				);
			}
		} );
	} );
}
