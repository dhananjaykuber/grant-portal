<?php
/**
 * Award repository.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Awards;

use GrantPortal\Database\Schema;

/**
 * Reads and saves awards in the {prefix}gp_awards table: the budget
 * ledger. Each row is money taken from a program's budget for one
 * application; a program's "awarded so far" is the sum of its rows.
 *
 * Every query is prepared; %i safely inserts the table name.
 */
final class AwardRepository {

	/**
	 * Records an award. Fails (returns false) if the application already
	 * has one, because application_id is UNIQUE.
	 *
	 * @param int $application_id Application ID.
	 * @param int $program_id     Program the money comes from.
	 * @param int $amount         Amount in whole rupees.
	 * @param int $awarded_by     Staff member's user ID.
	 * @return bool Whether it was saved.
	 */
	public function add( int $application_id, int $program_id, int $amount, int $awarded_by ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Our own table.
		$saved = $wpdb->insert(
			Schema::awards_table(),
			array(
				'application_id' => $application_id,
				'program_id'     => $program_id,
				'amount'         => $amount,
				'awarded_by'     => $awarded_by,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%s' )
		);

		return 1 === $saved;
	}

	/**
	 * An application's award, if it has one.
	 *
	 * @param int $application_id Application ID.
	 * @return array{amount: int, program_id: int, awarded_by: int, created_at: string}|null
	 */
	public function for_application( int $application_id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; always fresh.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT amount, program_id, awarded_by, created_at FROM %i WHERE application_id = %d',
				Schema::awards_table(),
				$application_id
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		return array(
			'amount'     => (int) $row['amount'],
			'program_id' => (int) $row['program_id'],
			'awarded_by' => (int) $row['awarded_by'],
			'created_at' => (string) $row['created_at'],
		);
	}

	/**
	 * Total awarded from a program's budget so far.
	 *
	 * @param int $program_id Program ID.
	 * @return int Whole rupees.
	 */
	public function total_for_program( int $program_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must be exact when checking the budget.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(amount), 0) FROM %i WHERE program_id = %d',
				Schema::awards_table(),
				$program_id
			)
		);
	}

	/**
	 * Total awarded and number of awards, across all programs.
	 *
	 * @return array{awarded: int, count: int}
	 */
	public function totals(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$row = (array) $wpdb->get_row(
			$wpdb->prepare( 'SELECT COALESCE(SUM(amount), 0) AS awarded, COUNT(*) AS awards FROM %i', Schema::awards_table() ),
			ARRAY_A
		);

		return array(
			'awarded' => (int) ( $row['awarded'] ?? 0 ),
			'count'   => (int) ( $row['awards'] ?? 0 ),
		);
	}

	/**
	 * Total awarded and number of awards for several programs, in one query
	 * (for the Programs list).
	 *
	 * @param int[] $program_ids Program IDs.
	 * @return array<int, array{awarded: int, count: int}> Keyed by program ID; missing = nothing awarded.
	 */
	public function totals_by_program( array $program_ids ): array {
		global $wpdb;

		$program_ids = array_values( array_filter( array_map( 'intval', $program_ids ) ) );

		if ( ! $program_ids ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $program_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; must be exact.
		$rows = (array) $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One %d per ID, passed with "...".
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is only "%d,%d,…".
				"SELECT program_id, SUM(amount) AS awarded, COUNT(*) AS awards FROM %i WHERE program_id IN ($placeholders) GROUP BY program_id",
				Schema::awards_table(),
				...$program_ids
			),
			ARRAY_A
		);

		$totals = array();

		foreach ( $rows as $row ) {
			$totals[ (int) $row['program_id'] ] = array(
				'awarded' => (int) $row['awarded'],
				'count'   => (int) $row['awards'],
			);
		}

		return $totals;
	}

	/**
	 * Awards for several applications, in one query (for exports).
	 *
	 * @param int[] $application_ids Application IDs.
	 * @return array<int, array{amount: int, created_at: string}> Keyed by application ID; missing = not awarded.
	 */
	public function for_applications( array $application_ids ): array {
		global $wpdb;

		$application_ids = array_values( array_filter( array_map( 'intval', $application_ids ) ) );

		if ( ! $application_ids ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $application_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; must be exact.
		$rows = (array) $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One %d per ID, passed with "...".
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is only "%d,%d,…".
				"SELECT application_id, amount, created_at FROM %i WHERE application_id IN ($placeholders)",
				Schema::awards_table(),
				...$application_ids
			),
			ARRAY_A
		);

		$awards = array();

		foreach ( $rows as $row ) {
			$awards[ (int) $row['application_id'] ] = array(
				'amount'     => (int) $row['amount'],
				'created_at' => (string) $row['created_at'],
			);
		}

		return $awards;
	}

	/**
	 * Deletes an application's award (when the application is deleted),
	 * which returns the money to the program's budget.
	 *
	 * @param int $application_id Application ID.
	 * @return void
	 */
	public function delete_for_application( int $application_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$wpdb->delete( Schema::awards_table(), array( 'application_id' => $application_id ), array( '%d' ) );
	}
}
