/**
 * The buyer's selection, kept in the browser.
 *
 * Stored in `localStorage` under `madacommerce_cart`, in a versioned format. Each line is a snapshot taken when it
 * was added: one line per product, or per variation. Nothing is sent to the server.
 */

export const STORAGE_KEY = 'madacommerce_cart';
export const VERSION = 1;
export const MAX_QUANTITY = 999;

const PRICE_TYPES = [ 'fixed', 'on_request' ];

/**
 * An empty selection.
 *
 * @param {string} shop Address of the shop.
 * @return {Object} Selection.
 */
export function emptySelection( shop ) {
	return { version: VERSION, shop, updated_at: null, items: [] };
}

/**
 * Whether a value is a positive whole number.
 *
 * @param {unknown} value Value.
 * @return {boolean} Whether it is.
 */
function isId( value ) {
	return Number.isInteger( value ) && value > 0;
}

/**
 * A line of a stored selection, cleaned, or null when it cannot be used.
 *
 * @param {unknown} item Stored line.
 * @return {Object|null} Line.
 */
export function cleanItem( item ) {
	if ( ! item || typeof item !== 'object' || ! isId( item.product_id ) ) {
		return null;
	}
	if ( item.variation_id !== null && ! isId( item.variation_id ) ) {
		return null;
	}
	if (
		typeof item.name !== 'string' ||
		item.name === '' ||
		typeof item.url !== 'string' ||
		! PRICE_TYPES.includes( item.price_type )
	) {
		return null;
	}

	const quantity = Number.isInteger( item.quantity ) ? item.quantity : 0;
	const unitPrice =
		item.price_type === 'fixed' &&
		typeof item.unit_price === 'string' &&
		/^[1-9][0-9]*$/.test( item.unit_price )
			? item.unit_price
			: null;

	return {
		product_id: item.product_id,
		variation_id: item.variation_id,
		variation_label:
			typeof item.variation_label === 'string'
				? item.variation_label
				: '',
		name: item.name,
		quantity: Math.min( Math.max( quantity, 1 ), MAX_QUANTITY ),
		// A fixed price that cannot be read is treated as on request: a wrong price is never shown.
		price_type: unitPrice === null ? 'on_request' : 'fixed',
		unit_price: unitPrice,
		url: item.url,
	};
}

/**
 * Reads a stored selection.
 *
 * @param {string|null} raw  Stored text.
 * @param {string}      shop Address of the shop.
 * @return {{selection: Object, problem: string|null}} The selection, and `unreadable` when a stored selection had
 *                                                     to be left aside.
 */
export function parseSelection( raw, shop ) {
	if ( raw === null || raw === undefined ) {
		return { selection: emptySelection( shop ), problem: null };
	}

	let data;
	try {
		data = JSON.parse( raw );
	} catch {
		return { selection: emptySelection( shop ), problem: 'unreadable' };
	}

	if ( ! data || typeof data !== 'object' || data.version !== VERSION ) {
		return { selection: emptySelection( shop ), problem: 'unreadable' };
	}

	// The selection of another shop served from the same address, such as another site of a network.
	if ( data.shop !== shop ) {
		return { selection: emptySelection( shop ), problem: null };
	}

	return {
		selection: {
			version: VERSION,
			shop,
			updated_at:
				typeof data.updated_at === 'string' ? data.updated_at : null,
			items: ( Array.isArray( data.items ) ? data.items : [] )
				.map( cleanItem )
				.filter( Boolean ),
		},
		problem: null,
	};
}

/**
 * Adds a line, or adds its quantity to the line of the same product or variation. The other fields take the new
 * values: they are a snapshot of the latest addition.
 *
 * @param {Object} selection Selection.
 * @param {Object} item      Line to add.
 * @param {Date}   now       Current time.
 * @return {Object} New selection.
 */
export function addItem( selection, item, now ) {
	const line = cleanItem( item );
	if ( ! line ) {
		throw new TypeError( 'Invalid selection line.' );
	}

	const same = ( other ) =>
		other.product_id === line.product_id &&
		other.variation_id === line.variation_id;
	const existing = selection.items.find( same );
	const merged = existing
		? {
				...line,
				quantity: Math.min(
					existing.quantity + line.quantity,
					MAX_QUANTITY
				),
			}
		: line;

	return {
		...selection,
		updated_at: now.toISOString(),
		items: existing
			? selection.items.map( ( other ) =>
					same( other ) ? merged : other
				)
			: [ ...selection.items, merged ],
	};
}

/**
 * Key of a line: its product and its variation.
 *
 * @param {Object} item Line.
 * @return {string} Key, such as `5` or `5:8`.
 */
export function lineKey( item ) {
	return item.variation_id === null
		? String( item.product_id )
		: `${ item.product_id }:${ item.variation_id }`;
}

/**
 * Changes the quantity of a line. A quantity out of range is brought back to 1 or to the maximum: a line is only
 * removed on request.
 *
 * @param {Object} selection Selection.
 * @param {string} key       Key of the line.
 * @param {number} quantity  New quantity, a whole number.
 * @param {Date}   now       Current time.
 * @return {Object} New selection, the same one when nothing changes.
 */
export function setItemQuantity( selection, key, quantity, now ) {
	if ( ! Number.isInteger( quantity ) ) {
		throw new TypeError( 'Invalid quantity.' );
	}

	const next = Math.min( Math.max( quantity, 1 ), MAX_QUANTITY );
	const line = selection.items.find( ( item ) => lineKey( item ) === key );
	if ( ! line || line.quantity === next ) {
		return selection;
	}

	return {
		...selection,
		updated_at: now.toISOString(),
		items: selection.items.map( ( item ) =>
			item === line ? { ...item, quantity: next } : item
		),
	};
}

