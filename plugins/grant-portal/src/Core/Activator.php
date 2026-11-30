<?php
/**
 * Runs when the plugin is activated.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Core;

/**
 * One-time setup when an admin clicks "Activate".
 *
 * Later this will also create roles and database tables.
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

		// Rebuild permalinks so custom post type URLs work.
		flush_rewrite_rules();
	}
}
