/**
 * "Program details" panel in the block editor sidebar.
 *
 * Edits the program meta fields registered in src/Meta/ProgramMeta.php.
 * Values are saved together with the post when you click "Save".
 */
import { registerPlugin } from '@wordpress/plugins';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { Flex, TextControl, TextareaControl } from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { __ } from '@wordpress/i18n';

const POST_TYPE = 'gp_program';

// Must match the constants in src/Meta/ProgramMeta.php.
const DEADLINE = '_gp_deadline';
const BUDGET_TOTAL = '_gp_budget_total';
const MAX_AWARD = '_gp_max_award';
const ELIGIBILITY = '_gp_eligibility';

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
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="datetime-local"
					label={ __( 'Application deadline', 'grant-portal' ) }
					value={ toInputDate( meta[ DEADLINE ] ) }
					onChange={ ( value ) => update( DEADLINE, toStoredDate( value ) ) }
				/>

				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="number"
					min={ 0 }
					label={ __( 'Total budget', 'grant-portal' ) }
					help={ __( 'Total funding available for this program.', 'grant-portal' ) }
					value={ meta[ BUDGET_TOTAL ] || '' }
					onChange={ ( value ) =>
						update( BUDGET_TOTAL, parseInt( value, 10 ) || 0 )
					}
				/>

				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="number"
					min={ 0 }
					label={ __( 'Maximum award', 'grant-portal' ) }
					help={ __( 'Largest amount one applicant can receive.', 'grant-portal' ) }
					value={ meta[ MAX_AWARD ] || '' }
					onChange={ ( value ) =>
						update( MAX_AWARD, parseInt( value, 10 ) || 0 )
					}
				/>

				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Eligibility', 'grant-portal' ) }
					help={ __( 'Who can apply. Shown to visitors.', 'grant-portal' ) }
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
