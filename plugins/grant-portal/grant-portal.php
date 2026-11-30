<?php
/**
 * Plugin Name:       Grant Portal
 * Description:       Publish grants and fellowships, collect applications, review them against a rubric and award funding.
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Author:            Dhananjay Kuber
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       grant-portal
 * Domain Path:       /languages
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GRANT_PORTAL_VERSION', '0.1.0' );
define( 'GRANT_PORTAL_FILE', __FILE__ );
define( 'GRANT_PORTAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'GRANT_PORTAL_URL', plugin_dir_url( __FILE__ ) );

// Composer autoloader. Bail out gracefully if `composer install` has not been run.
$grant_portal_autoloader = GRANT_PORTAL_DIR . 'vendor/autoload.php';

if ( ! is_readable( $grant_portal_autoloader ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Grant Portal: dependencies are missing. Run "composer install" in the plugin directory.', 'grant-portal' )
			);
		}
	);
	return;
}

require_once $grant_portal_autoloader;

// These must be registered when this file loads, not inside a later hook.
register_activation_hook( GRANT_PORTAL_FILE, array( Core\Activator::class, 'activate' ) );
register_deactivation_hook( GRANT_PORTAL_FILE, array( Core\Deactivator::class, 'deactivate' ) );

/**
 * Returns the single Plugin instance.
 *
 * A static accessor keeps one shared instance without making
 * the Plugin class itself a singleton.
 *
 * @return Plugin
 */
function plugin(): Plugin {
	static $instance = null;

	if ( null === $instance ) {
		$instance = new Plugin( GRANT_PORTAL_FILE, GRANT_PORTAL_VERSION );
	}

	return $instance;
}

add_action( 'plugins_loaded', static fn() => plugin()->boot() );
