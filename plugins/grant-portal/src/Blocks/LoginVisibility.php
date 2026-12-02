<?php
/**
 * Show blocks only to logged-in or logged-out visitors.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Blocks;

/**
 * Any block can be shown to only one audience by adding a CSS class
 * (block settings → Advanced → Additional CSS class(es)):
 *
 * - The gp-show-logged-out class: only visitors who are not logged in.
 * - The gp-show-logged-in class:  only people who are logged in.
 *
 * The block is removed on the server before the page is sent, so the
 * other audience never receives it (not just hidden with CSS).
 *
 * Example, the home page's closing card: "Ready to apply? Create a free
 * account…" for visitors, "Welcome back…" for logged-in users.
 */
final class LoginVisibility {

	/**
	 * Class for blocks only logged-out visitors see.
	 *
	 * @var string
	 */
	public const LOGGED_OUT = 'gp-show-logged-out';

	/**
	 * Class for blocks only logged-in users see.
	 *
	 * @var string
	 */
	public const LOGGED_IN = 'gp-show-logged-in';

	/**
	 * Hooks into block rendering.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'render_block', array( $this, 'filter' ), 10, 2 );
	}

	/**
	 * Removes the block if it is meant for the other audience.
	 *
	 * @param string               $html  Rendered block.
	 * @param array<string, mixed> $block Parsed block.
	 * @return string
	 */
	public function filter( string $html, array $block ): string {
		$classes = (string) ( $block['attrs']['className'] ?? '' );

		if ( '' === $classes || ! str_contains( $classes, 'gp-show-logged-' ) ) {
			return $html;
		}

		$classes   = preg_split( '/\s+/', $classes );
		$logged_in = is_user_logged_in();

		if ( $logged_in && in_array( self::LOGGED_OUT, $classes, true ) ) {
			return '';
		}

		if ( ! $logged_in && in_array( self::LOGGED_IN, $classes, true ) ) {
			return '';
		}

		return $html;
	}
}
