<?php
/**
 * Keeps applicants on the front end.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Users;

/**
 * Applicants only use the front end of the site:
 * - no black WordPress admin bar at the top of the page,
 * - opening wp-admin sends them back to the site.
 *
 * Staff (see UserTypes) are not affected. Background requests that
 * the site itself makes through wp-admin keep working.
 */
final class AdminAccess {

	/**
	 * Tells staff and applicants apart.
	 *
	 * @var UserTypes
	 */
	private readonly UserTypes $user_types;

	/**
	 * Decides where applicants are sent.
	 *
	 * @var Redirects
	 */
	private readonly Redirects $redirects;

	/**
	 * Constructor.
	 *
	 * @param UserTypes $user_types Tells staff and applicants apart.
	 * @param Redirects $redirects  Decides where applicants are sent.
	 */
	public function __construct( UserTypes $user_types, Redirects $redirects ) {
		$this->user_types = $user_types;
		$this->redirects  = $redirects;
	}

	/**
	 * Hooks into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'show_admin_bar', array( $this, 'show_admin_bar' ) );

		/*
		 * "admin_menu" runs on every wp-admin page, before WordPress checks
		 * page access. ("admin_init" runs later: applicants would first see
		 * a "Sorry, you are not allowed" page on admin screens they cannot use.)
		 */
		add_action( 'admin_menu', array( $this, 'keep_applicants_out' ), 0 );
	}

	/**
	 * Hides the admin bar for applicants.
	 *
	 * @param bool $show Whether WordPress would show it.
	 * @return bool
	 */
	public function show_admin_bar( bool $show ): bool {
		if ( ! is_user_logged_in() ) {
			return $show;
		}

		return $show && $this->user_types->is_staff( get_current_user_id() );
	}

	/**
	 * Sends applicants who open wp-admin back to the site.
	 *
	 * @return void
	 */
	public function keep_applicants_out(): void {
		global $pagenow;

		// Background requests (AJAX, form handlers) also pass through wp-admin: let them work.
		if ( wp_doing_ajax() || 'admin-post.php' === $pagenow ) {
			return;
		}

		if ( ! is_user_logged_in() || $this->user_types->is_staff( get_current_user_id() ) ) {
			return;
		}

		wp_safe_redirect( $this->redirects->applicant_home() );
		exit;
	}
}
