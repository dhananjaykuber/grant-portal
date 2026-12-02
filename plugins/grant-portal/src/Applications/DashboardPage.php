<?php
/**
 * The applicant dashboard page.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Applications;

use GrantPortal\Users\AccountLinks;

/**
 * Knows the dashboard's URL (/dashboard/), and sends visitors who are
 * not logged in to the login page first, then back.
 */
final class DashboardPage {

	/**
	 * Path of the page that holds the Applicant Dashboard block.
	 *
	 * @var string
	 */
	public const PATH = '/dashboard/';

	/**
	 * The block that shows the dashboard.
	 *
	 * @var string
	 */
	public const BLOCK_NAME = 'grant-portal/applicant-dashboard';

	/**
	 * Dashboard URL.
	 *
	 * @return string
	 */
	public static function url(): string {
		return home_url( self::PATH );
	}

	/**
	 * Hooks the login check in before the page loads.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'require_login' ) );
	}

	/**
	 * Sends logged-out visitors to log in, then back to the dashboard.
	 *
	 * @return void
	 */
	public function require_login(): void {
		if ( is_user_logged_in() || ! is_singular() || ! has_block( self::BLOCK_NAME, get_queried_object_id() ) ) {
			return;
		}

		$back_to = (string) get_permalink( get_queried_object_id() );

		wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( $back_to ), home_url( AccountLinks::LOGIN_PATH ) ) );
		exit;
	}
}
