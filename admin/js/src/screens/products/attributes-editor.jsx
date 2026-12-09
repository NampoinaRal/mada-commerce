/**
 * WordPress dependencies
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	FormTokenField,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { useAllPages } from '../../api/use-all-pages';
import { forgetTerms, useTerms } from '../../catalog/terms';
import ApiErrorNotice from '../../components/api-error-notice';
import FieldError from '../../components/field-error';
import LoadingState from '../../components/loading-state';
import { routeUrl } from '../../router';

let nextKey = 1;

/**
 * Form rows of the attributes of a product. Each row gets a key for the screen only.
 *
 * @param {Object[]} attributes Attributes as the API returns them.
 * @return {Object[]} Rows.
 */
export function toAttributeRows( attributes ) {
	return attributes.map( ( attribute ) => ( {
		...attribute,
		key: nextKey++,
	} ) );
}

/**
 * Attributes as the API expects them: the list replaces the current one.
 *
 * @param {Object[]} rows Rows.
 * @return {Object[]} Attributes.
 */
export function attributesPayload( rows = [] ) {
	return rows.map( ( row ) =>
		row.attribute_id
			? {
					attribute_id: row.attribute_id,
					term_ids: row.term_ids,
					visible: row.visible,
					variation: row.variation,
				}
			: {
					name: row.name,
					options: row.options,
					visible: row.visible,
					variation: row.variation,
				}
	);
}

/**
 * Values of a global attribute, as checkboxes.
 *
 * @param {Object}                  props
 * @param {Object}                  props.row       Row.
 * @param {Object[]}                props.terms     Values of the attribute.
 * @param {boolean}                 props.isLoading Whether the values load.
 * @param {boolean}                 props.disabled  Whether the field is read-only.
 * @param {(ids: number[]) => void} props.onChange  Receives the chosen value IDs.
 * @return {Element} Element.
 */
function GlobalValues( { row, terms, isLoading, disabled, onChange } ) {
	if ( isLoading ) {
		return <LoadingState />;
	}

	return (
		<div
			role="group"
			aria-label={ sprintf(
				/* translators: %s: attribute name. */
				__( 'Values of %s', 'mada-commerce' ),
				row.name
			) }
		>
			{ terms.length === 0 && (
				<p className="description">
					{ __(
						'This attribute has no values yet.',
						'mada-commerce'
					) }
				</p>
			) }
			<div className="madacommerce-term-choices">
				{ terms.map( ( term ) => (
					<CheckboxControl
						key={ term.id }
						__nextHasNoMarginBottom
						label={ term.name }
						checked={ row.term_ids.includes( term.id ) }
						disabled={ disabled }
						onChange={ ( checked ) =>
							onChange(
								checked
									? [ ...row.term_ids, term.id ]
									: row.term_ids.filter(
											( id ) => id !== term.id
										)
							)
						}
					/>
				) ) }
			</div>
			{ ! disabled && (
				<p className="madacommerce-term-links">
					<a
						href={ routeUrl( {
							tab: 'attributes',
							attribute: row.attribute_id,
						} ) }
						target="_blank"
						rel="noreferrer"
					>
						{ __( 'Manage the values (new tab)', 'mada-commerce' ) }
					</a>
					{ ' · ' }
					<Button
						variant="link"
						onClick={ () => forgetTerms( row.attribute_id ) }
					>
						{ __( 'Refresh the values', 'mada-commerce' ) }
					</Button>
				</p>
			) }
		</div>
	);
}

/**
 * Attributes of a product: global attributes with chosen values, or custom ones for this product only.
 *
 * @param {Object}                   props
 * @param {Object[]}                 props.value    Rows.
 * @param {(rows: Object[]) => void} props.onChange Receives the new rows.
 * @param {string}                   props.type     Product type.
 * @param {boolean}                  props.disabled Whether the field is read-only.
 * @param {string[]}                 [props.errors] Messages of the server about the attributes.
 * @return {Element} Element.
 */
