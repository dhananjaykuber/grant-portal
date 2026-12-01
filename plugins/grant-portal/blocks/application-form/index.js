/**
 * Application Form block: editor side.
 *
 * The working form is rendered in PHP (render.php) for the program in the
 * page URL (/apply/?program=ID). The editor shows a preview of step 1.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import './style.scss';

const STEPS = [
	__( 'Organisation', 'grant-portal' ),
	__( 'Project', 'grant-portal' ),
	__( 'Budget', 'grant-portal' ),
	__( 'Documents', 'grant-portal' ),
	__( 'Review and submit', 'grant-portal' ),
];

function Edit() {
	return (
		<div { ...useBlockProps() }>
			<p className="gp-form__notice is-info">
				{ __(
					'Application form: shows the form for the program in the page address, e.g. /apply/?program=38.',
					'grant-portal'
				) }
			</p>
			<div className="gp-form gp-apply">
				<ol className="gp-steps">
					{ STEPS.map( ( label, index ) => (
						<li key={ label }>
							<span
								className="gp-steps__step"
								aria-current={
									index === 0 ? 'step' : undefined
								}
							>
								<span className="gp-steps__number">
									{ index + 1 }
								</span>
								<span className="gp-steps__label">
									{ label }
								</span>
							</span>
						</li>
					) ) }
				</ol>
				{ [
					__( 'Organisation name', 'grant-portal' ),
					__( 'Legal type', 'grant-portal' ),
				].map( ( label ) => (
					<div key={ label } className="gp-form__field">
						<span className="gp-form__label">{ label }</span>
						<input className="gp-form__input" disabled />
					</div>
				) ) }
			</div>
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
} );
