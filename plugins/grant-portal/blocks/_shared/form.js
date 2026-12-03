/**
 * Shared front-end behaviour for the plugin's forms (registration, login).
 *
 * Each block's view.js calls initForm() with its own field rules:
 * - checks a field when the visitor leaves it, and again while they fix it,
 * - on submit, checks every field, then sends the form to the REST API
 *   in the background (path from the form's data-rest-path): no page reload,
 * - shows the server's errors under each field, or a message above the form,
 * - moves on to the URL the server returns (or calls onSuccess instead).
 *
 * Expected markup (see the blocks' render.php):
 *   <p class="gp-form__notice" role="alert" hidden></p>
 *   <form data-rest-path="grant-portal/v1/…">
 *     <div data-field="email"> <input> <p class="gp-form__help"> <p class="gp-form__error" hidden> </div>
 *   </form>
 *
 * The server always checks everything again: these checks only help sooner.
 *
 * Invisible CAPTCHA: when the form has data-recaptcha (the site key, set by
 * Security\Recaptcha), a token is fetched from Google right before sending
 * and sent as "captcha". Usually invisible; Google shows a picture puzzle
 * only when unsure. Each attempt gets a fresh token (tokens work once).
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

/**
 * Shows or clears the error under one field, and tells screen readers.
 *
 * @param {HTMLFormElement} form    The form.
 * @param {string}          name    Field name.
 * @param {string}          message Error message, or '' to clear.
 */
export function setFieldError( form, name, message ) {
	const field = form.querySelector( `[data-field="${ name }"]` );

	if ( ! field ) {
		return;
	}

	const input = field.querySelector( 'input, select, textarea' );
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
export function setNotice( notice, message ) {
	notice.textContent = message;
	notice.hidden = ! message;
}

/**
 * Shows errors for several fields and moves focus to the first one.
 *
 * @param {HTMLFormElement}        form   The form.
 * @param {Object<string, string>} errors Messages keyed by field name.
 */
export function showErrors( form, errors ) {
	Object.entries( errors ).forEach( ( [ name, message ] ) =>
		setFieldError( form, name, message )
	);

	form.querySelector( '[aria-invalid="true"]' )?.focus();
}

/**
 * Locks or unlocks the form while it is being sent.
 *
 * @param {HTMLButtonElement} button    The submit button.
 * @param {boolean}           busy      Whether the form is being sent.
 * @param {string}            busyLabel Button text while busy, e.g. "Logging in…".
 */
export function setBusy( button, busy, busyLabel ) {
	if ( ! button.dataset.label ) {
		button.dataset.label = button.textContent;
	}

	button.disabled = busy;
	button.setAttribute( 'aria-busy', String( busy ) );
	button.textContent = busy ? busyLabel : button.dataset.label;
}

/**
 * Waits for Google's reCAPTCHA script (loaded with "defer").
 *
 * @return {Promise<Object>} window.grecaptcha, or rejects after 10 seconds
 *                           (e.g. blocked by an ad blocker).
 */
function recaptchaReady() {
	return new Promise( ( resolve, reject ) => {
		const started = Date.now();
		const check = () => {
			if ( window.grecaptcha?.render ) {
				window.grecaptcha.ready( () => resolve( window.grecaptcha ) );
			} else if ( Date.now() - started > 10000 ) {
				reject( new Error( 'recaptcha-unavailable' ) );
			} else {
				setTimeout( check, 100 );
			}
		};
		check();
	} );
}

/**
 * Widget per form, created on first use: { id, resolve }.
 */
const widgets = new WeakMap();

/**
 * Gets a fresh CAPTCHA token for the form. Resolves when Google is
 * satisfied (straight away, or after the visitor solves a puzzle).
 * If the visitor closes the puzzle, it never resolves; submitting
 * again starts a new attempt.
 *
 * @param {HTMLFormElement} form The form (with data-recaptcha).
 * @return {Promise<string>} Token.
 */
async function recaptchaToken( form ) {
	const grecaptcha = await recaptchaReady();

	return new Promise( ( resolve ) => {
		let widget = widgets.get( form );

		if ( ! widget ) {
			widget = {};
			widget.id = grecaptcha.render(
				form.querySelector( '.gp-form__captcha' ),
				{
					sitekey: form.dataset.recaptcha,
					size: 'invisible',
					badge: 'inline',
					callback: ( token ) => widget.resolve?.( token ),
				}
			);
			widgets.set( form, widget );
		}

		widget.resolve = resolve;
		grecaptcha.reset( widget.id );
		grecaptcha.execute( widget.id );
	} );
}

/**
 * Wires up one form.
 *
 * @param {HTMLElement}                                                    wrapper               The block's outer element.
 * @param {Object}                                                         options               Form settings.
 * @param {(name: string, value: string, form: HTMLFormElement) => string} options.validateField Returns the error message for a field, or '' when valid.
 * @param {string}                                                         options.busyLabel     Button text while sending.
 * @param {(response: Object, form: HTMLFormElement) => void}              [options.onSuccess]   Called with the server's reply instead of moving to response.redirect (e.g. to show a "check your email" message).
 */
export function initForm( wrapper, { validateField, busyLabel, onSuccess } ) {
	const form = wrapper.querySelector( 'form' );

	if ( ! form ) {
		return;
	}

	const notice = wrapper.querySelector( '.gp-form__notice[role="alert"]' );
	const button = form.querySelector( '[type="submit"]' );
	const check = ( input ) =>
		setFieldError(
			form,
			input.name,
			validateField( input.name, input.value, form )
		);

	// Check a field when the visitor leaves it...
	form.addEventListener( 'focusout', ( event ) => {
		const input = event.target;

		if ( input.closest( '[data-field]' ) && input.value ) {
			check( input );
		}
	} );

	// ...and while they fix a field that has an error.
	form.addEventListener( 'input', ( event ) => {
		if ( event.target.getAttribute( 'aria-invalid' ) === 'true' ) {
			check( event.target );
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
			errors[ name ] = validateField( name, data[ name ] ?? '', form );
		} );

		showErrors( form, errors );

		if ( Object.values( errors ).some( Boolean ) ) {
			setNotice(
				notice,
				__( 'Please fix the highlighted fields below.', 'grant-portal' )
			);
			return;
		}

		// Invisible CAPTCHA first (only when switched on).
		if ( form.dataset.recaptcha ) {
			try {
				data.captcha = await recaptchaToken( form );
			} catch {
				setNotice(
					notice,
					__(
						'The security check could not load. Please check your connection (or turn off blockers for this site) and try again.',
						'grant-portal'
					)
				);
				return;
			}
		}

		setBusy( button, true, busyLabel );

		try {
			const response = await apiFetch( {
				path: form.dataset.restPath,
				method: 'POST',
				data,
			} );

			if ( onSuccess ) {
				setBusy( button, false, busyLabel );
				onSuccess( response, form );
				return;
			}

			// Done: move on (the button stays locked).
			window.location.assign( response.redirect );
		} catch ( error ) {
			setBusy( button, false, busyLabel );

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
