/**
 * Status card: the current status, the award (if any), the last message
 * sent to the applicant, and the actions this user may take now (from
 * the server: Start review, Award, Request changes, Decline).
 *
 * Actions that send the applicant a message open a dialog first.
 * Award's dialog also asks for the amount, and shows the program's budget.
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Modal,
	Notice,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { formatMoney } from './format';
import StatusBadge from './StatusBadge';

/**
 * What each dialog says above the message box.
 */
const INTROS = {
	award: __(
		'The amount is taken from the program’s budget and the applicant is emailed. This cannot be undone.',
		'grant-portal'
	),
	request_changes: __(
		'The application goes back to the applicant to edit and submit again. Tell them what to change.',
		'grant-portal'
	),
	decline: __(
		'The applicant will see that their application was declined. You can add a short reason.',
		'grant-portal'
	),
};

/**
 * The amount to suggest: what was requested, but no more than the
 * program can give (its largest award, or what is left).
 *
 * @param {Object} application Application from the API.
 * @return {number} Whole rupees.
 */
function suggestedAmount( application ) {
	const largest = application.budget?.largest_possible?.amount;
	const requested = application.requested_amount || 0;

	return largest === undefined || largest === null
		? requested
		: Math.min( requested, largest );
}

/**
 * Requested / largest award / left in the budget, for the award dialog.
 *
 * @param {Object} props
 * @param {Object} props.application Application from the API.
 */
function BudgetSummary( { application } ) {
	const { budget } = application;
	const rows = [
		[ __( 'Requested', 'grant-portal' ), application.requested ],
		[
			__( 'Largest award', 'grant-portal' ),
			budget.max_award?.formatted || __( 'No limit', 'grant-portal' ),
		],
		[
			__( 'Left in the program’s budget', 'grant-portal' ),
			budget.remaining
				? sprintf(
						/* translators: 1: Money left, 2: Total budget. */
						__( '%1$s of %2$s', 'grant-portal' ),
						budget.remaining.formatted,
						budget.total.formatted
					)
				: __( 'No limit', 'grant-portal' ),
		],
	];

	return (
		<dl className="gp-budget-summary">
			{ rows.map( ( [ label, value ] ) => (
				<div key={ label }>
					<dt>{ label }</dt>
					<dd>{ value }</dd>
				</div>
			) ) }
		</dl>
	);
}

export default function StatusActions( {
	application,
	restPath,
	onChanged,
	onStale,
} ) {
	const [ pending, setPending ] = useState( null ); // Action whose dialog is open.
	const [ message, setMessage ] = useState( '' );
	const [ amount, setAmount ] = useState( '' );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const isAward = pending?.key === 'award';
	const isDecline = pending?.key === 'decline';
	const largest = application.budget?.largest_possible;

	// Checked as you type; the server checks again (under a lock) when saving.
	const amountNumber = Number( amount );
	let amountProblem = '';
	if ( isAward ) {
		if ( ! Number.isInteger( amountNumber ) || amountNumber < 1 ) {
			amountProblem = __(
				'Enter a whole amount in rupees.',
				'grant-portal'
			);
		} else if ( largest && amountNumber > largest.amount ) {
			amountProblem = sprintf(
				/* translators: %s: Largest amount that can be awarded. */
				__( 'The most you can award is %s.', 'grant-portal' ),
				largest.formatted
			);
		}
	}

	const run = ( action, text = '' ) => {
		setIsSaving( true );
		setError( '' );

		const request =
			action.key === 'award'
				? {
						path: `${ restPath }/${ application.id }/award`,
						data: { amount: amountNumber, message: text },
					}
				: {
						path: `${ restPath }/${ application.id }/status`,
						data: { action: action.key, message: text },
					};

		apiFetch( { ...request, method: 'POST' } )
			.then( ( updated ) => {
				onChanged( updated );
				setPending( null );
				setMessage( '' );
			} )
			.catch( ( response ) => {
				// Someone else already decided: close the dialog and reload.
				if ( response?.data?.stale ) {
					setPending( null );
					setMessage( '' );
					onStale( response.message );
					return;
				}

				setError(
					response?.message ||
						__( 'The status could not be changed.', 'grant-portal' )
				);
			} )
			.finally( () => setIsSaving( false ) );
	};

	const choose = ( action ) => {
		setError( '' );

		if ( action.message === 'none' ) {
			run( action );
			return;
		}

		if ( action.key === 'award' ) {
			setAmount( String( suggestedAmount( application ) ) );
		}

		setPending( action );
	};

	const close = () => {
		if ( ! isSaving ) {
			setPending( null );
			setMessage( '' );
			setError( '' );
		}
	};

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

			{ application.review_started && (
				<p className="gp-panel__hint gp-started">
					{ sprintf(
						/* translators: 1: Staff member, 2: Date. */
						__( 'Review started by %1$s · %2$s', 'grant-portal' ),
						application.review_started.by,
						application.review_started.date
					) }
				</p>
			) }

			{ application.award && (
				<div className="gp-award">
					<span>{ __( 'Amount awarded', 'grant-portal' ) }</span>
					<strong>{ application.award.formatted }</strong>
					<span>
						{ sprintf(
							/* translators: 1: Staff member, 2: Date. */
							__( 'by %1$s · %2$s', 'grant-portal' ),
							application.award.by,
							application.award.date
						) }
					</span>
				</div>
			) }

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
								[ 'start_review', 'award' ].includes(
									action.key
								)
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
				! application.award && (
					<p className="gp-panel__hint">
						{ __(
							'There is nothing for you to change right now.',
							'grant-portal'
						) }
					</p>
				)
			) }

			{ pending && (
				<Modal
					title={
						isAward
							? sprintf(
									/* translators: %s: Project title. */
									__( 'Award “%s”', 'grant-portal' ),
									application.title
								)
							: pending.label
					}
					onRequestClose={ close }
					size="medium"
				>
					<p>{ INTROS[ pending.key ] }</p>

					{ isAward && (
						<>
							<BudgetSummary application={ application } />
							<TextControl
								label={ __(
									'Amount to award (₹)',
									'grant-portal'
								) }
								type="number"
								min={ 1 }
								step={ 1 }
								value={ amount }
								onChange={ setAmount }
								disabled={ isSaving }
								help={
									amountProblem ||
									( amountNumber > 0
										? formatMoney( amountNumber )
										: '' )
								}
								className={
									amountProblem ? 'gp-field-error' : ''
								}
								__next40pxDefaultSize
								__nextHasNoMarginBottom
							/>
						</>
					) }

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
						rows={ 4 }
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
								!! amountProblem ||
								( pending.message === 'required' &&
									! message.trim() )
							}
							__next40pxDefaultSize
						>
							{ isAward && ! amountProblem
								? sprintf(
										/* translators: %s: Amount. */
										__( 'Award %s', 'grant-portal' ),
										formatMoney( amountNumber )
									)
								: pending.label }
						</Button>
					</div>
				</Modal>
			) }
		</section>
	);
}
