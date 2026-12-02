/**
 * Live updates through the WordPress Heartbeat API (Review\Presence on
 * the server). Every 15 seconds the open screen says what it is showing,
 * and hears who else is viewing and whether the status changed.
 *
 *     useHeartbeat(
 *         () => ( { viewing: 55 } ),         // what to send
 *         ( reply ) => …                     // what came back
 *     );
 *
 * WordPress loads the heartbeat script (with jQuery) on this page; if it
 * is missing, live updates simply don't happen.
 */
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Tells the server the user left an application, so the others stop
 * seeing them straight away (instead of after a minute). "keepalive"
 * lets the request finish even while the page is closing.
 *
 * @param {string} restPath Review API path.
 * @param {number} id       Application ID.
 */
export function leave( restPath, id ) {
	apiFetch( {
		path: `${ restPath }/${ id }/presence`,
		method: 'DELETE',
		keepalive: true,
	} ).catch( () => {} );
}

/**
 * Sends data with every heartbeat and receives the reply.
 *
 * @param {() => Object}            getData Returns what to send ({ viewing, queue }).
 * @param {(reply: Object) => void} onReply Called with the server's reply.
 */
export function useHeartbeat( getData, onReply ) {
	// Always call the latest functions, without re-registering handlers.
	const latest = useRef();
	latest.current = { getData, onReply };

	useEffect( () => {
		const $ = window.jQuery;
		const heartbeat = window.wp?.heartbeat;

		if ( ! $ || ! heartbeat ) {
			return;
		}

		const send = ( event, data ) => {
			data.gp_review = latest.current.getData();
		};

		const tick = ( event, data ) => {
			if ( data.gp_review ) {
				latest.current.onReply( data.gp_review );
			}
		};

		$( document ).on( 'heartbeat-send', send );
		$( document ).on( 'heartbeat-tick', tick );

		heartbeat.interval( 15 );
		heartbeat.connectNow(); // Don't wait 15 seconds for the first answer.

		return () => {
			$( document ).off( 'heartbeat-send', send );
			$( document ).off( 'heartbeat-tick', tick );
		};
	}, [] );
}

/**
 * "Asha", "Asha and Ravi", "Asha, Ravi and 2 others".
 *
 * @param {string[]} names Names.
 * @return {string} Joined names.
 */
export function joinNames( names ) {
	if ( names.length === 1 ) {
		return names[ 0 ];
	}

	if ( names.length === 2 ) {
		/* translators: 1: Name, 2: Name. */
		return sprintf( __( '%1$s and %2$s', 'grant-portal' ), ...names );
	}

	return sprintf(
		/* translators: 1: Name, 2: Name, 3: Number of other people. */
		__( '%1$s, %2$s and %3$d others', 'grant-portal' ),
		names[ 0 ],
		names[ 1 ],
		names.length - 2
	);
}
