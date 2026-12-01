<?php
/**
 * The page with the application form.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Applications;

use GrantPortal\Users\AccountLinks;

/**
 * Knows the application form's URL (/apply/?program=38), and sends
 * visitors who are not logged in to the login page first, then back.
 */
final class ApplyPage {

	/**
	 * Path of the page that holds the Application Form block.
	 *
	 * @var string
	 */
	public const PATH = '/apply/';

	/**
	 * URL parameter with the program ID.
	 *
	 * @var string
	 */
	public const PROGRAM_ARG = 'program';

	/**
	 * The block that shows the application form.
	 *
	 * @var string
	 */
	public const BLOCK_NAME = 'grant-portal/application-form';

	/**
	 * Application form URL for a program, e.g. /apply/?program=38.
	 *
	 * @param int $program_id Program ID.
	 * @return string
	 */
	public static function url_for( int $program_id ): string {
		return add_query_arg( self::PROGRAM_ARG, $program_id, home_url( self::PATH ) );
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
	 * Sends logged-out visitors to log in, then back to this form.
	 *
	 * @return void
	 */
	public function require_login(): void {
		if ( is_user_logged_in() || ! is_singular() || ! has_block( self::BLOCK_NAME, get_queried_object_id() ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: only builds the URL to come back to.
		$program_id = isset( $_GET[ self::PROGRAM_ARG ] ) ? absint( $_GET[ self::PROGRAM_ARG ] ) : 0;
		$back_to    = add_query_arg( self::PROGRAM_ARG, $program_id, (string) get_permalink( get_queried_object_id() ) );

		wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( $back_to ), home_url( AccountLinks::LOGIN_PATH ) ) );
		exit;
	}
}
