<?php
/**
 * Runs when the plugin is deactivated.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Core;

/**
 * Cleanup when an admin clicks "Deactivate".
 *
 * Data (programs, applications, settings) is kept, so nothing is
 * lost if the plugin is turned back on. Deleting data belongs in
 * uninstall, not here.
 */
final class Deactivator {

	/**
	 * Handles plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		// Remove this plugin's custom post type URLs from permalinks.
		flush_rewrite_rules();
	}
}