export default function AttributesEditor( {
	value,
	onChange,
	type,
	disabled,
	errors,
} ) {
	const globals = useAllPages( '/attributes' );
	const globalIds = value
		.filter( ( row ) => row.attribute_id )
		.map( ( row ) => row.attribute_id );
	const { terms, isLoading, error } = useTerms( globalIds );
	const [ choice, setChoice ] = useState( '' );

	const update = ( key, changes ) =>
		onChange(
			value.map( ( row ) =>
				row.key === key ? { ...row, ...changes } : row
			)
		);

	const available = globals.items.filter(
		( attribute ) => ! globalIds.includes( attribute.id )
	);

	const add = () => {
		const isVariable = type === 'variable';
		if ( choice === 'custom' ) {
			onChange( [
				...value,
				{
					key: nextKey++,
					name: '',
					options: [],
					visible: true,
					variation: isVariable,
				},
			] );
		} else {
			const attribute = globals.items.find(
				( item ) => String( item.id ) === choice
			);
			onChange( [
				...value,
				{
					key: nextKey++,
					attribute_id: attribute.id,
					name: attribute.name,
					term_ids: [],
					visible: true,
					variation: isVariable,
				},
			] );
		}
		setChoice( '' );
	};

	return (
		<Card>
			<CardHeader>
				<h2>{ __( 'Attributes', 'mada-commerce' ) }</h2>
			</CardHeader>
			<CardBody>
				<p className="description">
					{ type === 'variable'
						? __(
								'Choose the attributes and values of this product. Those used for variations let you create one variation per combination, each with its own price.',
								'mada-commerce'
							)
						: __(
								'Characteristics shown on the product page, such as the material.',
								'mada-commerce'
							) }
				</p>
				<FieldError
					id="madacommerce-error-attributes"
					messages={ errors }
				/>
				<ApiErrorNotice
					error={ error ?? globals.error }
					onRetry={ globals.reload }
				/>

				{ value.map( ( row ) => (
					<fieldset
						key={ row.key }
						className="madacommerce-attribute-row"
					>
						<legend>
							{ row.attribute_id
								? row.name
								: __( 'Custom attribute', 'mada-commerce' ) }
						</legend>

						{ row.attribute_id ? (
							<GlobalValues
								row={ row }
								terms={ terms[ row.attribute_id ] ?? [] }
								isLoading={
									isLoading &&
									! terms[ row.attribute_id ]?.length
								}
								disabled={ disabled }
								onChange={ ( termIds ) =>
									update( row.key, { term_ids: termIds } )
								}
							/>
						) : (
							<>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __( 'Name', 'mada-commerce' ) }
									value={ row.name }
									disabled={ disabled }
									onChange={ ( name ) =>
										update( row.key, { name } )
									}
								/>
								<FormTokenField
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __( 'Values', 'mada-commerce' ) }
									value={ row.options }
									disabled={ disabled }
									onChange={ ( options ) =>
										update( row.key, {
											options: options.map( ( option ) =>
												typeof option === 'string'
													? option
													: option.value
											),
										} )
									}
								/>
							</>
						) }

						<div className="madacommerce-attribute-row__options">
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Shown on the product page',
									'mada-commerce'
								) }
								checked={ row.visible }
								disabled={ disabled }
								onChange={ ( visible ) =>
									update( row.key, { visible } )
								}
							/>
							{ type === 'variable' && (
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Used for variations',
										'mada-commerce'
									) }
									checked={ row.variation }
									disabled={ disabled }
									onChange={ ( variation ) =>
										update( row.key, { variation } )
									}
								/>
							) }
							{ ! disabled && (
								<Button
									variant="link"
									isDestructive
									onClick={ () =>
										onChange(
											value.filter(
												( other ) =>
													other.key !== row.key
											)
										)
									}
								>
									{ __( 'Remove', 'mada-commerce' ) }
								</Button>
							) }
						</div>
					</fieldset>
				) ) }

				{ ! disabled && (
					<div className="madacommerce-inline-form">
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Add an attribute', 'mada-commerce' ) }
							value={ choice }
							options={ [
								{
									label: __( 'Choose…', 'mada-commerce' ),
									value: '',
								},
								...available.map( ( attribute ) => ( {
									label: attribute.name,
									value: String( attribute.id ),
								} ) ),
								{
									label: __(
										'Custom attribute (this product only)',
										'mada-commerce'
									),
									value: 'custom',
								},
							] }
							onChange={ setChoice }
						/>
						<Button
							variant="secondary"
							__next40pxDefaultSize
							disabled={ choice === '' }
							onClick={ add }
						>
							{ __( 'Add', 'mada-commerce' ) }
						</Button>
					</div>
				) }
			</CardBody>
		</Card>
	);
}
