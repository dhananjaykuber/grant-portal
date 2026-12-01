<?php
/**
 * Login service.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Users;

use WP_Error;
use WP_User;

/**
 * Checks an email and password and logs the user in.
 *
 * Knows nothing about forms or requests: it takes the values and
 * returns the logged-in user, or errors.
 */
final class Login {

	/**
	 * Error code for a wrong email or password.
	 *
	 * @var string
	 */
	public const WRONG_CREDENTIALS = 'credentials';

	/**
	 * Logs the user in and sets the login cookie.
	 *
	 * Never says whether the email exists: a wrong email and a wrong
	 * password give the same message, so attackers cannot find out
	 * which emails have accounts.
	 *
	 * @param string $email    Email address (WordPress also accepts a username).
	 * @param string $password Password, exactly as typed.
	 * @param bool   $remember Keep the user logged in for 14 days instead of 2.
	 * @return WP_User|WP_Error The user, errors keyed by field for empty
	 *                          fields, or the WRONG_CREDENTIALS error.
	 */
	public function log_in( string $email, string $password, bool $remember ): WP_User|WP_Error {
		$errors = new WP_Error();

		if ( '' === trim( $email ) ) {
			$errors->add( 'email', __( 'Please enter your email address.', 'grant-portal' ) );
		}

		if ( '' === $password ) {
			$errors->add( 'password', __( 'Please enter your password.', 'grant-portal' ) );
		}

		if ( $errors->has_errors() ) {
			return $errors;
		}

		$user = wp_signon(
			array(
				'user_login'    => trim( $email ),
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			return new WP_Error( self::WRONG_CREDENTIALS, __( 'Incorrect email or password.', 'grant-portal' ) );
		}

		return $user;
	}
}
