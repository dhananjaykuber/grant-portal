/**
 * Application Form block: front-end behaviour.
 *
 * 1. Starts or resumes the applicant's draft:  POST  /applications { program_id }
 * 2. Fills in saved values and shows step 1.
 * 3. "Save and continue" / "Save draft" save the current step:
 *                                              PATCH /applications/{id} { values }
 * 4. Documents upload as soon as they are chosen:
 *                                              POST   /applications/{id}/documents/{field}
 *                                              DELETE /applications/{id}/documents/{field}
 * 5. "Submit application" sends every field:   POST  /applications/{id}/submit
 *    Errors from the server are shown under each field, on the right step.
 * 6. Once submitted, shows a read-only summary instead of the form.
 *
 * Field rules come from the server (data-fields, built from FormSchema),
 * so the live checks here match the server's checks.
 */
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';

import { setBusy, setFieldError, setNotice } from '../_shared/form';

const rupees = new Intl.NumberFormat( 'en-IN', {
	style: 'currency',
	currency: 'INR',
	maximumFractionDigits: 0,
} );

/**
 * Formats whole rupees the Indian way: 500000 → "₹5,00,000".
 *
 * @param {number} amount Amount in rupees.
 * @return {string} Formatted amount.
 */
const formatRupees = ( amount ) => rupees.format( amount || 0 );

/**
 * Today's date as "YYYY-MM-DD".
 *
 * @return {string} Date.
 */
const today = () => new Date().toISOString().slice( 0, 10 );

/**
 * File size for people: 845 KB, 2.4 MB.
 *
 * @param {number} bytes Size in bytes.
 * @return {string} Size.
 */
const formatBytes = ( bytes ) =>
	bytes < 1024 * 1024
		? `${ Math.max( 1, Math.round( bytes / 1024 ) ) } KB`
		: `${ ( bytes / ( 1024 * 1024 ) ).toFixed( 1 ) } MB`;

/**
 * Whether a value counts as not filled in.
 *
 * @param {string}                         type  Field type.
 * @param {string|number|boolean|Object[]} value Value.
 * @return {boolean} Whether empty.
 */
function isEmpty( type, value ) {
	switch ( type ) {
		case 'checkbox':
			return value !== true;
		case 'budget':
			return ! Array.isArray( value ) || value.length === 0;
		case 'number':
			return value === '' || Number( value ) === 0;
		case 'file':
			return ! value;
		default:
			return String( value ).trim() === '';
	}
}

/**
 * Message for a required field that is empty.
 *
 * @param {string} type Field type.
 * @return {string} Message.
 */
function requiredMessage( type ) {
	switch ( type ) {
		case 'select':
			return __( 'Please choose one of the options.', 'grant-portal' );
		case 'checkbox':
			return __( 'Please tick this box to confirm.', 'grant-portal' );
		case 'budget':
			return __( 'Please add at least one budget line.', 'grant-portal' );
		case 'file':
			return __( 'Please upload this document.', 'grant-portal' );
		default:
			return __( 'This field is required.', 'grant-portal' );
	}
}

/**
 * Checks a budget (list of lines).
 *
 * @param {Object[]} lines    Budget lines.
 * @param {Object}   field    Field rules.
 * @param {boolean}  strict   Whether to check as for submitting.
 * @param {number}   maxAward Program's maximum award (0 = no limit).
 * @return {string} Error message, or ''.
 */
function checkBudget( lines, field, strict, maxAward ) {
	if ( lines.length > field.max_lines ) {
		return sprintf(
			/* translators: %d: Maximum number of budget lines. */
			__( 'A budget can have at most %d lines.', 'grant-portal' ),
			field.max_lines
		);
	}

	if ( ! strict ) {
		return '';
	}

	if (
		lines.some(
			( line ) => ! line.category || ! line.description || ! line.amount
		)
	) {
		return __(
			'Please fill in the category, description and amount for every budget line.',
			'grant-portal'
		);
	}

	const total = lines.reduce( ( sum, line ) => sum + line.amount, 0 );

	if ( maxAward && total > maxAward ) {
		return sprintf(
			/* translators: 1: Budget total, 2: Program's maximum award. */
			__(
				"Your total of %1$s is more than this program's maximum award of %2$s.",
				'grant-portal'
			),
			formatRupees( total ),
			formatRupees( maxAward )
		);
	}

	return '';
}

