/**
 * Program Deadline block: editor side.
 *
 * The real output is rendered in PHP (render.php), because it depends
 * on today's date. The editor shows a sample badge as a preview.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import './style.scss';

function Edit() {
	const blockProps = useBlockProps( { className: 'is-open' } );

	return (
		<p { ...blockProps }>
			<svg
				viewBox="0 0 24 24"
				width="14"
				height="14"
				aria-hidden="true"
				focusable="false"
			>
				<circle
					cx="12"
					cy="12"
					r="9"
					fill="none"
					stroke="currentColor"
					strokeWidth="2"
				/>
				<path
					d="M12 7v5l3 2"
					fill="none"
					stroke="currentColor"
					strokeWidth="2"
					strokeLinecap="round"
				/>
			</svg>
			<span>{ __( 'Closes in 12 days', 'grant-portal' ) }</span>
		</p>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
} );
