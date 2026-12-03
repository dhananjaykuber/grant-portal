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
	 * Page-specific stylesheets (build/css/{name}.css) and where they load.
	 * Program slugs come from the Grant Portal plugin (gp_program, gp_focus_area,
	 * gp_program_type); the theme's templates use the same names.
	 *
	 * @return array<string, callable(): bool> Stylesheet name => "needed on this page?".
	 */
	private function page_styles(): array {
		return array(
			'home'    => static fn(): bool => is_front_page(),
			'program' => static fn(): bool => is_singular( 'gp_program' )
				|| is_post_type_archive( 'gp_program' )
				|| is_tax( array( 'gp_focus_area', 'gp_program_type' ) ),
			'news'    => static fn(): bool => ( is_home() && ! is_front_page() )
				|| is_singular( 'post' )
				|| is_category()
				|| is_tag()
				|| is_date()
				|| is_author()
				|| is_search()
				|| is_404(),
		);
	}

	/**
	 * Loads the shared stylesheet on every page, and each page-specific one
	 * only where it is needed, so pages don't download styles they don't use.
	 *
	 * @return void
	 */
	public function enqueue_styles(): void {
		$this->assets->enqueue_style( 'style' );

		foreach ( $this->page_styles() as $name => $needed ) {
			if ( $needed() ) {
				$this->assets->enqueue_style( $name, array( Assets::HANDLE_PREFIX . 'style' ) );
			}
		}
	}

	/**
	 * Loads every stylesheet inside the block editor, so any template
	 * looks the same in the editor as on the front end.
	 *
	 * @return void
	 */
	public function add_editor_styles(): void {
		add_editor_style( 'build/css/style.css' );

		foreach ( array_keys( $this->page_styles() ) as $name ) {
			add_editor_style( 'build/css/' . $name . '.css' );
		}
	}
}
