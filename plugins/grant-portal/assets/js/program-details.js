/**
 * "Program details" panel in the block editor sidebar.
 *
 * Edits the program meta fields registered in src/Meta/ProgramMeta.php.
 * Values are saved together with the post when you click "Save".
 *
 * At the top, a summary of money awarded and applications received
 * (read-only, from the "gp_summary" REST field: Rest\ProgramSummaryField).
 * "Left" follows the Total budget field as you type.
 */
import { registerPlugin } from '@wordpress/plugins';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import {
	Button,
	Flex,
	Notice,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { __, _n, sprintf } from '@wordpress/i18n';

const POST_TYPE = 'gp_program';

// Must match the constants in src/Meta/ProgramMeta.php.
const DEADLINE = '_gp_deadline';
const BUDGET_TOTAL = '_gp_budget_total';
const MAX_AWARD = '_gp_max_award';
const ELIGIBILITY = '_gp_eligibility';

const rupees = new Intl.NumberFormat( 'en-IN', {
	style: 'currency',
	currency: 'INR',
	maximumFractionDigits: 0,
} );

/**
 * Money awarded so far and applications received, for a saved program.
 *
 * @param {Object} props
 * @param {Object} props.summary The gp_summary field.
 * @param {number} props.total   Total budget, as currently typed.
 */
function Summary( { summary, total } ) {
	const awarded = summary.budget.awarded.amount;
	const percent = total > 0 ? Math.min( 100, ( 100 * awarded ) / total ) : 0;

	return (
		<div style={ { padding: 12, background: '#f6f7f7', borderRadius: 4 } }>
			<div>
				<strong>{ rupees.format( awarded ) }</strong>{ ' ' }
				{ total > 0
					? sprintf(
							/* translators: %s: Total budget. */
							__( 'of %s awarded', 'grant-portal' ),
							rupees.format( total )
						)
					: __( 'awarded', 'grant-portal' ) }
			</div>

			{ total > 0 && (
				<>
					<div
						role="img"
						aria-label={ sprintf(
							/* translators: %d: Percent of the budget awarded. */
							__( '%d%% of the budget awarded', 'grant-portal' ),
							Math.round( percent )
						) }
						style={ {
							height: 6,
							margin: '8px 0',
							borderRadius: 3,
							background: '#e0e0e0',
							overflow: 'hidden',
						} }
					>
						<div
							style={ {
								width: `${ percent }%`,
								height: '100%',
								background:
									'var(--wp-admin-theme-color, #3858e9)',
							} }
						/>
					</div>
					<div>
						{ sprintf(
							/* translators: %s: Money left in the budget. */
							__( '%s left', 'grant-portal' ),
							rupees.format( Math.max( 0, total - awarded ) )
						) }
					</div>
				</>
			) }

			<div style={ { marginTop: 8, color: '#757575' } }>
				{ sprintf(
					/* translators: 1: Number of awards, 2: Number of applications, 3: Number waiting for review. */
					__( '%1$s · %2$s · %3$d waiting', 'grant-portal' ),
					sprintf(
						/* translators: %d: Number of awards. */
						_n(
							'%d award',
							'%d awards',
							summary.awards,
							'grant-portal'
						),
						summary.awards
					),
					sprintf(
						/* translators: %d: Number of applications. */
						_n(
							'%d application',
							'%d applications',
							summary.applications,
							'grant-portal'
						),
						summary.applications
					),
					summary.waiting
				) }
			</div>

			{ summary.applications > 0 && (
				<Button
					variant="link"
					href={ summary.queue_url }
					style={ { marginTop: 4 } }
				>
					{ __( 'Review applications →', 'grant-portal' ) }
				</Button>
			) }
		</div>
	);
}

/**
 * Converts "2026-12-31 17:00:00" (stored) to "2026-12-31T17:00" (input).
 *
 * @param {string} value Stored deadline.
 * @return {string} Value for a datetime-local input.
 */
const toInputDate = ( value ) =>
	value ? value.replace( ' ', 'T' ).slice( 0, 16 ) : '';

/**
 * Converts "2026-12-31T17:00" (input) to "2026-12-31 17:00:00" (stored).
 *
 * @param {string} value Input value.
 * @return {string} Value to store.
 */
const toStoredDate = ( value ) =>
	value ? `${ value.replace( 'T', ' ' ) }:00` : '';

function ProgramDetailsPanel() {
	// Reads and edits the current program's meta, like a React state hook.
	const [ meta, setMeta ] = useEntityProp( 'postType', POST_TYPE, 'meta' );
	const [ summary ] = useEntityProp( 'postType', POST_TYPE, 'gp_summary' );

	if ( ! meta ) {
		return null;
	}

	const update = ( key, value ) => setMeta( { ...meta, [ key ]: value } );

	return (
		<PluginDocumentSettingPanel
			name="grant-portal-program-details"
			title={ __( 'Program details', 'grant-portal' ) }
		>
			{ /* gap={ 4 } = 16px between fields. */ }
			<Flex direction="column" gap={ 4 } align="stretch">
				{ summary && (
					<Summary
						summary={ summary }
						total={ Number( meta[ BUDGET_TOTAL ] ) || 0 }
					/>
				) }

				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="datetime-local"
					label={ __( 'Application deadline', 'grant-portal' ) }
					value={ toInputDate( meta[ DEADLINE ] ) }
					onChange={ ( value ) =>
						update( DEADLINE, toStoredDate( value ) )
					}
				/>

				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="number"
					min={ 0 }
					label={ __( 'Total budget', 'grant-portal' ) }
					help={ __(
						'Total funding available for this program.',
						'grant-portal'
					) }
					value={ meta[ BUDGET_TOTAL ] || '' }
					onChange={ ( value ) =>
						update( BUDGET_TOTAL, parseInt( value, 10 ) || 0 )
					}
				/>

				{ summary &&
					Number( meta[ BUDGET_TOTAL ] ) > 0 &&
					Number( meta[ BUDGET_TOTAL ] ) <
						summary.budget.awarded.amount && (
						<Notice status="warning" isDismissible={ false }>
							{ sprintf(
								/* translators: %s: Amount already awarded. */
								__(
									'This is less than the %s already awarded. No more awards can be made.',
									'grant-portal'
								),
								rupees.format( summary.budget.awarded.amount )
							) }
						</Notice>
					) }

				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="number"
					min={ 0 }
					label={ __( 'Maximum award', 'grant-portal' ) }
					help={ __(
						'Largest amount one applicant can receive.',
						'grant-portal'
					) }
					value={ meta[ MAX_AWARD ] || '' }
					onChange={ ( value ) =>
						update( MAX_AWARD, parseInt( value, 10 ) || 0 )
					}
				/>

				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Eligibility', 'grant-portal' ) }
					help={ __(
						'Who can apply. Shown to visitors.',
						'grant-portal'
					) }
					value={ meta[ ELIGIBILITY ] || '' }
					onChange={ ( value ) => update( ELIGIBILITY, value ) }
				/>
			</Flex>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'grant-portal-program-details', {
	render: ProgramDetailsPanel,
} );
