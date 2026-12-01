<?php
/**
 * Theme bootstrap.
 *
 * Block themes need very little PHP: theme.json, templates and parts
 * do most of the work. This file only loads the theme's classes from
 * inc/ (via Composer) and boots them.
 *
 * @package GrantPortalTheme
 */

declare( strict_types = 1 );

namespace GrantPortalTheme;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GRANT_PORTAL_THEME_VERSION', wp_get_theme()->get( 'Version' ) );
define( 'GRANT_PORTAL_THEME_DIR', trailingslashit( get_template_directory() ) );
define( 'GRANT_PORTAL_THEME_URL', trailingslashit( get_template_directory_uri() ) );

// Composer autoloader. Bail out gracefully if `composer install` has not been run.
$grant_portal_theme_autoloader = GRANT_PORTAL_THEME_DIR . 'vendor/autoload.php';

if ( ! is_readable( $grant_portal_theme_autoloader ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Grant Portal Theme: dependencies are missing. Run "composer install" in the theme directory.', 'grant-portal-theme' )
			);
		}
	);
	return;
}

require_once $grant_portal_theme_autoloader;

( new Theme( new Assets() ) )->boot();
