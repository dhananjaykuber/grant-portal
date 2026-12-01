/**
 * Registration Form block: front-end behaviour.
 *
 * - Checks each field when the visitor leaves it, and again while they fix it.
 * - On submit, sends the form to the REST API in the background
 *   (POST /wp-json/grant-portal/v1/register): no page reload.
 * - Shows the server's errors under each field, or moves on when the
 *   account is created.
 *
 * The server always checks everything again: these checks are only
 * here to help the visitor sooner.
 */
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Checks one field. Messages match the server's (Users\Registration).
 *
 * @param {string} name        Field name.
 * @param {string} value       Field value.
 * @param {number} minPassword Shortest password allowed.
 * @return {string} Error message, or '' when valid.
 */
function validateField( name, value, minPassword ) {
	const trimmed = value.trim();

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

/**
 * Shows or clears the error under one field, and tells screen readers.
 *
 * @param {HTMLFormElement} form    The form.
 * @param {string}          name    Field name.
 * @param {string}          message Error message, or '' to clear.
 */
function setFieldError( form, name, message ) {
	const field = form.querySelector( `[data-field="${ name }"]` );

	if ( ! field ) {
		return;
	}

	const input = field.querySelector( 'input' );
	const slot = field.querySelector( '.gp-form__error' );
	const help = field.querySelector( '.gp-form__help' );

	slot.textContent = message;
	slot.hidden = ! message;
	field.classList.toggle( 'has-error', Boolean( message ) );

	if ( message ) {
		input.setAttribute( 'aria-invalid', 'true' );
	} else {
		input.removeAttribute( 'aria-invalid' );
	}

	// Screen readers read the help text, and the error when there is one.
	const describedBy = [ help?.id, message ? slot.id : '' ].filter( Boolean );

	if ( describedBy.length ) {
		input.setAttribute( 'aria-describedby', describedBy.join( ' ' ) );
	} else {
		input.removeAttribute( 'aria-describedby' );
	}
}

/**
 * Shows or hides the message above the form.
 *
 * @param {HTMLElement} notice  The message element.
 * @param {string}      message Text, or '' to hide.
 */
function setNotice( notice, message ) {
	notice.textContent = message;
	notice.hidden = ! message;
}

/**
 * Shows errors for several fields and moves focus to the first one.
 *
 * @param {HTMLFormElement}        form   The form.
 * @param {Object<string, string>} errors Messages keyed by field name.
 */
function showErrors( form, errors ) {
	Object.entries( errors ).forEach( ( [ name, message ] ) =>
		setFieldError( form, name, message )
	);

	form.querySelector( '[aria-invalid="true"]' )?.focus();
}

/**
 * Locks or unlocks the form while it is being sent.
 *
 * @param {HTMLButtonElement} button The submit button.
 * @param {boolean}           busy   Whether the form is being sent.
 */
function setBusy( button, busy ) {
	if ( ! button.dataset.label ) {
		button.dataset.label = button.textContent;
	}

	button.disabled = busy;
	button.setAttribute( 'aria-busy', String( busy ) );
	button.textContent = busy
		? __( 'Creating account…', 'grant-portal' )
		: button.dataset.label;
}

/**
 * Wires up one registration form.
 *
 * @param {HTMLElement} wrapper The block's outer element.
 */
function initForm( wrapper ) {
	const form = wrapper.querySelector( 'form' );
	const notice = wrapper.querySelector( '.gp-form__notice[role="alert"]' );
	const button = form.querySelector( '[type="submit"]' );
	const path = form.dataset.restPath;
	const minPassword = Number( form.dataset.minPassword ) || 8;

	// Check a field when the visitor leaves it...
	form.addEventListener( 'focusout', ( event ) => {
		const input = event.target;

		if ( input.name && input.closest( '[data-field]' ) && input.value ) {
			setFieldError(
				form,
				input.name,
				validateField( input.name, input.value, minPassword )
			);
		}
	} );

	// ...and while they fix a field that has an error.
	form.addEventListener( 'input', ( event ) => {
		const input = event.target;

		if ( input.getAttribute( 'aria-invalid' ) === 'true' ) {
			setFieldError(
				form,
				input.name,
				validateField( input.name, input.value, minPassword )
			);
		}
	} );

	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		setNotice( notice, '' );

		const data = Object.fromEntries( new FormData( form ) );

		// Check every field first, so the visitor sees all problems at once.
		const errors = {};

		form.querySelectorAll( '[data-field]' ).forEach( ( field ) => {
			const name = field.dataset.field;
			errors[ name ] = validateField(
				name,
				data[ name ] ?? '',
				minPassword
			);
		} );

		const hasErrors = Object.values( errors ).some( Boolean );

		showErrors( form, errors );

		if ( hasErrors ) {
			setNotice(
				notice,
				__( 'Please fix the highlighted fields below.', 'grant-portal' )
			);
			return;
		}

		setBusy( button, true );

		try {
			const response = await apiFetch( { path, method: 'POST', data } );

			// Account created and logged in: move on (button stays locked).
			window.location.assign( response.redirect );
		} catch ( error ) {
			setBusy( button, false );

			// Already logged in (e.g. in another tab): just move on.
			if ( error?.data?.redirect ) {
				window.location.assign( error.data.redirect );
				return;
			}

			if ( error?.data?.errors ) {
				showErrors( form, error.data.errors );
			}

			setNotice(
				notice,
				error?.message ||
					__(
						'Something went wrong. Please try again.',
						'grant-portal'
					)
			);
		}
	} );
}

document
	.querySelectorAll( '.wp-block-grant-portal-registration-form' )
	.forEach( ( wrapper ) => {
		if ( wrapper.querySelector( 'form' ) ) {
			initForm( wrapper );
		}
	} );
