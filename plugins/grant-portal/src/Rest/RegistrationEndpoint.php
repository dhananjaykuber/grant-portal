<?php
/**
 * Registration REST API endpoint.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Rest;

use GrantPortal\Security\Recaptcha;
use GrantPortal\Users\Redirects;
use GrantPortal\Users\Registration;
use GrantPortal\Users\RegistrationData;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * POST /wp-json/grant-portal/v1/register
 *
 * Called in the background by the Registration Form block (view.js),
 * so the page never reloads.
 *
 *     Success: 201 { "redirect": "https://…/programs/" }   (and logged in)
 *     Errors:  422 { "code": "grant_portal_invalid", "message": "…",
 *                    "data": { "status": 422, "errors": { "email": "…" } } }
 */
final class RegistrationEndpoint {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	public const NAMESPACE = 'grant-portal/v1';

	/**
	 * Route, after the namespace.
	 *
	 * @var string
	 */
	public const ROUTE = '/register';

	/**
	 * Nonce action. The form prints a matching nonce field.
	 *
	 * @var string
	 */
	public const NONCE_ACTION = 'grant_portal_register';

	/**
	 * Hidden "spam trap" field. People never fill it in; bots often do.
	 *
	 * @var string
	 */
	public const HONEYPOT_FIELD = 'website';

	/**
	 * Creates accounts.
	 *
	 * @var Registration
	 */
	private readonly Registration $registration;

	/**
	 * Decides where new applicants go.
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
	 * @param Registration $registration Creates accounts.
	 * @param Redirects    $redirects    Decides where new applicants go.
	 * @param Recaptcha    $recaptcha    The invisible CAPTCHA check.
	 */
	public function __construct( Registration $registration, Redirects $redirects, Recaptcha $recaptcha ) {
		$this->registration = $registration;
		$this->redirects    = $redirects;
		$this->recaptcha    = $recaptcha;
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
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'can_register' ),
				'args'                => array(
					'first_name'         => $string_field,
					'last_name'          => $string_field,
					'organisation'       => $string_field,
					'email'              => $string_field,
					'password'           => $string_field,
					Recaptcha::FIELD     => $string_field,
					'_wpnonce'           => $string_field,
					self::HONEYPOT_FIELD => $string_field,
				),
			)
		);
	}

	/**
	 * Only visitors who are not logged in can register.
	 *
	 * @return true|WP_Error
	 */
	public function can_register(): bool|WP_Error {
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
	 * Creates the account, logs the applicant in and says where to go next.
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

		// Spam trap filled in: look successful, create nothing.
		if ( '' !== (string) $request->get_param( self::HONEYPOT_FIELD ) ) {
			return new WP_REST_Response( array( 'redirect' => home_url( '/' ) ), 201 );
		}

		// Invisible CAPTCHA (when keys are set): a person, not a bot.
		$human = $this->recaptcha->verify( (string) $request->get_param( Recaptcha::FIELD ) );

		if ( is_wp_error( $human ) ) {
			return $human;
		}

		$result = $this->registration->register( RegistrationData::from_request( $request->get_params() ) );

		if ( is_wp_error( $result ) ) {
			return $this->validation_error( $result );
		}

		// Log the new applicant in straight away (sets the login cookie).
		wp_set_current_user( $result );
		wp_set_auth_cookie( $result, false, is_ssl() );

		return new WP_REST_Response( array( 'redirect' => $this->redirects->after_login( $result ) ), 201 );
	}

	/**
	 * Turns the service's errors into one 422 response, with a message per field.
	 *
	 * @param WP_Error $errors Errors from Registration, keyed by field.
	 * @return WP_Error
	 */
	private function validation_error( WP_Error $errors ): WP_Error {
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