/**
 * Checks one field. Mirrors Applications\ApplicationValidator.
 *
 * @param {Object}                         field    Field rules from FormSchema.
 * @param {string|number|boolean|Object[]} value    Value.
 * @param {boolean}                        strict   Whether to check as for submitting.
 * @param {number}                         maxAward Program's maximum award.
 * @return {string} Error message, or ''.
 */
function checkField( field, value, strict, maxAward ) {
	if ( isEmpty( field.type, value ) ) {
		return strict && field.required ? requiredMessage( field.type ) : '';
	}

	if (
		field.max_length &&
		typeof value === 'string' &&
		value.length > field.max_length
	) {
		return sprintf(
			/* translators: %d: Maximum number of characters. */
			__( 'Please keep this under %d characters.', 'grant-portal' ),
			field.max_length
		);
	}

	switch ( field.type ) {
		case 'select':
			return Object.hasOwn( field.options, value )
				? ''
				: __( 'Please choose one of the options.', 'grant-portal' );
		case 'url':
			try {
				new URL( value );
				return '';
			} catch {
				return __(
					'Please enter a valid web address, starting with https://',
					'grant-portal'
				);
			}
		case 'tel':
			return /^[0-9+()\-\s]{7,20}$/.test( value )
				? ''
				: __( 'Please enter a valid phone number.', 'grant-portal' );
		case 'number': {
			const number = Number( value );
			return Number.isInteger( number ) &&
				number >= field.min &&
				number <= field.max
				? ''
				: sprintf(
						/* translators: 1: Lowest allowed number, 2: Highest allowed number. */
						__(
							'Please enter a number from %1$d to %2$d.',
							'grant-portal'
						),
						field.min,
						field.max
					);
		}
		case 'date':
			return strict && value < today()
				? __( 'The start date cannot be in the past.', 'grant-portal' )
				: '';
		case 'budget':
			return checkBudget( value, field, strict, maxAward );
		default:
			return '';
	}
}

/**
 * Wires up the application form.
 *
 * @param {HTMLElement} wrapper The block's outer element.
 */
