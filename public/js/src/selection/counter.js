/**
 * WordPress dependencies
 */
import { _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { itemCount } from './store';

/**
 * Shows the number of articles in every selection counter of the page.
 *
 * The server renders the counter without a number, which only the browser knows.
 *
 * @param {Document|Element} root      Part of the page.
 * @param {Object}           selection Selection.
 */
export function updateCounters( root, selection ) {
	const count = itemCount( selection );

	root.querySelectorAll( '[data-madacommerce-selection-count]' ).forEach(
		( counter ) => {
			const number = counter.querySelector( '[data-madacommerce-count]' );
			if ( number ) {
				number.textContent = String( count );
				number.hidden = false;
			}
			counter.classList.toggle( 'is-empty', count === 0 );
			counter.setAttribute(
				'aria-label',
				sprintf(
					/* translators: %d: number of articles. */
					_n(
						'My selection, %d article',
						'My selection, %d articles',
						count,
						'mada-commerce'
					),
					count
				)
			);
		}
	);
}
