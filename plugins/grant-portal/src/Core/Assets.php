<?php
/**
 * Enqueues built scripts and styles.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Core;

/**
 * Loads files from build/ by name, with the right dependencies and version.
 *
 *     $assets->enqueue_script( 'program-details' ); // build/js/program-details.js
 *     $assets->enqueue_style( 'admin' );            // build/css/admin.css
 *
 * Dependencies and version come from the *.asset.php file that
 * `npm run build` generates next to each file.
 */
final class Assets {

	/**
	 * Prefix added to every handle, e.g. "grant-portal-program-details".
	 *
	 * @var string
	 */
	private const HANDLE_PREFIX = 'grant-portal-';

	/**
	 * Absolute path to the build folder, with trailing slash.
	 *
	 * @var string
	 */
	private readonly string $build_dir;

	/**
	 * URL of the build folder, with trailing slash.
	 *
	 * @var string
	 */
	private readonly string $build_url;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->build_dir = GRANT_PORTAL_DIR . 'build/';
		$this->build_url = GRANT_PORTAL_URL . 'build/';
	}

	/**
	 * Enqueues build/js/{name}.js.
	 *
	 * @param string   $name         File name without extension, e.g. "program-details".
	 * @param string[] $dependencies Extra script handles, added to the generated ones.
	 * @param bool     $in_footer    Load in the footer instead of the head.
	 * @return bool False if the file has not been built.
	 */
	public function enqueue_script( string $name, array $dependencies = array(), bool $in_footer = true ): bool {
		$file = 'js/' . $name . '.js';

		if ( ! is_readable( $this->build_dir . $file ) ) {
			return false;
		}

		$asset  = $this->get_asset_data( 'js/' . $name );
		$handle = $this->get_handle( $name );

		wp_enqueue_script(
			$handle,
			$this->build_url . $file,
			array_merge( $asset['dependencies'], $dependencies ),
			$asset['version'],
			$in_footer
		);

		// Load translations for __() calls in the script.
		if ( in_array( 'wp-i18n', $asset['dependencies'], true ) ) {
			wp_set_script_translations( $handle, 'grant-portal', GRANT_PORTAL_DIR . 'languages' );
		}

		return true;
	}

	/**
	 * Registers build/css/{name}.css without loading it yet.
	 *
	 * Use this when WordPress decides when to load the file, e.g. for
	 * block styles (pass get_handle( $name ) as their style_handle).
	 *
	 * @param string   $name         File name without extension, e.g. "block-styles".
	 * @param string[] $dependencies Style handles that must load first.
	 * @return bool False if the file has not been built.
	 */
	public function register_style( string $name, array $dependencies = array() ): bool {
		$file = 'css/' . $name . '.css';

		if ( ! is_readable( $this->build_dir . $file ) ) {
			return false;
		}

		$asset  = $this->get_asset_data( 'css/' . $name );
		$handle = $this->get_handle( $name );

		wp_register_style(
			$handle,
			$this->build_url . $file,
			$dependencies,
			$asset['version']
		);

		// On RTL sites, WordPress swaps in build/css/{name}-rtl.css.
		wp_style_add_data( $handle, 'rtl', 'replace' );

		return true;
	}

	/**
	 * Registers and loads build/css/{name}.css, and its RTL version on RTL sites.
	 *
	 * @param string   $name         File name without extension, e.g. "admin".
	 * @param string[] $dependencies Style handles that must load first.
	 * @return bool False if the file has not been built.
	 */
	public function enqueue_style( string $name, array $dependencies = array() ): bool {
		if ( ! $this->register_style( $name, $dependencies ) ) {
			return false;
		}

		wp_enqueue_style( $this->get_handle( $name ) );

		return true;
	}

	/**
	 * Absolute path to build/css/{name}.css.
	 *
	 * WordPress uses it to print small stylesheets inline instead of
	 * as a separate file (fewer requests).
	 *
	 * @param string $name File name without extension, e.g. "block-styles".
	 * @return string
	 */
	public function get_style_path( string $name ): string {
		return $this->build_dir . 'css/' . $name . '.css';
	}

	/**
	 * Handle used to register a file, e.g. "grant-portal-program-details".
	 *
	 * @param string $name File name without extension.
	 * @return string
	 */
	public function get_handle( string $name ): string {
		return self::HANDLE_PREFIX . $name;
	}

	/**
	 * Reads build/{path}.asset.php.
	 *
	 * Falls back to no dependencies and the plugin version
	 * when the asset file is missing.
	 *
	 * @param string $path Path inside build/ without extension, e.g. "js/program-details".
	 * @return array{dependencies: string[], version: string}
	 */
	private function get_asset_data( string $path ): array {
		$asset_file = $this->build_dir . $path . '.asset.php';

		if ( is_readable( $asset_file ) ) {
			$asset = require $asset_file;

			return array(
				'dependencies' => $asset['dependencies'] ?? array(),
				'version'      => (string) ( $asset['version'] ?? GRANT_PORTAL_VERSION ),
			);
		}

		return array(
			'dependencies' => array(),
			'version'      => GRANT_PORTAL_VERSION,
		);
	}
}
