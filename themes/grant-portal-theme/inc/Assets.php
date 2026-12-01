<?php
/**
 * Enqueues built styles.
 *
 * @package GrantPortalTheme
 */

declare( strict_types = 1 );

namespace GrantPortalTheme;

/**
 * Loads files from build/ by name, with the right version.
 *
 *     $assets->enqueue_style( 'style' ); // build/css/style.css
 *
 * The version comes from the *.asset.php file that `npm run build`
 * generates, so browsers download the file again after every change.
 */
final class Assets {

	/**
	 * Prefix added to every handle, e.g. "grant-portal-theme-style".
	 *
	 * @var string
	 */
	private const HANDLE_PREFIX = 'grant-portal-theme-';

	/**
	 * Enqueues build/css/{name}.css, and its RTL version on RTL sites.
	 *
	 * @param string   $name         File name without extension, e.g. "style".
	 * @param string[] $dependencies Style handles that must load first.
	 * @return bool False if the file has not been built.
	 */
	public function enqueue_style( string $name, array $dependencies = array() ): bool {
		$file = 'build/css/' . $name . '.css';

		if ( ! is_readable( GRANT_PORTAL_THEME_DIR . $file ) ) {
			return false;
		}

		$handle = self::HANDLE_PREFIX . $name;

		wp_enqueue_style(
			$handle,
			GRANT_PORTAL_THEME_URL . $file,
			$dependencies,
			$this->get_version( 'build/css/' . $name )
		);

		// On RTL sites, WordPress swaps in build/css/{name}-rtl.css.
		wp_style_add_data( $handle, 'rtl', 'replace' );

		return true;
	}

	/**
	 * Reads the version from build/{path}.asset.php, or falls back
	 * to the theme version.
	 *
	 * @param string $path Path without extension, e.g. "build/css/style".
	 * @return string
	 */
	private function get_version( string $path ): string {
		$asset_file = GRANT_PORTAL_THEME_DIR . $path . '.asset.php';

		if ( is_readable( $asset_file ) ) {
			$asset = require $asset_file;

			return (string) ( $asset['version'] ?? GRANT_PORTAL_THEME_VERSION );
		}

		return GRANT_PORTAL_THEME_VERSION;
	}
}
