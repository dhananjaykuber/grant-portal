<?php
/**
 * Applications REST API endpoints.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Rest;

use GrantPortal\Applications\ApplicationService;
use GrantPortal\Users\Roles;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The API the Application Form block uses (logged-in applicants only):
 *
 *     POST  /grant-portal/v1/applications             { program_id }  start or continue
 *     GET   /grant-portal/v1/applications/{id}                        load
 *     PATCH /grant-portal/v1/applications/{id}        { values }      save draft
 *     POST  /grant-portal/v1/applications/{id}/submit { values }      submit
 *
 * All rules live in ApplicationService; this class only translates
 * between HTTP and the service.
 */
final class ApplicationsEndpoint {

	/**
	 * Route base, after the namespace.
	 *
	 * @var string
	 */
	public const ROUTE = '/applications';

	/**
	 * The rules for applying.
	 *
	 * @var ApplicationService
	 */
	private readonly ApplicationService $service;

	/**
	 * Constructor.
	 *
	 * @param ApplicationService $service The rules for applying.
	 */
	public function __construct( ApplicationService $service ) {
		$this->service = $service;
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
		$id_arg     = array(
			'type'     => 'integer',
			'required' => true,
			'minimum'  => 1,
		);
		$values_arg = array(
			'type'    => 'object',
			'default' => array(),
		);

		register_rest_route(
			RegistrationEndpoint::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'start' ),
				'permission_callback' => array( $this, 'can_apply' ),
				'args'                => array( 'program_id' => $id_arg ),
			)
		);

		register_rest_route(
			RegistrationEndpoint::NAMESPACE,
			self::ROUTE . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'can_apply' ),
					'args'                => array( 'id' => $id_arg ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => array( $this, 'can_apply' ),
					'args'                => array(
						'id'     => $id_arg,
						'values' => $values_arg,
					),
				),
			)
		);

		register_rest_route(
			RegistrationEndpoint::NAMESPACE,
			self::ROUTE . '/(?P<id>\d+)/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => array( $this, 'can_apply' ),
				'args'                => array(
					'id'     => $id_arg,
					'values' => $values_arg,
				),
			)
		);
	}

	/**
	 * Only logged-in applicants can use these routes.
	 *
	 * @return true|WP_Error
	 */
	public function can_apply(): bool|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Please log in to apply.', 'grant-portal' ), array( 'status' => 401 ) );
		}

		if ( ! current_user_can( Roles::CAP_SUBMIT ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Only applicant accounts can apply for programs.', 'grant-portal' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Starts or continues an application.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function start( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( $this->service->start( get_current_user_id(), (int) $request->get_param( 'program_id' ) ) );
	}

	/**
	 * Loads an application.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( $this->service->get( get_current_user_id(), (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Saves a draft.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond(
			$this->service->save_draft( get_current_user_id(), (int) $request->get_param( 'id' ), (array) $request->get_param( 'values' ) )
		);
	}

	/**
	 * Submits an application.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function submit( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond(
			$this->service->submit( get_current_user_id(), (int) $request->get_param( 'id' ), (array) $request->get_param( 'values' ) )
		);
	}

	/**
	 * Turns the service's result into a response (errors pass through as they are).
	 *
	 * @param array<string, mixed>|WP_Error $result Service result.
	 * @return WP_REST_Response|WP_Error
	 */
	private function respond( array|WP_Error $result ): WP_REST_Response|WP_Error {
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}
}
