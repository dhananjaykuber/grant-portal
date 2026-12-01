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
	 * Tells staff and applicants apart.
	 *
	 * @var UserTypes
	 */
	private readonly UserTypes $user_types;

	/**
	 * Constructor.
	 *
	 * @param UserTypes $user_types Tells staff and applicants apart.
	 */
	public function __construct( UserTypes $user_types ) {
		$this->user_types = $user_types;
	}

	/**
	 * URL for a user who has just logged in, or is already logged in.
	 *
	 * @param int    $user_id   User ID.
	 * @param string $requested Page the user wanted before logging in, if any.
	 * @return string
	 */
	public function after_login( int $user_id, string $requested = '' ): string {
		$default = $this->user_types->is_staff( $user_id )
			? admin_url()
			: $this->applicant_home();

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
	 * The applicant's starting page: the programs list (later: their dashboard).
	 *
	 * @return string
	 */
	public function applicant_home(): string {
		return (string) get_post_type_archive_link( Program::POST_TYPE );
	}
}
