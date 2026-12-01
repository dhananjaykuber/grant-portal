<?php
/**
 * Pages only for visitors who are not logged in.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Users;

/**
 * Sends logged-in users away from pages that only make sense for guests,
 * like the registration page, before the page starts loading.
 *
 * A page counts as guest-only when it contains one of the given blocks,
 * so it works whatever the page is called or wherever the block is placed.
 */
final class GuestOnlyPages {

	/**
	 * Decides where logged-in users go.
	 *
	 * @var Redirects
	 */
	private readonly Redirects $redirects;

	/**
	 * Blocks that make a page guest-only, e.g. "grant-portal/registration-form".
	 *
	 * @var string[]
	 */
	private readonly array $block_names;

	/**
	 * Constructor.
	 *
	 * @param Redirects $redirects   Decides where logged-in users go.
	 * @param string[]  $block_names Blocks that make a page guest-only.
	 */
	public function __construct( Redirects $redirects, array $block_names ) {
		$this->redirects   = $redirects;
		$this->block_names = $block_names;
	}

	/**
	 * Hooks the check in before the page is rendered.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'redirect_logged_in_users' ) );
	}

	/**
	 * Redirects logged-in users away from guest-only pages.
	 *
	 * @return void
	 */
	public function redirect_logged_in_users(): void {
		if ( ! is_user_logged_in() || ! is_singular() ) {
			return;
		}

		foreach ( $this->block_names as $block_name ) {
			if ( has_block( $block_name, get_queried_object_id() ) ) {
				wp_safe_redirect( $this->redirects->after_login( get_current_user_id() ) );
				exit;
			}
		}
	}
}
