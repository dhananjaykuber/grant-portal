/**
 * One application: the proposal on the left; status, scoring and
 * notes in a sidebar on the right.
 *
 * Loads GET /review/applications/{id}. Saving a score or changing the
 * status returns the whole application again, so the screen always
 * shows what the server saved.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import Notes from './Notes';
import Proposal from './Proposal';
import ScoreCard from './ScoreCard';
import StatusActions from './StatusActions';
import StatusBadge from './StatusBadge';
import TeamScores from './TeamScores';

export default function Detail( { id, config, onBack } ) {
	const [ application, setApplication ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		let isCurrent = true;

		setApplication( null );
		setError( '' );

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
					/>
					<ScoreCard
						application={ application }
						restPath={ restPath }
						onSaved={ setApplication }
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
