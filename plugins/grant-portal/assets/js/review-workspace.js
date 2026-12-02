/**
 * Reviewer workspace (wp-admin → Applications → Review).
 *
 * Mounts the React app into the container printed by Admin\ReviewPage.
 * The app talks to Rest\ReviewEndpoint (/grant-portal/v1/review/…).
 */
import { createRoot } from '@wordpress/element';

// DataViews' stylesheet. Imported by file path, not "@wordpress/dataviews/…":
// the build tool treats "@wordpress/…" imports as WordPress *scripts*, and a
// missing script name would stop the whole workspace from loading.
import '../../node_modules/@wordpress/dataviews/build-style/style.css';
import './review-workspace/style.scss';
import App from './review-workspace/App';

const container = document.getElementById( 'gp-review-workspace' );

if ( container ) {
	createRoot( container ).render(
		<App
			config={ {
				restPath: container.dataset.restPath,
				canDecide: container.dataset.canDecide === '1',
				exportUrl: container.dataset.exportUrl || '',
			} }
		/>
	);
}
