/**
 * WordPress dependencies
 */
import { useEffect, useState } from '@wordpress/element';

/**
 * Waits for typing to pause before searching.
 *
 * @param {string} value Value.
 * @param {number} delay Milliseconds.
 * @return {string} Value after the pause.
 */
export function useDebounced( value, delay ) {
	const [ debounced, setDebounced ] = useState( value );

	useEffect( () => {
		const timer = setTimeout( () => setDebounced( value ), delay );
		return () => clearTimeout( timer );
	}, [ value, delay ] );

	return debounced;
}
