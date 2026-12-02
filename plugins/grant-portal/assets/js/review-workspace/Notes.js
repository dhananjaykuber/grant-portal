/**
 * Internal notes: staff only, never shown to the applicant.
 * Status changes are added automatically as grey "history" entries.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, TextareaControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

export default function Notes( { application, restPath, onAdded } ) {
	const [ body, setBody ] = useState( '' );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const add = () => {
		setIsSaving( true );
		setError( '' );

		apiFetch( {
			path: `${ restPath }/${ application.id }/notes`,
			method: 'POST',
			data: { body },
		} )
			.then( ( response ) => {
				onAdded( response.notes );
				setBody( '' );
			} )
			.catch( ( response ) =>
				setError(
					response?.message ||
						__( 'The note could not be saved.', 'grant-portal' )
				)
			)
			.finally( () => setIsSaving( false ) );
	};

	return (
		<section className="gp-panel">
			<h2 className="gp-panel__title">
				{ __( 'Internal notes', 'grant-portal' ) }
			</h2>
			<p className="gp-panel__hint">
				{ __( 'Only staff can see these.', 'grant-portal' ) }
			</p>

			<TextareaControl
				label={ __( 'Add a note', 'grant-portal' ) }
				hideLabelFromVision
				placeholder={ __( 'Add a note for the team…', 'grant-portal' ) }
				value={ body }
				onChange={ setBody }
				rows={ 3 }
				disabled={ isSaving }
				__nextHasNoMarginBottom
			/>

			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }

			<Button
				variant="secondary"
				onClick={ add }
				isBusy={ isSaving }
				disabled={ isSaving || ! body.trim() }
				className="gp-notes__add"
				__next40pxDefaultSize
			>
				{ __( 'Add note', 'grant-portal' ) }
			</Button>

			<ol className="gp-notes">
				{ application.notes.map( ( note ) => (
					<li
						key={ note.id }
						className={
							'gp-note' +
							( note.is_system ? ' gp-note--system' : '' )
						}
					>
						<div className="gp-note__meta">
							<strong>{ note.author }</strong>
							<span>{ note.created }</span>
						</div>
						<div className="gp-note__body">{ note.body }</div>
					</li>
				) ) }
			</ol>
		</section>
	);
}
