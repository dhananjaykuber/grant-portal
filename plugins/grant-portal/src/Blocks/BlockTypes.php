<?php
/**
 * Registers the plugin's blocks.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Blocks;

/**
 * Registers every block built to build/blocks/{name}/.
 *
 * A new block only needs a blocks/{name}/ folder with a block.json:
 * `npm run build` builds it, and this class registers it automatically.
 */
final class BlockTypes {

	/**
	 * Hooks the block registration into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Registers each built block from its block.json.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		$block_files = glob( GRANT_PORTAL_DIR . 'build/blocks/*/block.json' );

		foreach ( false === $block_files ? array() : $block_files as $block_file ) {
			register_block_type( dirname( $block_file ) );
		}
	}
}
