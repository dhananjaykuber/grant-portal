<?php
/**
 * Block style variations.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Blocks;

use GrantPortal\Core\Assets;

/**
 * Adds reusable style variations to core blocks.
 *
 * They show up in the editor's "Styles" panel for the block, and add
 * an "is-style-{name}" class. The CSS (assets/scss/block-styles.scss)
 * uses the active theme's colour variables, with fallbacks, so the
 * styles work with any theme.
 *
 *     Button → Primary    (filled)   class: is-style-primary
 *     Button → Secondary  (outline)  class: is-style-secondary
 */
final class BlockStyles {

	/**
	 * Stylesheet name: build/css/block-styles.css.
	 *
	 * @var string
	 */
	private const STYLESHEET = 'block-styles';

	/**
	 * Registers the stylesheet.
	 *
	 * @var Assets
	 */
	private readonly Assets $assets;

	/**
	 * Constructor.
	 *
	 * @param Assets $assets Registers the stylesheet.
	 */
	public function __construct( Assets $assets ) {
		$this->assets = $assets;
	}

	/**
	 * Hooks the style registration into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_styles' ) );
	}

	/**
	 * Registers the stylesheet and every block style.
	 *
	 * @return void
	 */
	public function register_styles(): void {
		if ( ! $this->assets->register_style( self::STYLESHEET ) ) {
			return;
		}

		$style_handle = $this->assets->get_handle( self::STYLESHEET );

		foreach ( $this->get_styles() as $block_name => $styles ) {
			foreach ( $styles as $name => $label ) {
				register_block_style(
					$block_name,
					array(
						'name'         => $name,
						'label'        => $label,
						// Loads the CSS in the block editor.
						'style_handle' => $style_handle,
					)
				);
			}

			/*
			 * Loads the CSS on the front end, only on pages where this block
			 * is used. (style_handle alone misses blocks in block theme
			 * templates: they render before WordPress adds its hook.)
			 */
			wp_enqueue_block_style(
				$block_name,
				array(
					'handle' => $style_handle,
					'path'   => $this->assets->get_style_path( self::STYLESHEET ),
				)
			);
		}
	}

	/**
	 * Every block style, grouped by block name.
	 *
	 * @return array<string, array<string, string>> Block name => ( style name => label ).
	 */
	private function get_styles(): array {
		return array(
			'core/button' => array(
				'primary'   => __( 'Primary', 'grant-portal' ),
				'secondary' => __( 'Secondary', 'grant-portal' ),
			),
		);
	}
}
