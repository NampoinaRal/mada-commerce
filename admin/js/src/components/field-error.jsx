/**
 * Messages of the server about one field of a `validation_error`.
 *
 * @param {Object}   props
 * @param {string}   props.id         ID, referenced by the field with `aria-describedby`.
 * @param {string[]} [props.messages] Messages.
 * @return {Element|null} Element.
 */
export default function FieldError( { id, messages } ) {
	if ( ! messages || messages.length === 0 ) {
		return null;
	}

	return (
		<div id={ id } className="madacommerce-field-error">
			{ messages.map( ( message ) => (
				<p key={ message }>{ message }</p>
			) ) }
		</div>
	);
}
