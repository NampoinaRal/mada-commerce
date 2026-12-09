/**
 * WordPress dependencies
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	ExternalLink,
	Notice,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { request } from '../api/client';
import { useApi } from '../api/use-api';
import ApiErrorNotice from '../components/api-error-notice';
import FieldError from '../components/field-error';
import LoadingState from '../components/loading-state';
import Screen from '../components/screen';
import { useForm } from '../components/use-form';
import { useUnsavedChangesGuard } from '../components/use-unsaved-changes-guard';

const EMPTY = {
	shop_name: '',
	whatsapp_enabled: false,
	whatsapp_phone: '',
	messenger_enabled: false,
	messenger_url: '',
};

/**
 * Form values of the settings.
 *
 * @param {Object} settings Settings, as the API returns them.
 * @return {Object} Values.
 */
export function toSettingsForm( settings ) {
	const { whatsapp, messenger } = settings.contact_channels;

	return {
		shop_name: settings.shop_name,
		whatsapp_enabled: whatsapp.enabled,
		whatsapp_phone: whatsapp.phone,
		messenger_enabled: messenger.enabled,
		messenger_url: messenger.url,
	};
}

/**
 * Request body of the changed settings. The API accepts partial changes at every level.
 *
 * @param {Object} changed Changed values.
 * @return {Object} Body.
 */
export function settingsPayload( changed ) {
	const body = {};
	const channels = {};

	if ( 'shop_name' in changed ) {
		body.shop_name = changed.shop_name.trim();
	}
	[
		[ 'whatsapp', 'enabled' ],
		[ 'whatsapp', 'phone' ],
		[ 'messenger', 'enabled' ],
		[ 'messenger', 'url' ],
	].forEach( ( [ channel, field ] ) => {
		const key = `${ channel }_${ field }`;
		if ( key in changed ) {
			channels[ channel ] = {
				...channels[ channel ],
				[ field ]:
					typeof changed[ key ] === 'string'
						? changed[ key ].trim()
						: changed[ key ],
			};
		}
	} );
	if ( Object.keys( channels ).length > 0 ) {
		body.contact_channels = channels;
	}

	return body;
}

/**
 * Settings of the shop and its contact channels. Owners only.
 *
 * @return {Element} Element.
 */
