<?php
/**
 * Runs when the plugin is activated.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Core;

use GrantPortal\Database\Schema;
use GrantPortal\Users\Roles;

/**
 * One-time setup when an admin clicks "Activate" (and again, through the
 * Upgrader, whenever the plugin version changes).
 */
final class Activator {

	/**
	 * Option that stores the installed plugin version.
	 *
	 * @var string
	 */
	public const VERSION_OPTION = 'grant_portal_version';

	/**
	 * Handles plugin activation.
	 *
	 * @return void
	 */
	public static function activate(): void {
		update_option( self::VERSION_OPTION, GRANT_PORTAL_VERSION );

		// Create the Applicant, Reviewer and Program Manager roles.
		( new Roles() )->add_roles();

		// Create or update the plugin's own tables (reviews, notes, awards).
		( new Schema() )->install();

		// Rebuild permalinks so custom post type URLs work.
		flush_rewrite_rules();
	}
}
