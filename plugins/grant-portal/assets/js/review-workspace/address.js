/**
 * Keeps the queue's page, search, filters and sorting in the page address:
 *
 *   admin.php?page=gp-review&paged=3&search=water&status=gp_submitted,gp_under_review&orderby=score&order=desc
 *
 * so reloading, the Back button and shared links all show the same list.
 * "page" is taken by WordPress (page=gp-review), hence "paged".
 * Default values are left out to keep the address short.
 */

/**
 * Columns the server can sort by (ReviewService::SORTABLE).
 */
export const SORTABLE = [ 'submitted', 'requested', 'score', 'title' ];

/**
 * Page sizes the table offers.
 */
const PAGE_SIZES = [ 10, 20, 50, 100 ];

/**
 * Address parameters the queue owns.
 */
const KEYS = [
	'paged',
	'per_page',
	'search',
	'program',
	'status',
	'orderby',
	'order',
];

/**
 * A comma-separated list from the address.
 *
 * @param {URLSearchParams} params Address parameters.
 * @param {string}          key    Parameter name.
 * @return {string[]} Values.
 */
const list = ( params, key ) =>
	( params.get( key ) || '' ).split( ',' ).filter( Boolean );

/**
 * The application ID in the address, or null for the queue.
 *
 * @return {number|null} Application ID.
 */
export const applicationFromAddress = () =>
	Number(
		new URLSearchParams( window.location.search ).get( 'application' )
	) || null;

/**
 * Builds the queue view from the address, on top of a base view
 * (which keeps things the address doesn't hold, like visible columns).
 * Anything invalid falls back to the default.
 *
 * @param {Object} base        View to start from.
 * @param {Object} defaultView The default view.
 * @return {Object} DataViews view.
 */
export function viewFromAddress( base, defaultView ) {
	const params = new URLSearchParams( window.location.search );
	const page = parseInt( params.get( 'paged' ), 10 );
	const perPage = parseInt( params.get( 'per_page' ), 10 );
	const orderby = params.get( 'orderby' );
	const order = params.get( 'order' );

	const programs = list( params, 'program' )
		.map( Number )
		.filter( ( id ) => id > 0 );
	const statuses = list( params, 'status' ).filter( ( status ) =>
		/^gp_[a-z_]+$/.test( status )
	);

	const filters = [];

	if ( programs.length ) {
		filters.push( {
			field: 'program',
			operator: 'isAny',
			value: programs,
		} );
	}

	if ( statuses.length ) {
		filters.push( { field: 'status', operator: 'isAny', value: statuses } );
	}

	return {
		...base,
		page: page > 0 ? page : 1,
		perPage: PAGE_SIZES.includes( perPage ) ? perPage : defaultView.perPage,
		search: params.get( 'search' ) || '',
		filters,
		sort: {
			field: SORTABLE.includes( orderby )
				? orderby
				: defaultView.sort.field,
			direction:
				'asc' === order || 'desc' === order
					? order
					: defaultView.sort.direction,
		},
	};
}

/**
 * The address for a queue view (the current address, with the queue's
 * parameters replaced). Defaults are left out.
 *
 * @param {Object} view        DataViews view.
 * @param {Object} defaultView The default view.
 * @return {URL} Address.
 */
export function addressForView( view, defaultView ) {
	const url = new URL( window.location.href );

	KEYS.forEach( ( key ) => url.searchParams.delete( key ) );

	const set = ( key, value, fallback ) => {
		if ( value && value !== fallback ) {
			url.searchParams.set( key, value );
		}
	};

	const filterValue = ( field ) =>
		( view.filters || [] )
			.find( ( filter ) => filter.field === field )
			?.value?.join( ',' );

	set( 'paged', view.page, 1 );
	set( 'per_page', view.perPage, defaultView.perPage );
	set( 'search', view.search );
	set( 'program', filterValue( 'program' ) );
	set( 'status', filterValue( 'status' ) );
	set( 'orderby', view.sort?.field, defaultView.sort.field );
	set( 'order', view.sort?.direction, defaultView.sort.direction );

	return url;
}
