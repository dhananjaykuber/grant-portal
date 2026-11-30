<?php
/**
 * Main plugin class.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal;

use GrantPortal\Contracts\Registrable;

/**
 * Entry point that wires the plugin's features into WordPress.
 */
final class Plugin {

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Absolute path to the main plugin file.
	 *
	 * @var string
	 */
	private readonly string $file;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	private readonly string $version;

	/**
	 * Constructor.
	 *
	 * @param string $file    Absolute path to the main plugin file.
	 * @param string $version Plugin version.
	 */
	public function __construct( string $file, string $version ) {
		$this->file    = $file;
		$this->version = $version;
	}

	/**
	 * Registers all hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ) );

		foreach ( $this->get_features() as $feature ) {
			$feature->register();
		}

		/**
		 * Fires after Grant Portal has booted.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'grant_portal_loaded', $this );
	}

	/**
	 * The plugin's features. Each one hooks itself into WordPress.
	 *
	 * To add a feature, create a class that implements Registrable
	 * and add it to this list, for example:
	 *
	 *     new PostTypes\Program(),
	 *
	 * @return Registrable[]
	 */
	private function get_features(): array {
		return array();
	}

	/**
	 * Loads translations.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'grant-portal', false, dirname( plugin_basename( $this->file ) ) . '/languages' );
	}

	/**
	 * Absolute path to the main plugin file.
	 *
	 * @return string
	 */
	public function file(): string {
		return $this->file;
	}

	/**
	 * Plugin version.
	 *
	 * @return string
	 */
	public function version(): string {
		return $this->version;
	}
}
