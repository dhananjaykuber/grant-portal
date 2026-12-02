<?php
/**
 * Awarding money from a program's budget.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Awards;

use GrantPortal\Domain\Money;
use GrantPortal\Domain\ProgramBudget;
use GrantPortal\Meta\ProgramMeta;
use WP_Error;

/**
 * Takes an award out of a program's budget, safely:
 *
 * 1. Locks the program (a MySQL named lock), so two managers awarding
 *    at the same moment are handled one after the other.
 * 2. Re-reads what is left and checks the amount (ProgramBudget).
 * 3. Saves the award row (the ledger), then unlocks.
 *
 * Without the lock, two ₹5L awards could both see "₹6L left" and
 * overspend the budget.
 */
final class AwardService {

	/**
	 * Seconds to wait for another award on the same program to finish.
	 *
	 * @var int
	 */
	private const LOCK_TIMEOUT = 10;

	/**
	 * The awards ledger.
	 *
	 * @var AwardRepository
	 */
	private readonly AwardRepository $awards;

	/**
	 * Constructor.
	 *
	 * @param AwardRepository $awards The awards ledger.
	 */
	public function __construct( AwardRepository $awards ) {
		$this->awards = $awards;
	}

	/**
	 * A program's budget right now.
	 *
	 * @param int $program_id Program ID.
	 * @return ProgramBudget
	 */
	public function budget( int $program_id ): ProgramBudget {
		return new ProgramBudget(
			new Money( absint( get_post_meta( $program_id, ProgramMeta::BUDGET_TOTAL, true ) ) ),
			new Money( $this->awards->total_for_program( $program_id ) ),
			new Money( absint( get_post_meta( $program_id, ProgramMeta::MAX_AWARD, true ) ) )
		);
	}

	/**
	 * An application's award, if it has one.
	 *
	 * @param int $application_id Application ID.
	 * @return array{amount: int, program_id: int, awarded_by: int, created_at: string}|null
	 */
	public function award_for( int $application_id ): ?array {
		return $this->awards->for_application( $application_id );
	}

	/**
	 * Takes the amount from the program's budget for this application.
	 *
	 * @param int $application_id Application ID.
	 * @param int $program_id     Program ID.
	 * @param int $amount         Whole rupees.
	 * @param int $user_id        Staff member awarding it.
	 * @return true|WP_Error
	 */
	public function take_from_budget( int $application_id, int $program_id, int $amount, int $user_id ): bool|WP_Error {
		if ( $amount < 1 ) {
			return $this->invalid( __( 'Please enter an amount to award.', 'grant-portal' ) );
		}

		if ( ! $this->lock( $program_id ) ) {
			return new WP_Error( 'grant_portal_busy', __( 'Another award for this program is being saved. Please try again.', 'grant-portal' ), array( 'status' => 409 ) );
		}

		try {
			$problem = $this->budget( $program_id )->problem_with( new Money( $amount ) );

			if ( null !== $problem ) {
				return $this->invalid( $problem );
			}

			if ( ! $this->awards->add( $application_id, $program_id, $amount, $user_id ) ) {
				return new WP_Error( 'grant_portal_already_awarded', __( 'This application has already been awarded.', 'grant-portal' ), array( 'status' => 409 ) );
			}

			return true;
		} finally {
			$this->unlock( $program_id );
		}
	}

	/**
	 * Removes an application's award (when the application is deleted).
	 *
	 * @param int $application_id Application ID.
	 * @return void
	 */
	public function delete_for_application( int $application_id ): void {
		$this->awards->delete_for_application( $application_id );
	}

	/**
	 * A 422 error for the amount field.
	 *
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private function invalid( string $message ): WP_Error {
		return new WP_Error(
			'grant_portal_invalid',
			$message,
			array(
				'status' => 422,
				'errors' => array( 'amount' => $message ),
			)
		);
	}

	/**
	 * Waits for, then takes, the program's lock.
	 *
	 * @param int $program_id Program ID.
	 * @return bool Whether the lock was taken.
	 */
	private function lock( int $program_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
		return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $this->lock_name( $program_id ), self::LOCK_TIMEOUT ) );
	}

	/**
	 * Releases the program's lock.
	 *
	 * @param int $program_id Program ID.
	 * @return void
	 */
	private function unlock( int $program_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $this->lock_name( $program_id ) ) );
	}

	/**
	 * Lock name, unique per site and program.
	 *
	 * @param int $program_id Program ID.
	 * @return string
	 */
	private function lock_name( int $program_id ): string {
		global $wpdb;

		return $wpdb->prefix . 'gp_award_' . $program_id;
	}
}
