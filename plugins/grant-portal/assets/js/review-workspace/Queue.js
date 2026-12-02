/**
 * The queue: submitted applications, in a DataViews table.
 *
 * Server-side paging: every change to the view (page, search, filters,
 * sorting) asks the server for just that page:
 *   GET /review/applications?page=2&per_page=20&search=…&program[]=38&status[]=gp_submitted&orderby=score&order=desc
 * The server searches, filters, sorts and counts in the database, so the
 * screen stays fast with any number of applications.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice } from '@wordpress/components';
import { DataViews } from '@wordpress/dataviews';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { download, Icon, seen } from '@wordpress/icons';
import { addQueryArgs } from '@wordpress/url';

import { SORTABLE } from './address';
import StatusBadge from './StatusBadge';
import { joinNames, useHeartbeat } from './presence';

/**
 * How the table starts: newest submissions first, 20 per page.
 */
export const DEFAULT_VIEW = {
	type: 'table',
	search: '',
	filters: [],
	page: 1,
	perPage: 20,
	sort: { field: 'submitted', direction: 'desc' },
	titleField: 'title',
	fields: [ 'program', 'requested', 'submitted', 'status', 'score' ],
	layout: {},
};

/**
 * Waits this long after the last change before asking the server,
 * so typing in the search box sends one request, not one per letter.
 */
const DELAY = 250;

/**
 * Turns the DataViews view into the API's query parameters.
 *
 * @param {Object} view DataViews view.
 * @return {Object} Query parameters.
 */
function queryFromView( view ) {
	const filterValues = ( field ) =>
		view.filters?.find( ( filter ) => filter.field === field )?.value || [];

	return {
		page: view.page,
		per_page: view.perPage,
		search: view.search || undefined,
		program: filterValues( 'program' ),
		status: filterValues( 'status' ),
		orderby: SORTABLE.includes( view.sort?.field )
			? view.sort.field
			: 'submitted',
		order: view.sort?.direction || 'desc',
	};
}

/**
 * The CSV download address for the current filters (all pages, not just
 * the visible one). Admin\ExportDownload reads the same names as the
 * queue's own address: search, program, status, orderby, order.
 *
 * @param {string} base  Download address (with its security nonce).
 * @param {Object} query Current API query (queryFromView).
 * @return {string} Address.
 */
function exportUrl( base, query ) {
	return addQueryArgs( base, {
		search: query.search,
		program: query.program.join( ',' ) || undefined,
		status: query.status.join( ',' ) || undefined,
		orderby: query.orderby,
		order: query.order,
	} );
}

/**
 * The table's columns.
 *
 * @param {Object[]} programs Program filter options from the server.
 * @param {Object[]} statuses Status filter options from the server.
 * @param {Object}   viewers  Names of other people viewing, by application ID.
 * @return {Object[]} DataViews fields.
 */
function buildFields( programs, statuses, viewers ) {
	return [
		{
			id: 'title',
			label: __( 'Application', 'grant-portal' ),
			enableHiding: false,
			getValue: ( { item } ) => item.title,
			render: ( { item } ) => (
				<div className="gp-queue__title">
					<strong>{ item.title }</strong>
					<span>{ item.organisation || item.applicant }</span>
					{ viewers[ item.id ] && (
						<span
							className="gp-queue__viewers"
							title={ __( 'Viewing now', 'grant-portal' ) }
						>
							<Icon icon={ seen } size={ 16 } />
							{ joinNames( viewers[ item.id ] ) }
						</span>
					) }
				</div>
			),
		},
		{
			id: 'program',
			label: __( 'Program', 'grant-portal' ),
			enableSorting: false,
			getValue: ( { item } ) => item.program.id,
			render: ( { item } ) => item.program.title,
			elements: programs,
			filterBy: { operators: [ 'isAny' ] },
		},
		{
			id: 'requested',
			label: __( 'Requested', 'grant-portal' ),
			type: 'integer',
			getValue: ( { item } ) => item.requested.amount,
			render: ( { item } ) =>
				item.awarded ? (
					<div className="gp-queue__score">
						<span>{ item.requested.formatted }</span>
						<span className="gp-queue__awarded">
							{ sprintf(
								/* translators: %s: Amount awarded. */
								__( '%s awarded', 'grant-portal' ),
								item.awarded
							) }
						</span>
					</div>
				) : (
					item.requested.formatted
				),
			filterBy: false,
		},
		{
			id: 'submitted',
			label: __( 'Submitted', 'grant-portal' ),
			type: 'datetime',
			getValue: ( { item } ) => item.submitted.date,
			render: ( { item } ) => item.submitted.formatted || '—',
			filterBy: false,
		},
		{
			id: 'status',
			label: __( 'Status', 'grant-portal' ),
			enableSorting: false,
			getValue: ( { item } ) => item.status,
			render: ( { item } ) => (
				<div className="gp-queue__status">
					<StatusBadge
						status={ item.status }
						label={ item.status_label }
					/>
					{ item.status === 'gp_under_review' &&
						item.review_started_by && (
							<span className="gp-queue__muted">
								{ sprintf(
									/* translators: %s: Staff member who started the review. */
									__( 'by %s', 'grant-portal' ),
									item.review_started_by
								) }
							</span>
						) }
				</div>
			),
			elements: statuses,
			filterBy: { operators: [ 'isAny' ] },
		},
		{
			id: 'score',
			label: __( 'Avg. score', 'grant-portal' ),
			type: 'number',
			getValue: ( { item } ) => item.score.average,
			render: ( { item } ) =>
				item.score.average === null ? (
					<span className="gp-queue__muted">
						{ __( 'Not scored', 'grant-portal' ) }
					</span>
				) : (
					<div className="gp-queue__score">
						<span>
							<strong>{ item.score.average }</strong>
							<span className="gp-queue__muted"> / 100</span>
						</span>
						<span className="gp-queue__muted">
							{ sprintf(
								/* translators: %d: Number of reviews. */
								_n(
									'%d review',
									'%d reviews',
									item.score.count,
									'grant-portal'
								),
								item.score.count
							) }
						</span>
					</div>
				),
			filterBy: false,
		},
	];
}

