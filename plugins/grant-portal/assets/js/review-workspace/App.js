/**
 * The workspace's two screens: the queue, and one application.
 *
 * Everything lives in the page address, so reloading, the browser's
 * Back button and shared links all work:
 *   admin.php?page=gp-review                              → queue, page 1
 *   admin.php?page=gp-review&paged=3&status=gp_submitted  → queue, page 3, submitted only
 *   admin.php?page=gp-review&paged=3&application=44       → application 44 (Back returns to page 3)
 *
 * The address changes without reloading the page (history.pushState).
 */
import { useEffect, useState } from '@wordpress/element';

import Queue, { DEFAULT_VIEW } from './Queue';
import Detail from './Detail';
import {
	addressForView,
	applicationFromAddress,
	viewFromAddress,
} from './address';

export default function App( { config } ) {
	const [ applicationId, setApplicationId ] = useState(
		applicationFromAddress
	);
	const [ view, setView ] = useState( () =>
		viewFromAddress( DEFAULT_VIEW, DEFAULT_VIEW )
	);

	// Browser Back / Forward: read everything again from the address.
	useEffect( () => {
		const onPopState = () => {
			setApplicationId( applicationFromAddress() );
			setView( ( current ) => viewFromAddress( current, DEFAULT_VIEW ) );
		};

		window.addEventListener( 'popstate', onPopState );
		return () => window.removeEventListener( 'popstate', onPopState );
	}, [] );

	// Tidy the address on load: drop invalid values (e.g. orderby=bogus).
	useEffect( () => {
		if ( ! applicationFromAddress() ) {
			window.history.replaceState(
				{},
				'',
				addressForView( view, DEFAULT_VIEW )
			);
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only on first load.
	}, [] );

	/**
	 * Shows a new view and puts it in the address.
	 *
	 * @param {Object}  next            DataViews view.
	 * @param {Object}  options         Options.
	 * @param {boolean} options.replace Replace the history entry instead of adding one
	 *                                  (for corrections, which Back shouldn't return to).
	 */
	const changeView = ( next, { replace = false } = {} ) => {
		const url = addressForView( next, DEFAULT_VIEW );

		if ( url.href !== window.location.href ) {
			// Typing in search replaces the entry, so Back doesn't step through every letter.
			const onlySearchChanged =
				next.search !== view.search && next.page === view.page;

			window.history[
				replace || onlySearchChanged ? 'replaceState' : 'pushState'
			]( {}, '', url );
		}

		setView( next );
	};

	const open = ( id ) => {
		const url = new URL( window.location.href );

		if ( id ) {
			url.searchParams.set( 'application', id );
		} else {
			url.searchParams.delete( 'application' );
		}

		window.history.pushState( {}, '', url );
		setApplicationId( id );
		window.scrollTo( 0, 0 );
	};

	if ( applicationId ) {
		return (
			<Detail
				id={ applicationId }
				config={ config }
				onBack={ () => open( null ) }
			/>
		);
	}

	return (
		<Queue
			config={ config }
			view={ view }
			onChangeView={ changeView }
			onOpen={ open }
		/>
	);
}
