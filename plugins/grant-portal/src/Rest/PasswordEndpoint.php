<?php
/**
 * Password reset REST API endpoints.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Rest;

use GrantPortal\Security\Recaptcha;
use GrantPortal\Users\PasswordReset;
use GrantPortal\Users\Redirects;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The API behind the "Forgot password?" pages (forms send in the background):
 *
 *     POST /grant-portal/v1/password/forgot  { email, _wpnonce, captcha }
 *          → 200 { message }   (always the same, whether or not the account exists)
 *     POST /grant-portal/v1/password/reset   { login, key, password, _wpnonce }
 *          → 200 { redirect }  (logged in; where to go next)
 *
 * Rules live in Users\PasswordReset; this class only translates HTTP.
 */
final class PasswordEndpoint {

	/**
	 * Route for asking for a link.
	 *
	 * @var string
	 */
	public const FORGOT_ROUTE = '/password/forgot';

	/**
	 * Route for setting the new password.
	 *
	 * @var string
	 */
	public const RESET_ROUTE = '/password/reset';

	/**
	 * Nonce action for both forms.
	 *
	 * @var string
	 */
	public const NONCE_ACTION = 'grant_portal_password';

	/**
	 * Password reset rules.
	 *
	 * @var PasswordReset
	 */
	private readonly PasswordReset $passwords;

	/**
	 * Where users go after logging in.
	 *
	 * @var Redirects
	 */
	private readonly Redirects $redirects;

	/**
	 * The invisible CAPTCHA check.
	 *
	 * @var Recaptcha
	 */
	private readonly Recaptcha $recaptcha;

	/**
	 * Constructor.
	 *
	 * @param PasswordReset $passwords Password reset rules.
	 * @param Redirects     $redirects Where users go after logging in.
	 * @param Recaptcha     $recaptcha The invisible CAPTCHA check.
	 */
	public function __construct( PasswordReset $passwords, Redirects $redirects, Recaptcha $recaptcha ) {
		$this->passwords = $passwords;
		$this->redirects = $redirects;
		$this->recaptcha = $recaptcha;
	}

	/**
	 * Hooks the routes into the REST API.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$string_field = array(
			'type'    => 'string',
			'default' => '',
		);

		register_rest_route(
			RegistrationEndpoint::NAMESPACE,
			self::FORGOT_ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'forgot' ),
				'permission_callback' => array( $this, 'logged_out' ),
				'args'                => array(
					'email'          => $string_field,
					'_wpnonce'       => $string_field,
					Recaptcha::FIELD => $string_field,
				),
			)
		);

		register_rest_route(
			RegistrationEndpoint::NAMESPACE,
			self::RESET_ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reset' ),
				'permission_callback' => array( $this, 'logged_out' ),
				'args'                => array(
					'login'    => $string_field,
					'key'      => $string_field,
					'password' => $string_field,
					'_wpnonce' => $string_field,
				),
			)
		);
	}

	/**
	 * Only for visitors who are not logged in (like the login form).
	 *
	 * @return true|WP_Error
	 */
	public function logged_out(): bool|WP_Error {
		if ( is_user_logged_in() ) {
			return new WP_Error(
				'grant_portal_logged_in',
				__( 'You are already logged in.', 'grant-portal' ),
				array(
					'status'   => 403,
					'redirect' => $this->redirects->after_login( get_current_user_id() ),
				)
			);
		}

		return true;
	}

	/**
	 * Sends a reset link (if the account exists).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function forgot( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$checked = $this->check_nonce( $request );

		if ( is_wp_error( $checked ) ) {
			return $checked;
		}

		// Invisible CAPTCHA (when keys are set): stops bots sending emails through us.
		$human = $this->recaptcha->verify( (string) $request->get_param( Recaptcha::FIELD ) );

		if ( is_wp_error( $human ) ) {
			return $human;
		}

		$error = $this->passwords->request( (string) $request->get_param( 'email' ) );

		if ( null !== $error ) {
			return $this->field_errors( $error );
		}

		return new WP_REST_Response(
			array(
				'message' => __( 'If an account exists for that email, we have sent a link to reset your password. Please check your inbox (and spam folder).', 'grant-portal' ),
			),
			200
		);
	}

	/**
	 * Sets the new password and logs the user in.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reset( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$checked = $this->check_nonce( $request );

		if ( is_wp_error( $checked ) ) {
			return $checked;
		}

		$user = $this->passwords->reset(
			sanitize_user( (string) $request->get_param( 'login' ) ),
			preg_replace( '/[^a-zA-Z0-9]/', '', (string) $request->get_param( 'key' ) ),
			(string) $request->get_param( 'password' )
		);

		if ( is_wp_error( $user ) ) {
			if ( 'link' === $user->get_error_code() ) {
				return new WP_Error( 'grant_portal_link', $user->get_error_message(), array( 'status' => 400 ) );
			}

			return $this->field_errors( $user );
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, false, is_ssl() );

		return new WP_REST_Response( array( 'redirect' => $this->redirects->after_login( $user->ID ) ), 200 );
	}

	/**
	 * Proves the request came from our form, not a form on another site.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	private function check_nonce( WP_REST_Request $request ): bool|WP_Error {
		if ( wp_verify_nonce( (string) $request->get_param( '_wpnonce' ), self::NONCE_ACTION ) ) {
			return true;
		}

		return new WP_Error(
			'grant_portal_expired',
			__( 'Your session expired. Please reload the page and try again.', 'grant-portal' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Field errors (error code = field name), for the form to show.
	 *
	 * @param WP_Error $errors Errors.
	 * @return WP_Error
	 */
	private function field_errors( WP_Error $errors ): WP_Error {
		$by_field = array();

		foreach ( $errors->get_error_codes() as $field ) {
			$by_field[ (string) $field ] = $errors->get_error_message( $field );
		}

		return new WP_Error(
			'grant_portal_invalid',
			__( 'Please fix the highlighted fields below.', 'grant-portal' ),
			array(
				'status' => 422,
				'errors' => $by_field,
			)
		);
	}
}
