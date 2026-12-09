/**
 * Frame of a MadaCommerce screen: title, actions and content.
 *
 * @param {Object}  props
 * @param {string}  props.title     Title.
 * @param {Element} [props.actions] Buttons next to the title.
 * @param {Element} props.children  Content.
 * @return {Element} Element.
 */
export default function Screen( { title, actions, children } ) {
	return (
		<div className="madacommerce-screen">
			<div className="madacommerce-screen__header">
				<h1 className="wp-heading-inline">{ title }</h1>
				{ actions && (
					<div className="madacommerce-screen__actions">
						{ actions }
					</div>
				) }
			</div>
			<hr className="wp-header-end" />
			{ children }
		</div>
	);
}
