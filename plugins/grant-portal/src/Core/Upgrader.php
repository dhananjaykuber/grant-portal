<?php
/**
 * Runs setup again when the plugin's code is updated.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Core;

/**
 * Keeps the database in step with the code.
 *
 * WordPress only runs activation when someone clicks "Activate", not when
 * the code is updated (plugin update, git pull, deploy). So on each admin
 * page load this compares the version saved in the database with the
 * version in the code, and re-runs setup once if they differ.
 *
 * Bump GRANT_PORTAL_VERSION whenever roles, tables or URLs change.
 */
final class Upgrader {

	/**
	 * Hooks the version check into wp-admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_upgrade' ) );
	}

	/**
	 * Re-runs setup if the code version differs from the saved one.
	 *
	 * @return void
	 */
	public function maybe_upgrade(): void {
		// Same version: setup is already up to date, nothing to do.
		if ( GRANT_PORTAL_VERSION === get_option( Activator::VERSION_OPTION ) ) {
			return;
		}

		// Refreshes roles and permalinks, then saves the new version.
		Activator::activate();
	}
}