/**
 * Removes a line.
 *
 * @param {Object} selection Selection.
 * @param {string} key       Key of the line.
 * @param {Date}   now       Current time.
 * @return {Object} New selection, the same one when the line is not there.
 */
export function removeItem( selection, key, now ) {
	const items = selection.items.filter( ( item ) => lineKey( item ) !== key );
	if ( items.length === selection.items.length ) {
		return selection;
	}

	return { ...selection, updated_at: now.toISOString(), items };
}

/**
 * Subtotal of a line in ariary, or null when it has no fixed price.
 *
 * Amounts are whole numbers kept as text: they are added up as `BigInt`, so that no amount is ever rounded.
 *
 * @param {Object} item Line.
 * @return {bigint|null} Subtotal.
 */
export function lineSubtotal( item ) {
	return item.price_type === 'fixed' && item.unit_price !== null
		? BigInt( item.unit_price ) * BigInt( item.quantity )
		: null;
}

/**
 * Total of the selection in ariary, only when every line has a fixed price.
 *
 * @param {Object} selection Selection.
 * @return {bigint|null} Total, or null when the selection is empty or a line has no fixed price.
 */
export function selectionTotal( selection ) {
	if ( selection.items.length === 0 ) {
		return null;
	}

	let total = 0n;
	for ( const item of selection.items ) {
		const subtotal = lineSubtotal( item );
		if ( subtotal === null ) {
			return null;
		}
		total += subtotal;
	}
	return total;
}

/**
 * Number of articles: the sum of the quantities.
 *
 * @param {Object} selection Selection.
 * @return {number} Count.
 */
export function itemCount( selection ) {
	return selection.items.reduce( ( sum, item ) => sum + item.quantity, 0 );
}

/**
 * Store of the selection, shared by the components of a page and kept in step with the other tabs.
 *
 * When the browser refuses `localStorage` (private browsing, storage disabled or full), the selection lives in the
 * page only and `isPersistent()` is false.
 *
 * @param {Object}     options
 * @param {string}     options.shop      Address of the shop.
 * @param {Storage}    [options.storage] Storage, `window.localStorage` by default.
 * @param {Window}     [options.target]  Window receiving the `storage` events of the other tabs.
 * @param {() => Date} [options.now]     Clock.
 * @return {Object} Store.
 */
export function createSelectionStore( {
	shop,
	storage,
	target = window,
	now = () => new Date(),
} ) {
	let memory = null;
	let persistent = true;
	const listeners = new Set();

	let backend = storage;
	if ( backend === undefined ) {
		try {
			backend = window.localStorage;
		} catch {
			backend = null;
		}
	}
	if ( ! backend ) {
		persistent = false;
	}

	const readRaw = () => {
		if ( persistent ) {
			try {
				return backend.getItem( STORAGE_KEY );
			} catch {
				persistent = false;
			}
		}
		return memory;
	};

	const writeRaw = ( value ) => {
		memory = value;
		if ( persistent ) {
			try {
				backend.setItem( STORAGE_KEY, value );
			} catch {
				persistent = false;
			}
		}
	};

	const notify = () => {
		const { selection } = parseSelection( readRaw(), shop );
		listeners.forEach( ( listener ) => listener( selection ) );
	};

	// Applies a change to the selection as stored now: another tab may have changed it.
	const update = ( change ) => {
		const current = parseSelection( readRaw(), shop ).selection;
		const next = change( current );
		if ( next !== current ) {
			writeRaw( JSON.stringify( next ) );
			notify();
		}
		return next;
	};

	target.addEventListener( 'storage', ( event ) => {
		if ( event.key === STORAGE_KEY || event.key === null ) {
			notify();
		}
	} );

	return {
		/**
		 * Current selection, and the problem met while reading it.
		 *
		 * @return {{selection: Object, problem: string|null}} State.
		 */
		read: () => parseSelection( readRaw(), shop ),

		/**
		 * Adds a line and tells every component.
		 *
		 * @param {Object} item Line.
		 * @return {Object} New selection.
		 */
		add: ( item ) =>
			update( ( selection ) => addItem( selection, item, now() ) ),

		/**
		 * Changes the quantity of a line and tells every component.
		 *
		 * @param {string} key      Key of the line.
		 * @param {number} quantity New quantity.
		 * @return {Object} New selection.
		 */
		setQuantity: ( key, quantity ) =>
			update( ( selection ) =>
				setItemQuantity( selection, key, quantity, now() )
			),

		/**
		 * Removes a line and tells every component.
		 *
		 * @param {string} key Key of the line.
		 * @return {Object} New selection.
		 */
		remove: ( key ) =>
			update( ( selection ) => removeItem( selection, key, now() ) ),

		/**
		 * Replaces a selection that could not be read with an empty one.
		 */
		clearUnreadable() {
			if ( parseSelection( readRaw(), shop ).problem !== null ) {
				writeRaw( JSON.stringify( emptySelection( shop ) ) );
				notify();
			}
		},

		/**
		 * Calls the listener with the new selection after each change, in this tab or another.
		 *
		 * @param {(selection: Object) => void} listener Listener.
		 * @return {() => void} Stops listening.
		 */
		subscribe( listener ) {
			listeners.add( listener );
			return () => listeners.delete( listener );
		},

		/**
		 * Whether the selection survives the page.
		 *
		 * @return {boolean} Whether it is kept in the browser.
		 */
		isPersistent: () => persistent,
	};
}
