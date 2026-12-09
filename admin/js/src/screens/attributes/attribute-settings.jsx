/**
 * WordPress dependencies
 */
import {
	Button,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { orderByOptions } from '../../catalog/attribute-labels';
import FieldError from '../../components/field-error';

export const EMPTY_ATTRIBUTE = {
	name: '',
	slug: '',
	order_by: 'menu_order',
	has_archives: false,
};

/**
 * Fields of an attribute.
 *
 * @param {Object}                 props
 * @param {Object}                 props.form        Form state (`useForm`).
 * @param {boolean}                props.isNew       Whether the attribute is being created.
 * @param {string}                 props.submitLabel Label of the submit button.
 * @param {() => void}             [props.onCancel]  Cancels, when the fields are in a dialog.
 * @param {(event: Event) => void} props.onSubmit    Sends the form.
 * @return {Element} Element.
 */
export default function AttributeSettings( {
	form,
	isNew,
	submitLabel,
	onCancel,
	onSubmit,
} ) {
	const { values, fieldErrors } = form;

	return (
		<form
			className="madacommerce-modal-form"
			onSubmit={ onSubmit }
			noValidate
		>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Name', 'mada-commerce' ) }
				help={ __( 'For example Colour or Size.', 'mada-commerce' ) }
				value={ values.name }
				onChange={ form.field( 'name' ) }
			/>
			<FieldError
				id="madacommerce-error-attribute-name"
				messages={ fieldErrors.name }
			/>

			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Identifier', 'mada-commerce' ) }
				help={
					isNew
						? __(
								'Optional: made from the name when left empty.',
								'mada-commerce'
							)
						: __(
								'Used in the shop’s filter addresses. Products follow a change.',
								'mada-commerce'
							)
				}
				value={ values.slug }
				onChange={ form.field( 'slug' ) }
			/>
			<FieldError
				id="madacommerce-error-attribute-slug"
				messages={ fieldErrors.slug }
			/>

			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __(
					'Order of the values on the shop',
					'mada-commerce'
				) }
				value={ values.order_by }
				options={ orderByOptions() }
				onChange={ form.field( 'order_by' ) }
			/>
			<FieldError
				id="madacommerce-error-attribute-order_by"
				messages={ fieldErrors.order_by }
			/>

			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'A shop page for each value', 'mada-commerce' ) }
				help={ __(
					'Lets visitors open, for example, every red product.',
					'mada-commerce'
				) }
				checked={ values.has_archives }
				onChange={ form.field( 'has_archives' ) }
			/>

			<div className="madacommerce-form-buttons">
				{ onCancel && (
					<Button variant="tertiary" onClick={ onCancel }>
						{ __( 'Cancel', 'mada-commerce' ) }
					</Button>
				) }
				<Button
					variant="primary"
					type="submit"
					isBusy={ form.isSaving }
					disabled={ form.isSaving || ( ! isNew && ! form.isDirty ) }
				>
					{ submitLabel }
				</Button>
			</div>
		</form>
	);
}
