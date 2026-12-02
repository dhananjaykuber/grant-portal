<?php
/**
 * Custom database tables.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Database;

/**
 * Creates and updates the plugin's own tables, for data that does not fit
 * post meta well (many rows per application, sorted and averaged):
 *
 * - {prefix}gp_reviews: one row per reviewer per application, with their
 *                       score for each rubric criterion and the total.
 * - {prefix}gp_notes:   internal staff notes and automatic status entries.
 * - {prefix}gp_awards:  one row per awarded application: the amount taken
 *                       from its program's budget (the budget ledger).
 *
 * Uses WordPress's dbDelta(), which creates missing tables and adds missing
 * columns, so install() is safe to run again on every upgrade.
 */
final class Schema {

	/**
	 * Reviews table name, with the site's prefix.
	 *
	 * @return string
	 */
	public static function reviews_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'gp_reviews';
	}

	/**
	 * Notes table name, with the site's prefix.
	 *
	 * @return string
	 */
	public static function notes_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'gp_notes';
	}

	/**
	 * Awards table name, with the site's prefix.
	 *
	 * @return string
	 */
	public static function awards_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'gp_awards';
	}

	/**
	 * Creates or updates the tables.
	 *
	 * The dbDelta() function is strict about formatting: one column per line,
	 * two spaces after PRIMARY KEY, KEY names on every index.
	 *
	 * @return void
	 */
	public function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$reviews = self::reviews_table();
		$notes   = self::notes_table();
		$awards  = self::awards_table();

		dbDelta(
			"CREATE TABLE {$reviews} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				application_id bigint(20) unsigned NOT NULL,
				reviewer_id bigint(20) unsigned NOT NULL,
				scores longtext NOT NULL,
				total decimal(5,2) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY application_reviewer (application_id,reviewer_id),
				KEY application_id (application_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$notes} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				application_id bigint(20) unsigned NOT NULL,
				author_id bigint(20) unsigned NOT NULL DEFAULT 0,
				body text NOT NULL,
				is_system tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY application_id (application_id)
			) {$charset};"
		);

		// One award per application (UNIQUE), so it can never be paid twice.
		dbDelta(
			"CREATE TABLE {$awards} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				application_id bigint(20) unsigned NOT NULL,
				program_id bigint(20) unsigned NOT NULL,
				amount bigint(20) unsigned NOT NULL,
				awarded_by bigint(20) unsigned NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY application_id (application_id),
				KEY program_id (program_id)
			) {$charset};"
		);
	}
}
