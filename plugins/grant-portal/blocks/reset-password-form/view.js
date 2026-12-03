/**
 * Reset Password Form block: front-end behaviour.
 *
 * Sends the new password to POST /wp-json/grant-portal/v1/password/reset
 * in the background; the server logs the user in and says where to go.
 * Shared behaviour lives in ../_shared/form.js.
 *
 * The secret key is removed from the address bar straight away, so it
 * does not stay in the browser history or get shared by accident (the
 * form keeps its own copy in a hidden field).
 */
import { __, sprintf } from '@wordpress/i18n';

import { initForm } from '../_shared/form';

/**
 * Checks the password field. Message matches the server's.
 *
 * @param {string}          name  Field name.
 * @param {string}          value Field value.
 * @param {HTMLFormElement} form  The form (for data-min-password).
 * @return {string} Error message, or '' when valid.
 */
function validateField( name, value, form ) {
	const minPassword = Number( form.dataset.minPassword ) || 8;

	if ( name !== 'password' || value.length >= minPassword ) {
		return '';
	}

	return sprintf(
		/* translators: %d: Minimum number of characters. */
		__(
			'Your password must be at least %d characters long.',
			'grant-portal'
		),
		minPassword
	);
}

if ( window.location.search.includes( 'key=' ) ) {
	window.history.replaceState( null, '', window.location.pathname );
}

document
	.querySelectorAll( '.wp-block-grant-portal-reset-password-form' )
	.forEach( ( wrapper ) =>
		initForm( wrapper, {
			validateField,
			busyLabel: __( 'Saving…', 'grant-portal' ),
		} )
	);
