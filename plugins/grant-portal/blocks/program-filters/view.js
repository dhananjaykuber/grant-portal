/**
 * Program Filters block: front end (Interactivity API, script module).
 *
 * Every change builds the listing's address from the form, e.g.
 *   /programs/?q=reading&focus=education&sort=award
 * and asks the Interactivity router to go there. The router fetches that
 * page and swaps only the "router regions" (the program grid, which is a
 * Query Loop with enhanced pagination, and this block's summary), so the
 * page does not reload and the address can be shared or bookmarked.
 *
 * Search waits until typing pauses (300 ms), so it doesn't fetch a page
 * for every letter. The browser's Back/Forward buttons also work: the
 * router shows the earlier page, and the form is updated to match.
 */
import {
	getContext,
	getElement,
	store,
	withScope,
} from '@wordpress/interactivity';

/**
 * Typing pause before searching, in milliseconds.
 */
const SEARCH_DELAY = 300;

let searchTimer;

/**
 * The listing's address for the form's current values. Empty values and
 * the default sort are left out, so the address stays short.
 *
 * @param {HTMLFormElement} form Filter form.
 * @return {string} Address.
 */
function addressFor( form ) {
	const url = new URL( form.action, window.location.href );

	for ( const [ key, raw ] of new FormData( form ) ) {
		const value = String( raw ).trim();

		if ( value !== '' && ! ( key === 'sort' && value === 'deadline' ) ) {
			url.searchParams.set( key, value );
		}
	}

	return url.toString();
}

/**
 * Sets the form from an address (after Back / Forward, or Clear filters).
 *
 * @param {HTMLFormElement} form Filter form.
 * @param {string}          href Address.
 */
function fillForm( form, href ) {
	const params = new URL( href ).searchParams;

	form.elements.q.value = params.get( 'q' ) || '';
	form.elements.closed.checked = params.get( 'closed' ) === '1';
	form.elements.sort.value = params.get( 'sort' ) || 'deadline';

	[ 'focus', 'type' ].forEach( ( name ) => {
		if ( form.elements[ name ] ) {
			form.elements[ name ].value = params.get( name ) || '';
		}
	} );
}

const { actions } = store( 'grant-portal/program-filters', {
	actions: {
		/**
		 * Shows the listing for the form's values, without a reload.
		 *
		 * @param {HTMLFormElement} form Filter form.
		 */
		*apply( form ) {
			clearTimeout( searchTimer );

			const href = addressFor( form );

			if ( href === window.location.href ) {
				return;
			}

			document.body.classList.add( 'gp-programs-loading' );

			try {
				const router =
					yield import( '@wordpress/interactivity-router' );
				yield router.actions.navigate( href );
			} finally {
				document.body.classList.remove( 'gp-programs-loading' );
			}
		},

		/**
		 * Enter in the search box, or the Apply button.
		 *
		 * @param {SubmitEvent} event Submit event.
		 */
		submit( event ) {
			event.preventDefault();
			actions.apply( event.target );
		},

		/**
		 * A dropdown or the checkbox changed.
		 *
		 * @param {Event} event Change event.
		 */
		update( event ) {
			actions.apply( event.target.form );
		},

		/**
		 * Typing in the search box: apply once typing pauses.
		 *
		 * @param {InputEvent} event Input event.
		 */
		search( event ) {
			const form = event.target.form;

			clearTimeout( searchTimer );
			searchTimer = setTimeout(
				withScope( () => actions.apply( form ) ),
				SEARCH_DELAY
			);
		},

		/**
		 * "Clear filters": empty the form and show every open program.
		 *
		 * @param {MouseEvent} event Click event.
		 */
		clear( event ) {
			event.preventDefault();

			const { ref } = getElement();
			const form = ref.closest( '.gp-filters' ).querySelector( 'form' );

			fillForm( form, ref.href );
			actions.apply( form );
		},
	},

	callbacks: {
		/**
		 * JavaScript is running: hide the Apply button (changes apply by
		 * themselves), and keep the form in step with Back / Forward.
		 */
		init() {
			const context = getContext();
			const { ref } = getElement();
			const form = ref.querySelector( 'form' );

			context.enhanced = true;

			const onPopState = () => fillForm( form, window.location.href );
			window.addEventListener( 'popstate', onPopState );

			return () => window.removeEventListener( 'popstate', onPopState );
		},
	},
} );
