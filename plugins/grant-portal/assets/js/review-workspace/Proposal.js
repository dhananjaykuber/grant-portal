/**
 * The application's answers, step by step, in the same order the
 * applicant filled them in. Each field type has its own display.
 */
import { __ } from '@wordpress/i18n';

import { formatDate, formatMoney, formatSize } from './format';

/**
 * The budget lines as a table, with a total row.
 *
 * @param {Object}   props
 * @param {Object[]} props.lines      Budget lines (category, description, amount).
 * @param {Object}   props.categories Category labels by key.
 */
function BudgetTable( { lines, categories } ) {
	if ( ! lines?.length ) {
		return <Empty />;
	}

	const total = lines.reduce(
		( sum, line ) => sum + Number( line.amount ),
		0
	);

	return (
		<table className="gp-budget">
			<thead>
				<tr>
					<th>{ __( 'Category', 'grant-portal' ) }</th>
					<th>{ __( 'Description', 'grant-portal' ) }</th>
					<th className="gp-budget__amount">
						{ __( 'Amount', 'grant-portal' ) }
					</th>
				</tr>
			</thead>
			<tbody>
				{ lines.map( ( line, index ) => (
					<tr key={ index }>
						<td>
							{ categories?.[ line.category ] || line.category }
						</td>
						<td>{ line.description }</td>
						<td className="gp-budget__amount">
							{ formatMoney( line.amount ) }
						</td>
					</tr>
				) ) }
			</tbody>
			<tfoot>
				<tr>
					<th colSpan="2">{ __( 'Total', 'grant-portal' ) }</th>
					<th className="gp-budget__amount">
						{ formatMoney( total ) }
					</th>
				</tr>
			</tfoot>
		</table>
	);
}

/**
 * An uploaded document: name, type and size, opening in a new tab.
 * The URL goes through the permission-checked documents endpoint.
 *
 * @param {Object} props
 * @param {Object} props.file Stored document (name, type, size, url).
 */
function DocumentLink( { file } ) {
	if ( ! file?.url ) {
		return <Empty text={ __( 'Not uploaded', 'grant-portal' ) } />;
	}

	const extension = file.name.split( '.' ).pop().toUpperCase();

	return (
		<a
			className="gp-document"
			href={ file.url }
			target="_blank"
			rel="noopener noreferrer"
		>
			<span className="gp-document__type">{ extension }</span>
			<span className="gp-document__name">{ file.name }</span>
			<span className="gp-document__size">
				{ formatSize( file.size ) }
			</span>
		</a>
	);
}

/**
 * Shown for a question left blank.
 *
 * @param {Object} props
 * @param {string} props.text Text to show.
 */
function Empty( { text = __( 'Not answered', 'grant-portal' ) } ) {
	return <span className="gp-answer__empty">{ text }</span>;
}

/**
 * One answer, displayed for its field type.
 *
 * @param {Object}                                props
 * @param {Object}                                props.field Field (name, label, type, options).
 * @param {?(string|number|boolean|Object|Array)} props.value The applicant's answer.
 */
function Answer( { field, value } ) {
	switch ( field.type ) {
		case 'budget':
			return <BudgetTable lines={ value } categories={ field.options } />;
		case 'file':
			return <DocumentLink file={ value } />;
		case 'checkbox':
			return value
				? __( 'Yes', 'grant-portal' )
				: __( 'No', 'grant-portal' );
	}

	if ( value === null || value === undefined || value === '' ) {
		return <Empty />;
	}

	switch ( field.type ) {
		case 'select':
			return field.options?.[ value ] || value;
		case 'date':
			return formatDate( value );
		case 'url':
			return (
				<a href={ value } target="_blank" rel="noopener noreferrer">
					{ value }
				</a>
			);
		case 'textarea':
			return <div className="gp-answer__long">{ value }</div>;
		default:
			return String( value );
	}
}

export default function Proposal( { steps, values } ) {
	return steps.map( ( step ) => {
		// Wide fields (long text, tables, files) take a full row; short ones sit two by two.
		const isWide = ( field ) =>
			[ 'textarea', 'budget', 'file', 'checkbox' ].includes( field.type );

		return (
			<section className="gp-panel" key={ step.key }>
				<h2 className="gp-panel__title">{ step.label }</h2>
				<dl className="gp-answers">
					{ step.fields.map( ( field ) => (
						<div
							key={ field.name }
							className={
								'gp-answer' +
								( isWide( field ) ? ' gp-answer--wide' : '' )
							}
						>
							<dt>{ field.label }</dt>
							<dd>
								<Answer
									field={ field }
									value={ values[ field.name ] }
								/>
							</dd>
						</div>
					) ) }
				</dl>
			</section>
		);
	} );
}
