/**
 * Registration Form block: front-end behaviour.
 *
 * Sends the form to POST /wp-json/grant-portal/v1/register in the
 * background (no page reload). The shared behaviour lives in
 * ../_shared/form.js; this file only adds the registration rules.
 */
import { __, sprintf } from '@wordpress/i18n';

import { initForm } from '../_shared/form';

/**
 * Checks one field. Messages match the server's (Users\Registration).
 *
 * @param {string}          name  Field name.
 * @param {string}          value Field value.
 * @param {HTMLFormElement} form  The form (for data-min-password).
 * @return {string} Error message, or '' when valid.
 */
function validateField( name, value, form ) {
	const trimmed = value.trim();
	const minPassword = Number( form.dataset.minPassword ) || 8;

	switch ( name ) {
		case 'first_name':
			return trimmed
				? ''
				: __( 'Please enter your first name.', 'grant-portal' );
		case 'last_name':
			return trimmed
				? ''
				: __( 'Please enter your last name.', 'grant-portal' );
		case 'organisation':
			return trimmed
				? ''
				: __(
						"Please enter your organisation's name.",
						'grant-portal'
					);
		case 'email':
			return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( trimmed )
				? ''
				: __( 'Please enter a valid email address.', 'grant-portal' );
		case 'password':
			return value.length >= minPassword
				? ''
				: sprintf(
						/* translators: %d: Minimum number of characters. */
						__(
							'Your password must be at least %d characters long.',
							'grant-portal'
						),
						minPassword
					);
		default:
			return '';
	}
}

document
	.querySelectorAll( '.wp-block-grant-portal-registration-form' )
	.forEach( ( wrapper ) =>
		initForm( wrapper, {
			validateField,
			busyLabel: __( 'Creating account…', 'grant-portal' ),
		} )
	);
