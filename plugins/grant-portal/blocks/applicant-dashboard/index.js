/**
 * Applicant Dashboard block: editor side.
 *
 * The real list is rendered in PHP (render.php) for the logged-in
 * applicant. The editor shows a sample card as a preview.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import './style.scss';

function Edit() {
	return (
		<div { ...useBlockProps() }>
			<header className="gp-dash__header">
				<div>
					<h2 className="gp-dash__title">
						{ __( 'Hi, Priya', 'grant-portal' ) }
					</h2>
					<p className="gp-dash__intro">
						{ __(
							'Applicants see their own applications here.',
							'grant-portal'
						) }
					</p>
				</div>
			</header>
			<ul className="gp-dash__list">
				<li className="gp-dash__card">
					<div className="gp-dash__top">
						<span className="gp-dash__program">
							{ __( 'Climate Research Fund', 'grant-portal' ) }
						</span>
						<span className="gp-dash__status is-draft">
							{ __( 'Draft', 'grant-portal' ) }
						</span>
					</div>
					<h3 className="gp-dash__project">
						{ __(
							'Reading Circles for Rural Schools',
							'grant-portal'
						) }
					</h3>
					<span className="gp-dash__button">
						{ __( 'Continue', 'grant-portal' ) }
					</span>
				</li>
			</ul>
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
} );
