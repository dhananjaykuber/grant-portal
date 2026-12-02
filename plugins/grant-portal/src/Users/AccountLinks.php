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
 *                      Logged out           Logged in
 *     Button  → /login/   [Log in]           [My applications] (staff: [Dashboard])
 *     Link    → /login/   Log in             Log out
 *     Any     → /register/ Create an account  My applications  (staff: Dashboard)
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
	 * Tells staff and applicants apart.
	 *
	 * @var UserTypes
	 */
	private readonly UserTypes $user_types;

	/**
	 * Knows the applicant's dashboard.
	 *
	 * @var Redirects
	 */
	private readonly Redirects $redirects;

	/**
	 * Constructor.
	 *
	 * @param UserTypes $user_types Tells staff and applicants apart.
	 * @param Redirects $redirects  Knows the applicant's dashboard.
	 */
	public function __construct( UserTypes $user_types, Redirects $redirects ) {
		$this->user_types = $user_types;
		$this->redirects  = $redirects;
	}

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
		if ( ! is_user_logged_in() ) {
			return $html;
		}

		$path = $this->get_link_path( $html );

		if ( $this->is_path( $path, self::LOGIN_PATH ) || $this->is_path( $path, self::REGISTER_PATH ) ) {
			return $this->relink( $html, '#(<a\b[^>]*>).*?(</a>)#s', $this->account_url(), $this->account_label() );
		}

		return $html;
	}

	/**
	 * Updates a Navigation Link block, e.g. the footer's "Log in" link.
	 *
	 * @param string $html Rendered block.
	 * @return string
	 */
	public function update_navigation_link( string $html ): string {
		if ( ! is_user_logged_in() ) {
			return $html;
		}

		$path  = $this->get_link_path( $html );
		$label = '#(<span class="wp-block-navigation-item__label">).*?(</span>)#s';

		if ( $this->is_path( $path, self::LOGIN_PATH ) ) {
			return $this->relink( $html, $label, wp_logout_url( home_url( '/' ) ), __( 'Log out', 'grant-portal' ) );
		}

		if ( $this->is_path( $path, self::REGISTER_PATH ) ) {
			return $this->relink( $html, $label, $this->account_url(), $this->account_label() );
		}

		return $html;
	}

	/**
	 * Where the logged-in user's account lives: dashboard, or wp-admin for staff.
	 *
	 * @return string
	 */
	private function account_url(): string {
		return $this->user_types->is_staff( get_current_user_id() ) ? admin_url() : $this->redirects->applicant_home();
	}

	/**
	 * Name of the logged-in user's account link.
	 *
	 * @return string
	 */
	private function account_label(): string {
		return $this->user_types->is_staff( get_current_user_id() )
			? __( 'Dashboard', 'grant-portal' )
			: __( 'My applications', 'grant-portal' );
	}

	/**
	 * Points the block's first link to a new URL with a new label.
	 *
	 * @param string $html          Rendered block.
	 * @param string $label_pattern Regex matching the link text, with the
	 *                              opening and closing tags in groups 1 and 2.
	 * @param string $url           New link URL.
	 * @param string $label         New link text.
	 * @return string
	 */
	private function relink( string $html, string $label_pattern, string $url, string $label ): string {
		$tags = new WP_HTML_Tag_Processor( $html );

		if ( $tags->next_tag( 'a' ) ) {
			$tags->set_attribute( 'href', $url );
			$html = $tags->get_updated_html();
		}

		return (string) preg_replace( $label_pattern, '$1' . esc_html( $label ) . '$2', $html, 1 );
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
