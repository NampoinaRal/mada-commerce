/**
 * WordPress dependencies
 */
import { useState } from '@wordpress/element';

/**
 * State of a form sent to the API: values, the values last saved, the error of the last attempt and whether it is
 * being sent.
 *
 * @param {Object} initial Values.
 * @return {Object} Form state and helpers.
 */
export function useForm( initial ) {
	const [ saved, setSaved ] = useState( initial );
	const [ values, setValues ] = useState( initial );
	const [ error, setError ] = useState( null );
	const [ isSaving, setIsSaving ] = useState( false );

	const changed = Object.fromEntries(
		Object.entries( values ).filter(
			( [ key, value ] ) =>
				JSON.stringify( value ) !== JSON.stringify( saved[ key ] )
		)
	);

	return {
		values,
		changed,
		isDirty: Object.keys( changed ).length > 0,
		error,
		isSaving,
		fieldErrors:
			error?.code === 'validation_error' ? error.fieldErrors : {},
		/**
		 * Returns a change handler for a field.
		 *
		 * @param {string} field Field.
		 * @return {(value: unknown) => void} Handler.
		 */
		field: ( field ) => ( value ) =>
			setValues( ( previous ) => ( { ...previous, [ field ]: value } ) ),
		/**
		 * Starts again from new saved values.
		 *
		 * @param {Object} next Values.
		 */
		reset: ( next ) => {
			setSaved( next );
			setValues( next );
			setError( null );
		},
		/**
		 * Sends the form, and records the error if it fails.
		 *
		 * @param {() => Promise<unknown>} send Sends the request.
		 * @return {Promise<boolean>} Whether it succeeded.
		 */
		submit: async ( send ) => {
			setIsSaving( true );
			setError( null );
			try {
				await send();
				return true;
			} catch ( failure ) {
				setError( failure );
				return false;
			} finally {
				setIsSaving( false );
			}
		},
	};
}
