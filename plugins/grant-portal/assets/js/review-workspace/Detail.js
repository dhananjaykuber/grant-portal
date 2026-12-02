/**
 * One application: the proposal on the left; status, scoring and
 * notes in a sidebar on the right.
 *
 * Loads GET /review/applications/{id}. Saving a score or changing the
 * status returns the whole application again, so the screen always
 * shows what the server saved.
 *
 * If someone else changes the application while this screen is open:
 * - the heartbeat (presence.js) notices the new status within ~15 seconds,
 *   and the screen reloads and says who changed it;
 * - if this user acts first, the server refuses the action as "stale",
 *   and the screen reloads and says why.
 * The heartbeat also shows who else is viewing the application.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import Notes from './Notes';
import Proposal from './Proposal';
import ScoreCard from './ScoreCard';
import StatusActions from './StatusActions';
import StatusBadge from './StatusBadge';
import TeamScores from './TeamScores';
import { joinNames, leave, useHeartbeat } from './presence';

export default function Detail( { id, config, onBack } ) {
	const [ application, setApplication ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ notice, setNotice ] = useState( '' );
	const [ viewers, setViewers ] = useState( [] );
	const isReloading = useRef( false );

	// Loads the application again, with an optional explanation.
	const reload = ( text = '' ) => {
		if ( isReloading.current ) {
			return;
		}

		isReloading.current = true;

		apiFetch( { path: `${ config.restPath }/${ id }` } )
			.then( ( response ) => {
				setApplication( response );
				if ( text ) {
					setNotice( text );
				}
			} )
			.finally( () => {
				isReloading.current = false;
			} );
	};

	// This user's action was refused because someone else changed it first.
	const onStale = ( message ) =>
		reload(
			sprintf(
				/* translators: %s: Server message, e.g. This application is now "Awarded". */
				__(
					'Someone else updated this application while you had it open. %s The latest version is shown below.',
					'grant-portal'
				),
				message
			)
		);

	// Every 15 seconds: who else is here, and has the status changed?
	useHeartbeat(
		() => ( { viewing: id } ),
		( reply ) => {
			const live = reply.viewing;

			if ( ! live || live.id !== id ) {
				return;
			}

			setViewers( live.viewers || [] );

			if ( application && live.status !== application.status ) {
				reload(
					live.changed_by_me
						? ''
						: sprintf(
								/* translators: 1: Staff member, 2: New status. */
								__(
									'%1$s changed the status to "%2$s". The latest version is shown below.',
									'grant-portal'
								),
								live.changed_by ||
									__( 'Someone', 'grant-portal' ),
								live.status_label
							)
				);
			}
		}
	);

	// Leaving (Back, another application, closing the tab): tell the others now.
	useEffect( () => {
		const onPageHide = () => leave( config.restPath, id );

		window.addEventListener( 'pagehide', onPageHide );

		return () => {
			window.removeEventListener( 'pagehide', onPageHide );
			leave( config.restPath, id );
		};
	}, [ id, config.restPath ] );

	useEffect( () => {
		let isCurrent = true;

		setApplication( null );
		setError( '' );
		setNotice( '' );
		setViewers( [] );

		apiFetch( { path: `${ config.restPath }/${ id }` } )
			.then( ( response ) => isCurrent && setApplication( response ) )
			.catch(
				( response ) =>
					isCurrent &&
					setError(
						response?.message ||
							__(
								'The application could not be loaded.',
								'grant-portal'
							)
					)
			);

		return () => {
			isCurrent = false;
		};
	}, [ id, config.restPath ] );

	const back = (
		<Button variant="link" onClick={ onBack } className="gp-detail__back">
			{ __( '← Back to the queue', 'grant-portal' ) }
		</Button>
	);

	if ( error ) {
		return (
			<div className="gp-review">
				{ back }
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			</div>
		);
	}

	if ( ! application ) {
		return (
			<div className="gp-review gp-detail__loading">
				<Spinner />
			</div>
		);
	}

	const restPath = config.restPath;

	return (
		<div className="gp-review gp-detail">
			{ back }

			{ notice && (
				<Notice status="warning" onRemove={ () => setNotice( '' ) }>
					{ notice }
				</Notice>
			) }

			{ viewers.length > 0 && (
				<Notice
					status="info"
					isDismissible={ false }
					className="gp-viewers"
				>
					{ sprintf(
						/* translators: %s: Names, e.g. "Asha" or "Asha and Ravi". */
						_n(
							'%s is also viewing this application.',
							'%s are also viewing this application.',
							viewers.length,
							'grant-portal'
						),
						joinNames( viewers )
					) }
				</Notice>
			) }

			<header className="gp-detail__header">
				<div>
					<h1>{ application.title }</h1>
					<p className="gp-review__summary">
						{ application.values.org_name ||
							application.applicant.name }
						{ ' · ' }
						<a
							href={ application.program.url }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ application.program.title }
						</a>
					</p>
				</div>
				<StatusBadge
					status={ application.status }
					label={ application.status_label }
				/>
			</header>

			<dl className="gp-facts">
				<div>
					<dt>{ __( 'Requested', 'grant-portal' ) }</dt>
					<dd>
						<strong>{ application.requested }</strong>
						<span className="gp-queue__muted">
							{ ' ' +
								sprintf(
									/* translators: %s: Largest award for the program. */
									__( 'of up to %s', 'grant-portal' ),
									application.program.max_award
								) }
						</span>
					</dd>
				</div>
				<div>
					<dt>{ __( 'Submitted', 'grant-portal' ) }</dt>
					<dd>{ application.submitted || '—' }</dd>
				</div>
				<div>
					<dt>{ __( 'Applicant', 'grant-portal' ) }</dt>
					<dd>
						{ application.applicant.name }
						{ application.applicant.email && (
							<>
								{ ' · ' }
								<a
									href={ `mailto:${ application.applicant.email }` }
								>
									{ application.applicant.email }
								</a>
							</>
						) }
					</dd>
				</div>
				<div>
					<dt>{ __( 'Average score', 'grant-portal' ) }</dt>
					<dd>
						{ application.average === null
							? __( 'Not scored', 'grant-portal' )
							: application.average + ' / 100' }
					</dd>
				</div>
			</dl>

			<div className="gp-detail__columns">
				<main className="gp-detail__main">
					<Proposal
						steps={ application.steps }
						values={ application.values }
					/>
				</main>

				<aside className="gp-detail__side">
					<StatusActions
						application={ application }
						restPath={ restPath }
						onChanged={ setApplication }
						onStale={ onStale }
					/>
					<ScoreCard
						application={ application }
						restPath={ restPath }
						onSaved={ setApplication }
						onStale={ onStale }
					/>
					<TeamScores application={ application } />
					<Notes
						application={ application }
						restPath={ restPath }
						onAdded={ ( notes ) =>
							setApplication( { ...application, notes } )
						}
					/>
				</aside>
			</div>
		</div>
	);
}
