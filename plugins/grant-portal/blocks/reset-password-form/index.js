/**
 * Reset Password Form block: editor side.
 *
 * The working form is rendered in PHP (render.php), from the link in the
 * reset email. The editor shows a read-only preview.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import './style.scss';

function Edit() {
	return (
		<div { ...useBlockProps() }>
			<div className="gp-form">
				<div className="gp-form__field">
					<span className="gp-form__label">
						{ __( 'New password', 'grant-portal' ) }
					</span>
					<input className="gp-form__input" disabled />
				</div>
				<span className="gp-form__submit wp-element-button">
					{ __( 'Save new password', 'grant-portal' ) }
				</span>
			</div>
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
} );
