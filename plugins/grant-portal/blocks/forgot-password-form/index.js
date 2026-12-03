/**
 * Forgot Password Form block: editor side.
 *
 * The working form is rendered in PHP (render.php). The editor shows a
 * read-only preview so editors can see where the form sits on the page.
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
						{ __( 'Email', 'grant-portal' ) }
					</span>
					<input className="gp-form__input" disabled />
				</div>
				<span className="gp-form__submit wp-element-button">
					{ __( 'Send reset link', 'grant-portal' ) }
				</span>
			</div>
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
} );
