/**
 * "Your score": one 1–5 choice per rubric criterion, a live weighted
 * total, and Save. Locked once a decision has been made.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { rubricTotal } from './format';

export default function ScoreCard( {
	application,
	restPath,
	onSaved,
	onStale,
} ) {
	const { rubric, my_scores: saved, can_score: canScore } = application;

	const [ scores, setScores ] = useState( saved || {} );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ message, setMessage ] = useState( null );

	// Another application, or fresh data from the server: start from what is saved.
	// Compared by content: a reload with the same saved scores keeps unsaved picks.
	const savedKey = JSON.stringify( saved || {} );
	useEffect( () => setScores( saved || {} ), [ application.id, savedKey ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const total = rubricTotal( rubric, scores );
	const isChanged =
		JSON.stringify( scores ) !== JSON.stringify( saved || {} );

	const save = () => {
		setIsSaving( true );
		setMessage( null );

		apiFetch( {
			path: `${ restPath }/${ application.id }/score`,
			method: 'PUT',
			data: { scores },
		} )
			.then( ( updated ) => {
				onSaved( updated );
				setMessage( {
					status: 'success',
					text: __( 'Your score is saved.', 'grant-portal' ),
				} );
			} )
			.catch( ( error ) => {
				if ( error?.data?.stale ) {
					onStale( error.message );
					return;
				}

				setMessage( {
					status: 'error',
					text:
						error?.message ||
						__( 'The score could not be saved.', 'grant-portal' ),
				} );
			} )
			.finally( () => setIsSaving( false ) );
	};

	const choices = [];
	for ( let value = rubric.min; value <= rubric.max; value++ ) {
		choices.push( value );
	}

	return (
		<section className="gp-panel">
			<h2 className="gp-panel__title">
				{ __( 'Your score', 'grant-portal' ) }
			</h2>

			{ ! canScore && (
				<p className="gp-panel__hint">
					{ __(
						'A decision has been made, so scores can no longer change.',
						'grant-portal'
					) }
				</p>
			) }

			{ rubric.criteria.map( ( criterion ) => (
				<fieldset className="gp-criterion" key={ criterion.key }>
					<legend className="gp-criterion__label">
						{ criterion.label }
						<span className="gp-criterion__weight">
							{ sprintf(
								/* translators: %d: Weight in percent. */
								__( '%d%%', 'grant-portal' ),
								criterion.weight
							) }
						</span>
					</legend>
					<p className="gp-criterion__help">
						{ criterion.description }
					</p>
					<div className="gp-criterion__choices">
						{ choices.map( ( value ) => (
							<button
								key={ value }
								type="button"
								className="gp-choice"
								aria-pressed={
									scores[ criterion.key ] === value
								}
								aria-label={ sprintf(
									/* translators: 1: Criterion, 2: Score, 3: Highest score. */
									__(
										'%1$s: %2$d out of %3$d',
										'grant-portal'
									),
									criterion.label,
									value,
									rubric.max
								) }
								disabled={ ! canScore || isSaving }
								onClick={ () =>
									setScores( {
										...scores,
										[ criterion.key ]: value,
									} )
								}
							>
								{ value }
							</button>
						) ) }
					</div>
				</fieldset>
			) ) }

			<div className="gp-score-total">
				<span>{ __( 'Weighted total', 'grant-portal' ) }</span>
				<strong>
					{ total === null ? '—' : total }
					<span className="gp-queue__muted"> / 100</span>
				</strong>
			</div>

			{ message && (
				<Notice
					status={ message.status }
					onRemove={ () => setMessage( null ) }
				>
					{ message.text }
				</Notice>
			) }

			{ canScore && (
				<Button
					variant="primary"
					onClick={ save }
					isBusy={ isSaving }
					disabled={ isSaving || total === null || ! isChanged }
					__next40pxDefaultSize
				>
					{ saved
						? __( 'Update score', 'grant-portal' )
						: __( 'Save score', 'grant-portal' ) }
				</Button>
			) }
		</section>
	);
}
