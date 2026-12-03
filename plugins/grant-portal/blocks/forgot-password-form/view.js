/**
 * Forgot Password Form block: front-end behaviour.
 *
 * Sends the email to POST /wp-json/grant-portal/v1/password/forgot in the
 * background, then replaces the form with the server's "check your email"
 * message. Shared behaviour lives in ../_shared/form.js.
 */
import { __ } from '@wordpress/i18n';

import { initForm } from '../_shared/form';

/**
 * Checks the email field. Messages match the server's (Users\PasswordReset).
 *
 * @param {string} name  Field name.
 * @param {string} value Field value.
 * @return {string} Error message, or '' when valid.
 */
function validateField( name, value ) {
	if ( name !== 'email' ) {
		return '';
	}

	return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value.trim() )
		? ''
		: __( 'Please enter a valid email address.', 'grant-portal' );
}

document
	.querySelectorAll( '.wp-block-grant-portal-forgot-password-form' )
	.forEach( ( wrapper ) =>
		initForm( wrapper, {
			validateField,
			busyLabel: __( 'Sending…', 'grant-portal' ),
			onSuccess: ( response, form ) => {
				const success = wrapper.querySelector( '.gp-form__success' );

				success.querySelector( '.gp-form__success-text' ).textContent =
					response.message;
				success.hidden = false;
				form.hidden = true;
				success.focus();
			},
		} )
	);
