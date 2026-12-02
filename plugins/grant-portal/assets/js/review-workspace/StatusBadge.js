/**
 * Coloured status pill, e.g. [Under review].
 *
 * @param {Object} props        Props.
 * @param {string} props.status Status value, e.g. "gp_under_review".
 * @param {string} props.label  Status label, e.g. "Under review".
 * @return {Element} Badge.
 */
export default function StatusBadge( { status, label } ) {
	return (
		<span
			className={ `gp-status gp-status--${ status.replace( 'gp_', '' ) }` }
		>
			{ label }
		</span>
	);
}
