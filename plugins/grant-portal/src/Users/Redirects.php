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
 *
 * - Staff (reviewers, program managers, admins) go to wp-admin.
 * - Applicants go to the programs list (later: their dashboard).
 * - A page the user asked for (e.g. "log in to apply" on a program) wins,
 *   as long as it is on this site.
 */
final class Redirects {

	/**
	 * URL for a user who has just logged in, or is already logged in.
	 *
	 * @param int    $user_id   User ID.
	 * @param string $requested Page the user wanted before logging in, if any.
	 * @return string
	 */
	public function after_login( int $user_id, string $requested = '' ): string {
		$default = $this->is_staff( $user_id )
			? admin_url()
			: (string) get_post_type_archive_link( Program::POST_TYPE );

		// Only allow pages on this site, never other websites.
		$url = '' === $requested ? $default : wp_validate_redirect( $requested, $default );

		/**
		 * Where users go once they are logged in.
		 *
		 * @param string $url     Redirect URL.
		 * @param int    $user_id User ID.
		 */
		return (string) apply_filters( 'grant_portal_login_redirect', $url, $user_id );
	}

	/**
	 * Whether the user works in wp-admin: reviewers, program managers, admins.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private function is_staff( int $user_id ): bool {
		return user_can( $user_id, Roles::CAP_REVIEW ) || user_can( $user_id, 'edit_posts' );
	}
}
