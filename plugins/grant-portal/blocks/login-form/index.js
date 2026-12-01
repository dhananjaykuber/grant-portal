/**
 * Login Form block: editor side.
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
				{ [
					__( 'Email', 'grant-portal' ),
					__( 'Password', 'grant-portal' ),
				].map( ( label ) => (
					<div key={ label } className="gp-form__field">
						<span className="gp-form__label">{ label }</span>
						<input className="gp-form__input" disabled />
					</div>
				) ) }
				<div className="gp-form__row">
					<span className="gp-form__check">
						<input type="checkbox" disabled />
						{ __( 'Remember me', 'grant-portal' ) }
					</span>
					<span>{ __( 'Forgot password?', 'grant-portal' ) }</span>
				</div>
				<span className="gp-form__submit wp-element-button">
					{ __( 'Log in', 'grant-portal' ) }
				</span>
			</div>
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
} );
