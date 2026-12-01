<?php
/**
 * Kinds of users.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Users;

/**
 * Answers "what kind of user is this?" in one place.
 *
 * Staff work in wp-admin (reviewers, program managers, admins, editors).
 * Everyone else (applicants) uses only the front end of the site.
 */
final class UserTypes {

	/**
	 * Whether the user is staff: can review applications or edit content.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function is_staff( int $user_id ): bool {
		return user_can( $user_id, Roles::CAP_REVIEW ) || user_can( $user_id, 'edit_posts' );
	}
}