export default function Queue( { config, view, onChangeView, onOpen } ) {
	const [ result, setResult ] = useState( {
		items: [],
		total: 0,
		pages: 0,
		counts: {},
		programs: [],
		statuses: [],
	} );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ error, setError ] = useState( '' );

	// Only the newest request may update the table (older ones can arrive late).
	const latestRequest = useRef( 0 );
	const isFirstLoad = useRef( true );

	const query = useMemo( () => queryFromView( view ), [ view ] );

	useEffect( () => {
		const requestId = ++latestRequest.current;
		const delay = isFirstLoad.current ? 0 : DELAY;
		isFirstLoad.current = false;

		setIsLoading( true );

		const timer = setTimeout( () => {
			apiFetch( { path: addQueryArgs( config.restPath, query ) } )
				.then( ( response ) => {
					if ( requestId === latestRequest.current ) {
						setResult( response );
						setError( '' );
					}
				} )
				.catch( ( response ) => {
					if ( requestId === latestRequest.current ) {
						setError(
							response?.message ||
								__(
									'The applications could not be loaded.',
									'grant-portal'
								)
						);
					}
				} )
				.finally( () => {
					if ( requestId === latestRequest.current ) {
						setIsLoading( false );
					}
				} );
		}, delay );

		return () => clearTimeout( timer );
	}, [ config.restPath, query ] );

	// A page past the end (e.g. ?paged=99 after applications were removed): go to the last page.
	useEffect( () => {
		if ( ! isLoading && result.pages > 0 && view.page > result.pages ) {
			onChangeView( { ...view, page: result.pages }, { replace: true } );
		}
	}, [ isLoading, result.pages, view, onChangeView ] );

	// Who else has each visible application open (from the heartbeat).
	const [ viewers, setViewers ] = useState( {} );
	useHeartbeat(
		() => ( { queue: result.items.map( ( item ) => item.id ) } ),
		( reply ) => setViewers( reply.queue || {} )
	);

	const fields = useMemo(
		() => buildFields( result.programs, result.statuses, viewers ),
		[ result.programs, result.statuses, viewers ]
	);

	const allApplications = Object.values( result.counts ).reduce(
		( sum, count ) => sum + count,
		0
	);

	return (
		<div className="gp-review">
			<header className="gp-review__header">
				<div>
					<h1>{ __( 'Review applications', 'grant-portal' ) }</h1>
					<p className="gp-review__summary">
						{ sprintf(
							/* translators: 1: Number of applications, 2: Number waiting for review. */
							__(
								'%1$d applications · %2$d waiting for review',
								'grant-portal'
							),
							allApplications,
							result.counts.gp_submitted || 0
						) }
					</p>
				</div>

				{ config.exportUrl && (
					<Button
						variant="secondary"
						icon={ download }
						href={ exportUrl( config.exportUrl, query ) }
						disabled={ result.total === 0 }
						__next40pxDefaultSize
					>
						{ sprintf(
							/* translators: %d: Number of applications in the file. */
							_n(
								'Export %d application (CSV)',
								'Export %d applications (CSV)',
								result.total,
								'grant-portal'
							),
							result.total
						) }
					</Button>
				) }
			</header>

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			<DataViews
				data={ result.items }
				fields={ fields }
				view={ view }
				onChangeView={ onChangeView }
				paginationInfo={ {
					totalItems: result.total,
					totalPages: result.pages,
				} }
				defaultLayouts={ { table: {} } }
				getItemId={ ( item ) => String( item.id ) }
				isLoading={ isLoading }
				onClickItem={ ( item ) => onOpen( item.id ) }
				isItemClickable={ () => true }
				searchLabel={ __(
					'Search by project or organisation',
					'grant-portal'
				) }
			/>
		</div>
	);
}
