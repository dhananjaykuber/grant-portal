<?php
/**
 * Applicant registration service.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Users;

use WP_Error;

/**
 * Checks registration data and creates the applicant's account.
 *
 * Knows nothing about forms, requests or redirects: it takes clean data
 * and returns either the new user's ID or the errors, field by field.
 */
final class Registration {

	/**
	 * User meta key for the applicant's organisation.
	 *
	 * @var string
	 */
	public const ORGANISATION_META = '_gp_organisation';

	/**
	 * Shortest password allowed.
	 *
	 * @var int
	 */
	public const MIN_PASSWORD_LENGTH = 8;

	/**
	 * Validates the data and creates an Applicant account.
	 *
	 * @param RegistrationData $data Cleaned form data.
	 * @return int|WP_Error New user ID, or errors keyed by field name
	 *                      (each error code is the field, e.g. "email").
	 */
	public function register( RegistrationData $data ): int|WP_Error {
		$errors = $this->validate( $data );

		if ( $errors->has_errors() ) {
			return $errors;
		}

		$user_id = wp_insert_user(
			array(
				// The email is also the username, so applicants only remember one thing.
				'user_login'   => $data->email(),
				'user_email'   => $data->email(),
				'user_pass'    => $data->password(),
				'first_name'   => $data->first_name(),
				'last_name'    => $data->last_name(),
				'display_name' => trim( $data->first_name() . ' ' . $data->last_name() ),
				'role'         => Roles::APPLICANT,
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return new WP_Error( 'form', __( 'We could not create your account. Please try again.', 'grant-portal' ) );
		}

		update_user_meta( $user_id, self::ORGANISATION_META, $data->organisation() );

		return $user_id;
	}

	/**
	 * Checks every field and collects all problems at once.
	 *
	 * @param RegistrationData $data Cleaned form data.
	 * @return WP_Error Empty when everything is valid.
	 */
	private function validate( RegistrationData $data ): WP_Error {
		$errors = new WP_Error();

		if ( '' === $data->first_name() ) {
			$errors->add( 'first_name', __( 'Please enter your first name.', 'grant-portal' ) );
		}

		if ( '' === $data->last_name() ) {
			$errors->add( 'last_name', __( 'Please enter your last name.', 'grant-portal' ) );
		}

		if ( '' === $data->organisation() ) {
			$errors->add( 'organisation', __( 'Please enter your organisation\'s name.', 'grant-portal' ) );
		}

		if ( ! is_email( $data->email() ) ) {
			$errors->add( 'email', __( 'Please enter a valid email address.', 'grant-portal' ) );
		} elseif ( email_exists( $data->email() ) || username_exists( $data->email() ) ) {
			$errors->add( 'email', __( 'An account with this email already exists. Please log in instead.', 'grant-portal' ) );
		}

		if ( strlen( $data->password() ) < self::MIN_PASSWORD_LENGTH ) {
			$errors->add(
				'password',
				sprintf(
					/* translators: %d: Minimum number of characters. */
					__( 'Your password must be at least %d characters long.', 'grant-portal' ),
					self::MIN_PASSWORD_LENGTH
				)
			);
		}

		return $errors;
	}
}
