<?php
/**
 * Budget and application numbers per program.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Awards;

use GrantPortal\Applications\ApplicationRepository;
use GrantPortal\Domain\ApplicationStatus;
use GrantPortal\Domain\Money;
use GrantPortal\Domain\ProgramBudget;
use GrantPortal\Meta\ProgramMeta;

/**
 * What a manager wants to know about each program at a glance:
 *
 * - Budget:       ProgramBudget (total, awarded, left).
 * - Awards:       number of awarded applications.
 * - Applications: submitted applications (drafts not counted).
 * - Waiting:      submitted, not yet picked up for review.
 *
 * The for() method loads several programs with two grouped queries in total
 * (awards and application counts), however many programs there are.
 */
final class ProgramSummaries {

	/**
	 * The awards ledger.
	 *
	 * @var AwardRepository
	 */
	private readonly AwardRepository $awards;

	/**
	 * Reads application data.
	 *
	 * @var ApplicationRepository
	 */
	private readonly ApplicationRepository $applications;

	/**
	 * Constructor.
	 *
	 * @param AwardRepository       $awards       The awards ledger.
	 * @param ApplicationRepository $applications Reads application data.
	 */
	public function __construct( AwardRepository $awards, ApplicationRepository $applications ) {
		$this->awards       = $awards;
		$this->applications = $applications;
	}

	/**
	 * Summaries for several programs.
	 *
	 * @param int[] $program_ids Program IDs.
	 * @return array<int, array{budget: ProgramBudget, awards: int, applications: int, waiting: int}> Keyed by program ID.
	 */
	public function for( array $program_ids ): array {
		$program_ids = array_values( array_unique( array_filter( array_map( 'intval', $program_ids ) ) ) );
		$awarded     = $this->awards->totals_by_program( $program_ids );
		$counts      = $this->applications->counts_by_program( $program_ids );
		$summaries   = array();

		foreach ( $program_ids as $id ) {
			$summaries[ $id ] = array(
				'budget'       => new ProgramBudget(
					new Money( absint( get_post_meta( $id, ProgramMeta::BUDGET_TOTAL, true ) ) ),
					new Money( $awarded[ $id ]['awarded'] ?? 0 ),
					new Money( absint( get_post_meta( $id, ProgramMeta::MAX_AWARD, true ) ) )
				),
				'awards'       => $awarded[ $id ]['count'] ?? 0,
				'applications' => array_sum( $counts[ $id ] ?? array() ),
				'waiting'      => $counts[ $id ][ ApplicationStatus::Submitted->value ] ?? 0,
			);
		}

		return $summaries;
	}

	/**
	 * One program's summary, ready for the REST API.
	 *
	 * @param int $program_id Program ID.
	 * @return array<string, mixed>
	 */
	public function to_array( int $program_id ): array {
		$summary = $this->for( array( $program_id ) )[ $program_id ];

		return array(
			'budget'       => $summary['budget']->to_array(),
			'awards'       => $summary['awards'],
			'applications' => $summary['applications'],
			'waiting'      => $summary['waiting'],
		);
	}
}