export default function Settings() {
	const loaded = useApi( '/settings' );
	const form = useForm( EMPTY );
	const [ etag, setEtag ] = useState( null );
	const [ saved, setSaved ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const { values, fieldErrors } = form;

	// Each read, including a reload after a conflict, starts again from the stored settings.
	useEffect( () => {
		if ( loaded.data ) {
			form.reset( toSettingsForm( loaded.data ) );
			setSaved( loaded.data );
			setEtag( loaded.etag );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Runs for each read.
	}, [ loaded.data, loaded.etag ] );

	useUnsavedChangesGuard(
		form.isDirty && ! form.isSaving,
		__( 'The settings are not saved. Leave anyway?', 'mada-commerce' )
	);

	const save = async ( event ) => {
		event.preventDefault();
		setNotice( null );
		let response;
		const succeeded = await form.submit( async () => {
			response = await request( '/settings', {
				method: 'PATCH',
				data: settingsPayload( form.changed ),
				etag,
			} );
		} );
		if ( succeeded ) {
			form.reset( toSettingsForm( response.data ) );
			setSaved( response.data );
			setEtag( response.etag );
			setNotice( __( 'Settings saved.', 'mada-commerce' ) );
		}
	};

	const describedBy = ( key ) =>
		fieldErrors[ key ] ? `madacommerce-error-${ key }` : undefined;
	const errorFor = ( key ) => (
		<FieldError
			id={ `madacommerce-error-${ key }` }
			messages={ fieldErrors[ key ] }
		/>
	);

	if ( ! saved ) {
		return (
			<Screen title={ __( 'Settings', 'mada-commerce' ) }>
				<ApiErrorNotice
					error={ loaded.error }
					onRetry={ loaded.reload }
				/>
				{ loaded.isLoading && <LoadingState /> }
			</Screen>
		);
	}

	const { whatsapp, messenger } = saved.contact_channels;
	const noChannel = ! whatsapp.enabled && ! messenger.enabled;

	return (
		<Screen title={ __( 'Settings', 'mada-commerce' ) }>
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( null ) }>
					{ notice }
				</Notice>
			) }
			{ noChannel && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'No contact channel is enabled: buyers cannot send their selection. Enable WhatsApp or Messenger below.',
						'mada-commerce'
					) }
				</Notice>
			) }
			<ApiErrorNotice error={ form.error } onReload={ loaded.reload } />

			<form
				className="madacommerce-settings"
				onSubmit={ save }
				noValidate
			>
				<Card>
					<CardHeader>
						<h2>{ __( 'Shop', 'mada-commerce' ) }</h2>
					</CardHeader>
					<CardBody>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Shop name', 'mada-commerce' ) }
							help={ __(
								'Shown to buyers in the message that sends their selection.',
								'mada-commerce'
							) }
							value={ values.shop_name }
							onChange={ form.field( 'shop_name' ) }
							aria-describedby={ describedBy( 'shop_name' ) }
						/>
						{ errorFor( 'shop_name' ) }
					</CardBody>
				</Card>

				<Card>
					<CardHeader>
						<h2>{ __( 'WhatsApp', 'mada-commerce' ) }</h2>
					</CardHeader>
					<CardBody>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Buyers can send their selection on WhatsApp',
								'mada-commerce'
							) }
							checked={ values.whatsapp_enabled }
							onChange={ form.field( 'whatsapp_enabled' ) }
						/>
						{ errorFor( 'contact_channels.whatsapp.enabled' ) }
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="tel"
							label={ __( 'WhatsApp number', 'mada-commerce' ) }
							help={ __(
								'International format, with the country code: for example 261 34 00 000 00.',
								'mada-commerce'
							) }
							value={ values.whatsapp_phone }
							onChange={ form.field( 'whatsapp_phone' ) }
							aria-describedby={ describedBy(
								'contact_channels.whatsapp.phone'
							) }
						/>
						{ errorFor( 'contact_channels.whatsapp.phone' ) }
						{ whatsapp.phone && (
							<p>
								<ExternalLink
									href={ `https://wa.me/${ whatsapp.phone }` }
								>
									{ __(
										'Try the saved number',
										'mada-commerce'
									) }
								</ExternalLink>
							</p>
						) }
					</CardBody>
				</Card>

				<Card>
					<CardHeader>
						<h2>{ __( 'Messenger', 'mada-commerce' ) }</h2>
					</CardHeader>
					<CardBody>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Buyers can send their selection on Messenger',
								'mada-commerce'
							) }
							checked={ values.messenger_enabled }
							onChange={ form.field( 'messenger_enabled' ) }
						/>
						{ errorFor( 'contact_channels.messenger.enabled' ) }
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="url"
							label={ __( 'Messenger link', 'mada-commerce' ) }
							help={ __(
								'The link of your Facebook page on Messenger, for example https://m.me/your-page.',
								'mada-commerce'
							) }
							value={ values.messenger_url }
							onChange={ form.field( 'messenger_url' ) }
							aria-describedby={ describedBy(
								'contact_channels.messenger.url'
							) }
						/>
						{ errorFor( 'contact_channels.messenger.url' ) }
						{ messenger.url && (
							<p>
								<ExternalLink href={ messenger.url }>
									{ __(
										'Try the saved link',
										'mada-commerce'
									) }
								</ExternalLink>
							</p>
						) }
					</CardBody>
				</Card>

				<div className="madacommerce-form-buttons is-start">
					<Button
						__next40pxDefaultSize
						variant="primary"
						type="submit"
						isBusy={ form.isSaving }
						disabled={ ! form.isDirty || form.isSaving }
						accessibleWhenDisabled
					>
						{ __( 'Save the settings', 'mada-commerce' ) }
					</Button>
				</div>
			</form>
		</Screen>
	);
}
