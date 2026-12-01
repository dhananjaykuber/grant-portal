/**
 * Login Form block: front-end behaviour.
 *
 * Sends the form to POST /wp-json/grant-portal/v1/login in the
 * background (no page reload). The shared behaviour lives in
 * ../_shared/form.js; this file only adds the login rules.
 */
import { __ } from '@wordpress/i18n';

import { initForm } from '../_shared/form';

/**
 * Checks one field. Messages match the server's (Users\Login).
 *
 * @param {string} name  Field name.
 * @param {string} value Field value.
 * @return {string} Error message, or '' when valid.
 */
function validateField( name, value ) {
	switch ( name ) {
		case 'email':
			return value.trim()
				? ''
				: __( 'Please enter your email address.', 'grant-portal' );
		case 'password':
			return value
				? ''
				: __( 'Please enter your password.', 'grant-portal' );
		default:
			return '';
	}
}

document
	.querySelectorAll( '.wp-block-grant-portal-login-form' )
	.forEach( ( wrapper ) =>
		initForm( wrapper, {
			validateField,
			busyLabel: __( 'Logging in…', 'grant-portal' ),
		} )
	);
