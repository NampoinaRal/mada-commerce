/**
 * WordPress dependencies
 */
import { createRoot } from '@wordpress/element';

/**
 * Internal dependencies
 */
import App from './app';
import { getBootData } from './boot';
import './style.scss';

const root = document.getElementById( 'madacommerce-admin' );

if ( root ) {
	createRoot( root ).render( <App screen={ getBootData().screen } /> );
}
