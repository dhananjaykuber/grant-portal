<?php
/**
 * Account links that change when logged in.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Users;

use WP_HTML_Tag_Processor;

/**
 * Makes account links in Button and Navigation Link blocks match the
 * visitor's state, wherever they are (header, mobile menu, footer):
 *
 *     Logged out: [Log in]   Create an account
 *     Logged in:  [Log out]  (account links hidden)
 *
 * Links are recognised by where they point (/login/, /register/), so the
 * theme's templates stay simple and need no changes.
 */
final class AccountLinks {

	/**
	 * Path of the login page.
	 *
	 * @var string
	 */
	public const LOGIN_PATH = '/login/';

	/**
	 * Path of the registration page.
	 *
	 * @var string
	 */
	public const REGISTER_PATH = '/register/';

	/**
	 * Hooks into block rendering.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'render_block_core/button', array( $this, 'update_button' ) );
		add_filter( 'render_block_core/navigation-link', array( $this, 'update_navigation_link' ) );
	}

	/**
	 * Updates a Button block, e.g. the header's "Log in" button.
	 *
	 * @param string $html Rendered block.
	 * @return string
	 */
	public function update_button( string $html ): string {
		return $this->update( $html, '#(<a\b[^>]*>).*?(</a>)#s' );
	}

	/**
	 * Updates a Navigation Link block, e.g. the footer's "Log in" link.
	 *
	 * @param string $html Rendered block.
	 * @return string
	 */
	public function update_navigation_link( string $html ): string {
		return $this->update( $html, '#(<span class="wp-block-navigation-item__label">).*?(</span>)#s' );
	}

	/**
	 * For logged-in visitors: "Log in" becomes "Log out", "Create an account" is removed.
	 *
	 * @param string $html          Rendered block.
	 * @param string $label_pattern Regex matching the link text, with the
	 *                              opening and closing tags in groups 1 and 2.
	 * @return string
	 */
	private function update( string $html, string $label_pattern ): string {
		if ( ! is_user_logged_in() ) {
			return $html;
		}

		$path = $this->get_link_path( $html );

		if ( $this->is_path( $path, self::REGISTER_PATH ) ) {
			return '';
		}

		if ( ! $this->is_path( $path, self::LOGIN_PATH ) ) {
			return $html;
		}

		// Point the link to log out, then back to the home page.
		$tags = new WP_HTML_Tag_Processor( $html );

		if ( $tags->next_tag( 'a' ) ) {
			$tags->set_attribute( 'href', wp_logout_url( home_url( '/' ) ) );
			$html = $tags->get_updated_html();
		}

		return (string) preg_replace( $label_pattern, '$1' . esc_html__( 'Log out', 'grant-portal' ) . '$2', $html, 1 );
	}

	/**
	 * Path the block's first link points to, e.g. "/login/".
	 *
	 * @param string $html Rendered block.
	 * @return string
	 */
	private function get_link_path( string $html ): string {
		$tags = new WP_HTML_Tag_Processor( $html );

		if ( ! $tags->next_tag( 'a' ) ) {
			return '';
		}

		return (string) wp_parse_url( (string) $tags->get_attribute( 'href' ), PHP_URL_PATH );
	}

	/**
	 * Whether a link path is the given page path on this site.
	 *
	 * @param string $path      Link path, e.g. "/login/" or "/login".
	 * @param string $page_path Page path, e.g. self::LOGIN_PATH.
	 * @return bool
	 */
	private function is_path( string $path, string $page_path ): bool {
		if ( '' === $path ) {
			return false;
		}

		$site_path = (string) wp_parse_url( home_url( $page_path ), PHP_URL_PATH );

		return trailingslashit( $path ) === trailingslashit( $site_path );
	}
}
