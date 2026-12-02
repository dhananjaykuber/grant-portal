<?php
/**
 * Internal note repository.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Review;

use GrantPortal\Database\Schema;

/**
 * Reads and saves internal staff notes in the {prefix}gp_notes table.
 * Applicants never see these.
 *
 * "System" notes are written automatically (e.g. "Status changed to
 * Under review"), giving each application a simple history.
 */
final class NoteRepository {

	/**
	 * Adds a note.
	 *
	 * @param int    $application_id Application ID.
	 * @param int    $author_id      Author's user ID (0 for system notes).
	 * @param string $body           Note text.
	 * @param bool   $is_system      Whether it was written automatically.
	 * @return int New note ID.
	 */
	public function add( int $application_id, int $author_id, string $body, bool $is_system = false ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Our own table.
		$wpdb->insert(
			Schema::notes_table(),
			array(
				'application_id' => $application_id,
				'author_id'      => $author_id,
				'body'           => $body,
				'is_system'      => $is_system ? 1 : 0,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%d', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * An application's notes, newest first.
	 *
	 * @param int $application_id Application ID.
	 * @return array<int, array{id: int, author_id: int, body: string, is_system: bool, created_at: string}>
	 */
	public function for_application( int $application_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; always fresh.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, author_id, body, is_system, created_at FROM %i WHERE application_id = %d ORDER BY created_at DESC, id DESC',
				Schema::notes_table(),
				$application_id
			),
			ARRAY_A
		);

		return array_map(
			static fn( array $row ): array => array(
				'id'         => (int) $row['id'],
				'author_id'  => (int) $row['author_id'],
				'body'       => (string) $row['body'],
				'is_system'  => (bool) $row['is_system'],
				'created_at' => (string) $row['created_at'],
			),
			$rows
		);
	}

	/**
	 * Deletes all notes for an application (when it is deleted).
	 *
	 * @param int $application_id Application ID.
	 * @return void
	 */
	public function delete_for_application( int $application_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$wpdb->delete( Schema::notes_table(), array( 'application_id' => $application_id ), array( '%d' ) );
	}
}
