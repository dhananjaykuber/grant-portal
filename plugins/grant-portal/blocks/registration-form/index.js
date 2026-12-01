/**
 * Registration Form block: editor side.
 *
 * The working form is rendered in PHP (render.php). The editor shows a
 * read-only preview so editors can see where the form sits on the page.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import './style.scss';

const FIELDS = [
	{ label: __( 'First name', 'grant-portal' ), half: true },
	{ label: __( 'Last name', 'grant-portal' ), half: true },
	{ label: __( 'Organisation', 'grant-portal' ) },
	{ label: __( 'Email', 'grant-portal' ) },
	{ label: __( 'Password', 'grant-portal' ) },
];

function Edit() {
	return (
		<div { ...useBlockProps() }>
			<div className="gp-form">
				{ FIELDS.map( ( field ) => (
					<div
						key={ field.label }
						className={
							'gp-form__field' +
							( field.half ? ' gp-form__field--half' : '' )
						}
					>
						<span className="gp-form__label">{ field.label }</span>
						<input className="gp-form__input" disabled />
					</div>
				) ) }
				<span className="gp-form__submit wp-element-button">
					{ __( 'Create account', 'grant-portal' ) }
				</span>
			</div>
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
} );