function initApplication( wrapper ) {
	const fields = JSON.parse( wrapper.dataset.fields );
	const maxAward = Number( wrapper.dataset.maxAward ) || 0;
	const path = wrapper.dataset.restPath;

	const form = wrapper.querySelector( 'form' );
	const notice = wrapper.querySelector( '.gp-form__notice[role="alert"]' );
	const loading = wrapper.querySelector( '.gp-apply__loading' );
	const locked = wrapper.querySelector( '.gp-apply__locked' );
	const panels = [ ...form.querySelectorAll( '[data-panel]' ) ];
	const stepButtons = [ ...form.querySelectorAll( '.gp-steps__step' ) ];
	const back = form.querySelector( '.gp-apply__back' );
	const save = form.querySelector( '.gp-apply__save' );
	const next = form.querySelector( '.gp-apply__next' );
	const submit = form.querySelector( '.gp-apply__submit' );
	const saved = form.querySelector( '.gp-apply__saved' );
	const budget = form.querySelector( '[data-field="budget_lines"]' );
	const rowTemplate = budget.querySelector( '.gp-budget__row-template' );
	const rows = budget.querySelector( '.gp-budget__rows' );

	let application = null;
	let current = 0;
	let dirty = false;

	// Uploaded documents, by field name: { name, size, url, … } or null.
	const documents = {};

	const fieldElement = ( name ) =>
		form.querySelector( `[data-field="${ name }"]` );
	const namesInStep = ( step ) =>
		Object.keys( fields ).filter(
			( name ) => fields[ name ].step === step
		);

	// Fields saved with "Save" / "Submit" (documents are saved on upload).
	const savedNames = ( names ) =>
		names.filter( ( name ) => fields[ name ].type !== 'file' );

	/* ---------- Budget lines ---------- */

	function readBudget() {
		return [ ...rows.querySelectorAll( '.gp-budget__row' ) ]
			.map( ( row ) => ( {
				category: row.querySelector( '[name="category"]' ).value,
				description: row
					.querySelector( '[name="description"]' )
					.value.trim(),
				amount:
					Number( row.querySelector( '[name="amount"]' ).value ) || 0,
			} ) )
			.filter(
				( line ) => line.category || line.description || line.amount
			);
	}

	function updateTotal() {
		const total = readBudget().reduce(
			( sum, line ) => sum + line.amount,
			0
		);
		const totalElement = budget.querySelector( '.gp-budget__total' );

		budget.querySelector( '.gp-budget__total-amount' ).textContent =
			formatRupees( total );
		totalElement.classList.toggle(
			'is-over',
			Boolean( maxAward ) && total > maxAward
		);
	}

	function addRow( line = {} ) {
		const row = rowTemplate.content.firstElementChild.cloneNode( true );

		row.querySelector( '[name="category"]' ).value = line.category || '';
		row.querySelector( '[name="description"]' ).value =
			line.description || '';
		row.querySelector( '[name="amount"]' ).value = line.amount || '';
		rows.append( row );

		return row;
	}

	budget.querySelector( '.gp-budget__add' ).addEventListener( 'click', () => {
		if ( rows.children.length < fields.budget_lines.max_lines ) {
			addRow().querySelector( 'select' ).focus();
			dirty = true;
		}
	} );

	rows.addEventListener( 'click', ( event ) => {
		if ( ! event.target.closest( '.gp-budget__remove' ) ) {
			return;
		}

		event.target.closest( '.gp-budget__row' ).remove();

		if ( ! rows.children.length ) {
			addRow();
		}

		dirty = true;
		updateTotal();
	} );

	rows.addEventListener( 'input', updateTotal );

	/* ---------- Documents ---------- */

	function setUploadStatus( name, message ) {
		const status =
			fieldElement( name ).querySelector( '.gp-upload__status' );
		status.textContent = message;
		status.hidden = ! message;
	}

	function renderDocument( name, document ) {
		const element = fieldElement( name );

		documents[ name ] = document || null;
		element.querySelector( '.gp-upload__empty' ).hidden =
			Boolean( document );
		element.querySelector( '.gp-upload__file' ).hidden = ! document;

		if ( document ) {
			const link = element.querySelector( '.gp-upload__name' );
			link.textContent = document.name;
			link.href = document.url;
			element.querySelector( '.gp-upload__meta' ).textContent =
				formatBytes( document.size );
		}
	}

	async function uploadDocument( input ) {
		const name = input.name;
		const field = fields[ name ];
		const file = input.files[ 0 ];
		const extension = file.name.split( '.' ).pop().toLowerCase();

		setNotice( notice, '' );
		setFieldError( form, name, '' );

		// Same checks as the server, so problems show at once.
		if ( ! field.accept.includes( extension ) ) {
			setFieldError(
				form,
				name,
				__( 'Please upload a PDF, JPG or PNG file.', 'grant-portal' )
			);
			input.value = '';
			return;
		}

		if ( file.size > field.max_size ) {
			setFieldError(
				form,
				name,
				sprintf(
					/* translators: %s: Maximum file size, e.g. "5.0 MB". */
					__(
						'This file is too large. The limit is %s.',
						'grant-portal'
					),
					formatBytes( field.max_size )
				)
			);
			input.value = '';
			return;
		}

		const body = new window.FormData();
		body.append( 'file', file );
		setUploadStatus( name, __( 'Uploading…', 'grant-portal' ) );

		try {
			renderDocument(
				name,
				await apiFetch( {
					path: `${ path }/${ application.id }/documents/${ name }`,
					method: 'POST',
					body,
				} )
			);
		} catch ( error ) {
			handleError( error );
		} finally {
			setUploadStatus( name, '' );
			input.value = '';
		}
	}

	async function removeDocument( name ) {
		setUploadStatus( name, __( 'Removing…', 'grant-portal' ) );

		try {
			await apiFetch( {
				path: `${ path }/${ application.id }/documents/${ name }`,
				method: 'DELETE',
			} );
			renderDocument( name, null );
		} catch ( error ) {
			handleError( error );
		} finally {
			setUploadStatus( name, '' );
		}
	}

	form.addEventListener( 'change', ( event ) => {
		if (
			event.target.classList.contains( 'gp-upload__input' ) &&
			event.target.files.length
		) {
			uploadDocument( event.target );
		}
	} );

	form.addEventListener( 'click', ( event ) => {
		const remove = event.target.closest( '.gp-upload__remove' );

		if ( remove ) {
			removeDocument( remove.closest( '[data-field]' ).dataset.field );
		}
	} );

	/* ---------- Reading and writing values ---------- */

	function readValue( name ) {
		const field = fields[ name ];

		if ( field.type === 'budget' ) {
			return readBudget();
		}

		if ( field.type === 'file' ) {
			return documents[ name ] || null;
		}

		const input = fieldElement( name ).querySelector(
			'input, select, textarea'
		);

		return field.type === 'checkbox' ? input.checked : input.value;
	}

	function readValues( names ) {
		return Object.fromEntries(
			names.map( ( name ) => [ name, readValue( name ) ] )
		);
	}

	function updateCounter( textarea ) {
		const count = textarea
			.closest( '.gp-form__field' )
			.querySelector( '.gp-form__count' );

		if ( count ) {
			count.textContent = textarea.value.length;
		}
	}

	function writeValues( values ) {
		Object.entries( values ).forEach( ( [ name, value ] ) => {
			const field = fields[ name ];

			if ( ! field ) {
				return;
			}

			if ( field.type === 'file' ) {
				renderDocument( name, value );
				return;
			}

			if ( field.type === 'budget' ) {
				rows.replaceChildren();
				( value.length ? value : [ {} ] ).forEach( ( line ) =>
					addRow( line )
				);
				updateTotal();
				return;
			}

			const input = fieldElement( name ).querySelector(
				'input, select, textarea'
			);

			if ( field.type === 'checkbox' ) {
				input.checked = Boolean( value );
			} else {
				input.value = field.type === 'number' && ! value ? '' : value;
			}

			if ( input.tagName === 'TEXTAREA' ) {
				updateCounter( input );
			}
		} );
	}

	/* ---------- Errors ---------- */

	function clearErrors( names ) {
		names.forEach( ( name ) => setFieldError( form, name, '' ) );
	}

	function showErrors( errors ) {
		Object.entries( errors ).forEach( ( [ name, message ] ) =>
			setFieldError( form, name, message )
		);
	}

	function checkStep( step, strict ) {
		const errors = {};

		namesInStep( step ).forEach( ( name ) => {
			const message = checkField(
				fields[ name ],
				readValue( name ),
				strict,
				maxAward
			);

			if ( message ) {
				errors[ name ] = message;
			}
		} );

		return errors;
	}

	/* ---------- Review summary ---------- */

	function displayValue( field, value ) {
		switch ( field.type ) {
			case 'select':
				return field.options[ value ] || '';
			case 'number':
				return Number( value ) ? String( value ) : '';
			case 'file':
				return value?.name || '';
			case 'budget':
				return value.length
					? value
							.map(
								( line ) =>
									`${
										fields.budget_lines.options[
											line.category
										] || '—'
									} · ${ line.description } · ${ formatRupees(
										line.amount
									) }`
							)
							.join( '\n' )
					: '';
			default:
				return String( value ?? '' ).trim();
		}
	}

	function renderReview( container, values, editable ) {
		container.replaceChildren();

		panels
			.map( ( panel ) => panel.dataset.panel )
			.forEach( ( step ) => {
				const names = namesInStep( step ).filter(
					( name ) => fields[ name ].type !== 'checkbox'
				);

				if ( ! names.length ) {
					return;
				}

				const section = document.createElement( 'section' );
				const heading = document.createElement( 'h3' );
				const list = document.createElement( 'dl' );

				section.className = 'gp-review__section';
				heading.textContent = stepButtons
					.find( ( button ) => button.dataset.step === step )
					.querySelector( '.gp-steps__label' ).textContent;
				section.append( heading );

				if ( editable ) {
					const edit = document.createElement( 'button' );
					edit.type = 'button';
					edit.className = 'gp-review__edit';
					edit.textContent = __( 'Edit', 'grant-portal' );
					edit.addEventListener( 'click', () =>
						goTo(
							panels.findIndex(
								( p ) => p.dataset.panel === step
							)
						)
					);
					section.append( edit );
				}

				names.forEach( ( name ) => {
					const field = fields[ name ];
					const term = document.createElement( 'dt' );
					const detail = document.createElement( 'dd' );
					const text = displayValue( field, values[ name ] );

					term.textContent = field.label;

					if ( text ) {
						detail.textContent = text;
					} else {
						detail.textContent = field.required
							? __( 'Missing', 'grant-portal' )
							: '—';
						detail.classList.toggle( 'is-missing', field.required );
					}

					list.append( term, detail );
				} );

				if ( step === 'budget' ) {
					const term = document.createElement( 'dt' );
					const detail = document.createElement( 'dd' );
					term.textContent = __( 'Total requested', 'grant-portal' );
					detail.textContent = formatRupees(
						( values.budget_lines || [] ).reduce(
							( sum, line ) => sum + Number( line.amount ),
							0
						)
					);
					list.append( term, detail );
				}

				section.append( list );
				container.append( section );
			} );
	}

	/* ---------- Steps ---------- */

	function goTo( index ) {
		current = Math.max( 0, Math.min( index, panels.length - 1 ) );
		const isLast = current === panels.length - 1;

		panels.forEach( ( panel, i ) => ( panel.hidden = i !== current ) );
		stepButtons.forEach( ( button, i ) => {
			if ( i === current ) {
				button.setAttribute( 'aria-current', 'step' );
			} else {
				button.removeAttribute( 'aria-current' );
			}
		} );

		back.hidden = current === 0;
		next.hidden = isLast;
		submit.hidden = ! isLast;

		if ( isLast ) {
			renderReview(
				form.querySelector( '[data-review="form"]' ),
				readValues( Object.keys( fields ) ),
				true
			);
		}

		const title = panels[ current ].querySelector(
			'.gp-apply__panel-title'
		);
		title.setAttribute( 'tabindex', '-1' );
		title.focus( { preventScroll: true } );
		wrapper.scrollIntoView( { behavior: 'smooth', block: 'start' } );
	}

	stepButtons.forEach( ( button, i ) =>
		button.addEventListener( 'click', () => goTo( i ) )
	);
	back.addEventListener( 'click', () => goTo( current - 1 ) );

	/* ---------- Saving and submitting ---------- */

	function showLocked( app ) {
		form.hidden = true;
		locked.hidden = false;
		locked.querySelector( '.gp-apply__status' ).textContent = sprintf(
			/* translators: %s: Application status, e.g. "Submitted". */
			__( 'Status: %s', 'grant-portal' ),
			app.status_label
		);
		renderReview(
			locked.querySelector( '[data-review="locked"]' ),
			app.values,
			false
		);
	}

	function handleError( error ) {
		if ( error?.data?.errors ) {
			showErrors( error.data.errors );

			// Go to the first step that has a problem.
			const firstStep = Object.keys( error.data.errors )
				.map( ( name ) => fields[ name ]?.step )
				.find( Boolean );
			const index = panels.findIndex(
				( panel ) => panel.dataset.panel === firstStep
			);

			if ( index !== -1 && index !== current ) {
				goTo( index );
			}
		}

		setNotice(
			notice,
			error?.message ||
				__( 'Something went wrong. Please try again.', 'grant-portal' )
		);
	}

	async function saveStep( button, busyLabel ) {
		const step = panels[ current ].dataset.panel;
		const names = namesInStep( step );

		setNotice( notice, '' );
		clearErrors( names );

		const errors = checkStep( step, false );

		if ( Object.keys( errors ).length ) {
			showErrors( errors );
			setNotice(
				notice,
				__( 'Please fix the highlighted fields below.', 'grant-portal' )
			);
			return false;
		}

		setBusy( button, true, busyLabel );

		try {
			application = await apiFetch( {
				path: `${ path }/${ application.id }`,
				method: 'PATCH',
				data: { values: readValues( savedNames( names ) ) },
			} );
			dirty = false;
			saved.textContent = sprintf(
				/* translators: %s: Time, e.g. "11:42". */
				__( 'Draft saved at %s', 'grant-portal' ),
				new Date().toLocaleTimeString( [], {
					hour: '2-digit',
					minute: '2-digit',
				} )
			);
			return true;
		} catch ( error ) {
			handleError( error );
			return false;
		} finally {
			setBusy( button, false, busyLabel );
		}
	}

	save.addEventListener( 'click', () =>
		saveStep( save, __( 'Saving…', 'grant-portal' ) )
	);

	next.addEventListener( 'click', async () => {
		if ( await saveStep( next, __( 'Saving…', 'grant-portal' ) ) ) {
			goTo( current + 1 );
		}
	} );

	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		setNotice( notice, '' );
		clearErrors( Object.keys( fields ) );

		setBusy( submit, true, __( 'Submitting…', 'grant-portal' ) );

		try {
			application = await apiFetch( {
				path: `${ path }/${ application.id }/submit`,
				method: 'POST',
				data: {
					values: readValues( savedNames( Object.keys( fields ) ) ),
				},
			} );
			dirty = false;
			showLocked( application );
			setNotice(
				notice,
				__(
					'Thank you! Your application has been submitted.',
					'grant-portal'
				)
			);
			notice.classList.add( 'is-success' );
		} catch ( error ) {
			setBusy( submit, false, __( 'Submitting…', 'grant-portal' ) );
			handleError( error );
		}
	} );

	/* ---------- Live feedback ---------- */

	form.addEventListener( 'input', ( event ) => {
		// Documents save themselves on upload: nothing unsaved.
		if ( event.target.type === 'file' ) {
			return;
		}

		dirty = true;

		if ( event.target.tagName === 'TEXTAREA' ) {
			updateCounter( event.target );
		}

		// Clear a field's error while it is being fixed.
		const fieldWrapper = event.target.closest( '[data-field]' );

		if ( fieldWrapper?.classList.contains( 'has-error' ) ) {
			const name = fieldWrapper.dataset.field;
			setFieldError(
				form,
				name,
				checkField( fields[ name ], readValue( name ), false, maxAward )
			);
		}
	} );

	// Warn before leaving the page with unsaved changes.
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( dirty ) {
			event.preventDefault();
		}
	} );

	/* ---------- Start ---------- */

	apiFetch( {
		path,
		method: 'POST',
		data: { program_id: Number( wrapper.dataset.programId ) },
	} )
		.then( ( app ) => {
			application = app;
			loading.hidden = true;

			// What the review team asked to change (or why it was declined).
			if ( app.feedback ) {
				const feedback = wrapper.querySelector( '.gp-apply__feedback' );
				feedback.querySelector(
					'.gp-apply__feedback-text'
				).textContent = app.feedback;
				feedback.hidden = false;
			}

			if ( ! app.editable ) {
				showLocked( app );
				return;
			}

			writeValues( app.values );
			form.hidden = false;
			goTo( 0 );
			window.scrollTo( 0, 0 );
		} )
		.catch( ( error ) => {
			loading.hidden = true;
			setNotice(
				notice,
				error?.message ||
					__(
						'Your application could not be loaded. Please reload the page.',
						'grant-portal'
					)
			);
		} );
}

document
	.querySelectorAll( '.wp-block-grant-portal-application-form' )
	.forEach( ( wrapper ) => {
		if ( wrapper.dataset.fields ) {
			initApplication( wrapper );
		}
	} );
