/**
 * One application: proposal, documents, scoring, notes and actions.
 *
 * Placeholder until the next step builds the full screen.
 */
import { Button } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

export default function Detail( { id, onBack } ) {
	return (
		<div className="gp-review">
			<Button variant="link" onClick={ onBack }>
				{ __( '← Back to the queue', 'grant-portal' ) }
			</Button>
			<h1>
				{ sprintf(
					/* translators: %d: Application ID. */
					__( 'Application #%d', 'grant-portal' ),
					id
				) }
			</h1>
			<p>
				{ __(
					'The full review screen (proposal, documents, scoring and notes) is built in the next step.',
					'grant-portal'
				) }
			</p>
		</div>
	);
}
