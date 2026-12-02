/**
 * Small formatting helpers shared by the detail screen.
 */

const rupees = new Intl.NumberFormat( 'en-IN', {
	style: 'currency',
	currency: 'INR',
	maximumFractionDigits: 0,
} );

/**
 * ₹ amount with Indian grouping (₹6,90,000), like Domain\Money.
 *
 * @param {number} amount Whole rupees.
 * @return {string} Formatted amount.
 */
export const formatMoney = ( amount ) => rupees.format( Number( amount ) || 0 );

/**
 * A "YYYY-MM-DD" date as "15 January 2027".
 *
 * @param {string} date Date.
 * @return {string} Formatted date.
 */
export function formatDate( date ) {
	const parsed = new Date( date + 'T00:00:00' );

	return isNaN( parsed )
		? date
		: parsed.toLocaleDateString( 'en-IN', {
				day: 'numeric',
				month: 'long',
				year: 'numeric',
			} );
}

/**
 * File size as "93 KB" / "1.2 MB".
 *
 * @param {number} bytes Size in bytes.
 * @return {string} Readable size.
 */
export function formatSize( bytes ) {
	if ( bytes >= 1024 * 1024 ) {
		return ( bytes / ( 1024 * 1024 ) ).toFixed( 1 ) + ' MB';
	}

	return Math.max( 1, Math.round( bytes / 1024 ) ) + ' KB';
}

/**
 * Weighted total out of 100, the same sum as Review\Rubric::total():
 * each criterion's score / max × its weight.
 *
 * @param {Object} rubric Rubric (min, max, criteria).
 * @param {Object} scores Score per criterion key.
 * @return {number|null} Total, or null until every criterion is scored.
 */
export function rubricTotal( rubric, scores ) {
	let total = 0;

	for ( const criterion of rubric.criteria ) {
		const score = scores[ criterion.key ];

		if ( ! score ) {
			return null;
		}

		total += ( score / rubric.max ) * criterion.weight;
	}

	return Math.round( total * 10 ) / 10;
}
