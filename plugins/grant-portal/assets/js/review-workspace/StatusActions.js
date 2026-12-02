/**
 * Status card: the current status, the last message sent to the
 * applicant, and the actions this user may take now (from the server:
 * Start review, Request changes, Decline).
 *
 * Actions that send the applicant a message open a dialog first.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Modal, Notice, TextareaControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import StatusBadge from './StatusBadge';

export default function StatusActions( { application, restPath, onChanged } ) {
	const [ pending, setPending ] = useState( null ); // Action waiting for its message.
	const [ message, setMessage ] = useState( '' );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const run = ( action, text = '' ) => {
		setIsSaving( true );
		setError( '' );

		apiFetch( {
			path: `${ restPath }/${ application.id }/status`,
			method: 'POST',
			data: { action: action.key, message: text },
		} )
			.then( ( updated ) => {
				onChanged( updated );
				setPending( null );
				setMessage( '' );
			} )
			.catch( ( response ) =>
				setError(
					response?.message ||
						__( 'The status could not be changed.', 'grant-portal' )
				)
			)
			.finally( () => setIsSaving( false ) );
	};

	const choose = ( action ) => {
		if ( action.message === 'none' ) {
			run( action );
		} else {
			setError( '' );
			setPending( action );
		}
	};

	const close = () => {
		if ( ! isSaving ) {
			setPending( null );
			setMessage( '' );
			setError( '' );
		}
	};

	const isDecline = pending?.key === 'decline';

	return (
		<section className="gp-panel">
			<h2 className="gp-panel__title">
				{ __( 'Status', 'grant-portal' ) }
			</h2>

			<p>
				<StatusBadge
					status={ application.status }
					label={ application.status_label }
				/>
			</p>

			{ application.feedback && (
				<div className="gp-feedback">
					<span>
						{ __(
							'Last message to the applicant',
							'grant-portal'
						) }
					</span>
					<p>{ application.feedback }</p>
				</div>
			) }

			{ error && ! pending && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }

			{ application.actions.length > 0 ? (
				<div className="gp-actions">
					{ application.actions.map( ( action ) => (
						<Button
							key={ action.key }
							variant={
								action.key === 'start_review'
									? 'primary'
									: 'secondary'
							}
							isDestructive={ action.key === 'decline' }
							onClick={ () => choose( action ) }
							isBusy={ isSaving && ! pending }
							disabled={ isSaving }
							__next40pxDefaultSize
						>
							{ action.label }
						</Button>
					) ) }
				</div>
			) : (
				<p className="gp-panel__hint">
					{ __(
						'There is nothing for you to change right now.',
						'grant-portal'
					) }
				</p>
			) }

			{ pending && (
				<Modal
					title={ pending.label }
					onRequestClose={ close }
					size="medium"
				>
					<p>
						{ isDecline
							? __(
									'The applicant will see that their application was declined. You can add a short reason.',
									'grant-portal'
								)
							: __(
									'The application goes back to the applicant to edit and submit again. Tell them what to change.',
									'grant-portal'
								) }
					</p>

					<TextareaControl
						label={
							pending.message === 'required'
								? __(
										'Message to the applicant',
										'grant-portal'
									)
								: __(
										'Message to the applicant (optional)',
										'grant-portal'
									)
						}
						value={ message }
						onChange={ setMessage }
						rows={ 5 }
						disabled={ isSaving }
						__nextHasNoMarginBottom
					/>

					{ error && (
						<Notice status="error" isDismissible={ false }>
							{ error }
						</Notice>
					) }

					<div className="gp-modal__buttons">
						<Button
							variant="tertiary"
							onClick={ close }
							disabled={ isSaving }
							__next40pxDefaultSize
						>
							{ __( 'Cancel', 'grant-portal' ) }
						</Button>
						<Button
							variant="primary"
							isDestructive={ isDecline }
							onClick={ () => run( pending, message ) }
							isBusy={ isSaving }
							disabled={
								isSaving ||
								( pending.message === 'required' &&
									! message.trim() )
							}
							__next40pxDefaultSize
						>
							{ pending.label }
						</Button>
					</div>
				</Modal>
			) }
		</section>
	);
}
