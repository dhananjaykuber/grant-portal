<?php
/**
 * Login REST API endpoint.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Rest;

use GrantPortal\Users\Login;
use GrantPortal\Security\Recaptcha;
use GrantPortal\Users\Redirects;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * POST /wp-json/grant-portal/v1/login
 *
 * Called in the background by the Login Form block (view.js),
 * so the page never reloads.
 *
 *     Success:      200 { "redirect": "https://…/programs/" }   (and logged in)
 *     Empty fields: 422 { "data": { "errors": { "email": "…" } } }
 *     Wrong login:  401 { "message": "Incorrect email or password." }
 */
final class LoginEndpoint {

	/**
	 * Route, after the namespace (shared with RegistrationEndpoint).
	 *
	 * @var string
	 */
	public const ROUTE = '/login';

	/**
	 * Nonce action. The form prints a matching nonce field.
	 *
	 * @var string
	 */
	public const NONCE_ACTION = 'grant_portal_login';

	/**
	 * Logs users in.
	 *
	 * @var Login
	 */
	private readonly Login $login;

	/**
	 * Decides where users go after logging in.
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
	 * @param Login     $login     Logs users in.
	 * @param Redirects $redirects Decides where users go after logging in.
	 * @param Recaptcha $recaptcha    The invisible CAPTCHA check.
	 */
	public function __construct( Login $login, Redirects $redirects, Recaptcha $recaptcha ) {
		$this->login     = $login;
		$this->redirects = $redirects;
		$this->recaptcha = $recaptcha;
	}

	/**
	 * Hooks the route registration into the REST API.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_route(): void {
		$string_field = array(
			'type'    => 'string',
			'default' => '',
		);

		register_rest_route(
			RegistrationEndpoint::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'can_log_in' ),
				'args'                => array(
					'email'          => $string_field,
					'password'       => $string_field,
					'remember'       => $string_field,
					'redirect_to'    => $string_field,
					Recaptcha::FIELD => $string_field,
					'_wpnonce'       => $string_field,
				),
			)
		);
	}

	/**
	 * Only visitors who are not logged in can log in.
	 *
	 * @return true|WP_Error
	 */
	public function can_log_in(): bool|WP_Error {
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
	 * Logs the user in and says where to go next.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		// Proves the request came from our form, not a form on another site.
		if ( ! wp_verify_nonce( (string) $request->get_param( '_wpnonce' ), self::NONCE_ACTION ) ) {
			return new WP_Error(
				'grant_portal_expired',
				__( 'Your session expired. Please reload the page and try again.', 'grant-portal' ),
				array( 'status' => 403 )
			);
		}

		// Invisible CAPTCHA (when keys are set): a person, not a bot guessing passwords.
		$human = $this->recaptcha->verify( (string) $request->get_param( Recaptcha::FIELD ) );

		if ( is_wp_error( $human ) ) {
			return $human;
		}

		$user = $this->login->log_in(
			sanitize_text_field( (string) $request->get_param( 'email' ) ),
			(string) $request->get_param( 'password' ),
			'' !== (string) $request->get_param( 'remember' )
		);

		if ( is_wp_error( $user ) ) {
			return $this->error_response( $user );
		}

		return new WP_REST_Response(
			array( 'redirect' => $this->redirects->after_login( $user->ID, esc_url_raw( (string) $request->get_param( 'redirect_to' ) ) ) ),
			200
		);
	}

	/**
	 * Turns the service's errors into a response: 401 for a wrong
	 * email or password, 422 with a message per field for empty fields.
	 *
	 * @param WP_Error $errors Errors from Login.
	 * @return WP_Error
	 */
	private function error_response( WP_Error $errors ): WP_Error {
		if ( $errors->get_error_message( Login::WRONG_CREDENTIALS ) ) {
			return new WP_Error(
				'grant_portal_credentials',
				$errors->get_error_message( Login::WRONG_CREDENTIALS ),
				array( 'status' => 401 )
			);
		}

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
