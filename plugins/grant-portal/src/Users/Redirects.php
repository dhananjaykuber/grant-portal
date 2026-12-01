<?php
/**
 * Where users are sent after logging in.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Users;

use GrantPortal\PostTypes\Program;

/**
 * One place that decides where a logged-in user goes: after registering,
 * after logging in, or when opening a guest-only page (register, log in).
 */
final class Redirects {

	/**
	 * URL for a user who has just logged in, or is already logged in.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public function after_login( int $user_id ): string {
		/**
		 * Where users go once they are logged in.
		 *
		 * @param string $url     Redirect URL. Default: the programs list.
		 * @param int    $user_id User ID.
		 */
		return (string) apply_filters( 'grant_portal_login_redirect', get_post_type_archive_link( Program::POST_TYPE ), $user_id );
	}
}
