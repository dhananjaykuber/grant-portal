/**
 * Every reviewer's total and the average. Click a reviewer to see
 * their score for each criterion.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

export default function TeamScores( { application } ) {
	const { reviews, average, rubric } = application;

	return (
		<section className="gp-panel">
			<h2 className="gp-panel__title">
				{ __( 'Team scores', 'grant-portal' ) }
			</h2>

			{ reviews.length === 0 ? (
				<p className="gp-panel__hint">
					{ __(
						'Nobody has scored this application yet.',
						'grant-portal'
					) }
				</p>
			) : (
				<>
					<div className="gp-score-total gp-score-total--average">
						<span>
							{ sprintf(
								/* translators: %d: Number of reviews. */
								_n(
									'Average of %d review',
									'Average of %d reviews',
									reviews.length,
									'grant-portal'
								),
								reviews.length
							) }
						</span>
						<strong>
							{ average }
							<span className="gp-queue__muted"> / 100</span>
						</strong>
					</div>

					<ul className="gp-reviews">
						{ reviews.map( ( review ) => (
							<li key={ review.reviewer + review.updated }>
								<details>
									<summary>
										<span>{ review.reviewer }</span>
										<strong>{ review.total }</strong>
									</summary>
									<dl>
										{ rubric.criteria.map(
											( criterion ) => (
												<div key={ criterion.key }>
													<dt>{ criterion.label }</dt>
													<dd>
														{ review.scores[
															criterion.key
														] ?? '—' }{ ' ' }
														/ { rubric.max }
													</dd>
												</div>
											)
										) }
									</dl>
									<p className="gp-panel__hint">
										{ sprintf(
											/* translators: %s: Date. */
											__( 'Updated %s', 'grant-portal' ),
											review.updated
										) }
									</p>
								</details>
							</li>
						) ) }
					</ul>
				</>
			) }
		</section>
	);
}
