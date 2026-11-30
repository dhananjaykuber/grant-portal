<?php
/**
 * "Program details" panel in the block editor.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Editor;

use GrantPortal\Core\Assets;
use GrantPortal\PostTypes\Program;

/**
 * Loads the React panel (built from assets/js/program-details.js)
 * when a program is being edited.
 */
final class ProgramDetailsPanel {

	/**
	 * Loads built scripts and styles.
	 *
	 * @var Assets
	 */
	private readonly Assets $assets;

	/**
	 * Constructor.
	 *
	 * @param Assets $assets Loads built scripts and styles.
	 */
	public function __construct( Assets $assets ) {
		$this->assets = $assets;
	}

	/**
	 * Hooks the script loading into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueues the panel script on the program editor only.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$screen = get_current_screen();

		if ( null === $screen || Program::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$this->assets->enqueue_script( 'program-details' );
	}
}
