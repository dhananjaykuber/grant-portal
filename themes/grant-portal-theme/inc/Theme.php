<?php
/**
 * Main theme class.
 *
 * @package GrantPortalTheme
 */

declare( strict_types = 1 );

namespace GrantPortalTheme;

/**
 * Hooks the theme into WordPress.
 */
final class Theme {

	/**
	 * Loads built styles.
	 *
	 * @var Assets
	 */
	private readonly Assets $assets;

	/**
	 * Constructor.
	 *
	 * @param Assets $assets Loads built styles.
	 */
	public function __construct( Assets $assets ) {
		$this->assets = $assets;
	}

	/**
	 * Registers all hooks.
	 *
	 * @return void
	 */
	public function boot(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'after_setup_theme', array( $this, 'add_editor_styles' ) );
	}

	/**
	 * Loads the theme stylesheet on the front end.
	 *
	 * @return void
	 */
	public function enqueue_styles(): void {
		$this->assets->enqueue_style( 'style' );
	}

	/**
	 * Loads the same stylesheet inside the block editor,
	 * so the editor looks like the front end.
	 *
	 * @return void
	 */
	public function add_editor_styles(): void {
		add_editor_style( 'build/css/style.css' );
	}
}
