<?php
/**
 * Review score repository.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Review;

use GrantPortal\Database\Schema;

/**
 * Reads and saves reviewers' scores in the {prefix}gp_reviews table.
 * One row per reviewer per application; saving again updates it.
 *
 * Every query is prepared; %i safely inserts the table name.
 */
final class ScoreRepository {

	/**
	 * Saves a reviewer's scores, replacing their earlier ones.
	 *
	 * @param int                $application_id Application ID.
	 * @param int                $reviewer_id    Reviewer's user ID.
	 * @param array<string, int> $scores         Score per criterion.
	 * @param float              $total          Weighted total out of 100.
	 * @return void
	 */
	public function save( int $application_id, int $reviewer_id, array $scores, float $total ): void {
		global $wpdb;

		$now = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; always fresh.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (application_id, reviewer_id, scores, total, created_at, updated_at)
				VALUES (%d, %d, %s, %f, %s, %s)
				ON DUPLICATE KEY UPDATE scores = VALUES(scores), total = VALUES(total), updated_at = VALUES(updated_at)',
				Schema::reviews_table(),
				$application_id,
				$reviewer_id,
				(string) wp_json_encode( $scores ),
				$total,
				$now,
				$now
			)
		);
	}

	/**
	 * Every reviewer's scores for an application, most recent first.
	 *
	 * @param int $application_id Application ID.
	 * @return array<int, array{reviewer_id: int, scores: array<string, int>, total: float, updated_at: string}>
	 */
	public function for_application( int $application_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; always fresh.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT reviewer_id, scores, total, updated_at FROM %i WHERE application_id = %d ORDER BY updated_at DESC',
				Schema::reviews_table(),
				$application_id
			),
			ARRAY_A
		);

		return array_map(
			static fn( array $row ): array => array(
				'reviewer_id' => (int) $row['reviewer_id'],
				'scores'      => (array) json_decode( (string) $row['scores'], true ),
				'total'       => (float) $row['total'],
				'updated_at'  => (string) $row['updated_at'],
			),
			$rows
		);
	}

	/**
	 * Average total and number of reviews for one application.
	 *
	 * @param int $application_id Application ID.
	 * @return array{average: float, count: int}
	 */
	public function average_for( int $application_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; always fresh.
		$row = (array) $wpdb->get_row(
			$wpdb->prepare(
				'SELECT AVG(total) AS average, COUNT(*) AS reviews FROM %i WHERE application_id = %d',
				Schema::reviews_table(),
				$application_id
			),
			ARRAY_A
		);

		return array(
			'average' => round( (float) ( $row['average'] ?? 0 ), 1 ),
			'count'   => (int) ( $row['reviews'] ?? 0 ),
		);
	}

	/**
	 * One reviewer's totals for several applications, in a single query
	 * (used for the visible page of the queue).
	 *
	 * @param int   $reviewer_id     Reviewer's user ID.
	 * @param int[] $application_ids Application IDs.
	 * @return array<int, float> Total keyed by application ID; missing = not scored.
	 */
	public function totals_by_reviewer( int $reviewer_id, array $application_ids ): array {
		global $wpdb;

		$application_ids = array_values( array_filter( array_map( 'intval', $application_ids ) ) );

		if ( ! $application_ids ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $application_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; always fresh.
		$rows = (array) $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One %d per ID, passed with "...".
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is only "%d,%d,…".
				"SELECT application_id, total FROM %i WHERE reviewer_id = %d AND application_id IN ($placeholders)",
				Schema::reviews_table(),
				$reviewer_id,
				...$application_ids
			),
			ARRAY_A
		);

		$totals = array();

		foreach ( $rows as $row ) {
			$totals[ (int) $row['application_id'] ] = (float) $row['total'];
		}

		return $totals;
	}

	/**
	 * Average total and number of reviews, for every reviewed application.
	 *
	 * @return array<int, array{average: float, count: int}> Keyed by application ID.
	 */
	public function averages(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; always fresh.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT application_id, AVG(total) AS average, COUNT(*) AS reviews FROM %i GROUP BY application_id',
				Schema::reviews_table()
			),
			ARRAY_A
		);

		$averages = array();

		foreach ( $rows as $row ) {
			$averages[ (int) $row['application_id'] ] = array(
				'average' => round( (float) $row['average'], 1 ),
				'count'   => (int) $row['reviews'],
			);
		}

		return $averages;
	}

	/**
	 * Deletes all scores for an application (when it is deleted).
	 *
	 * @param int $application_id Application ID.
	 * @return void
	 */
	public function delete_for_application( int $application_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$wpdb->delete( Schema::reviews_table(), array( 'application_id' => $application_id ), array( '%d' ) );
	}
}
