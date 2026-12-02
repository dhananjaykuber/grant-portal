<?php
/**
 * Review REST API endpoints.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Rest;

use GrantPortal\Applications\ApplicationRepository;
use GrantPortal\Review\ReviewService;
use GrantPortal\Users\Roles;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The API the reviewer workspace uses (staff with review_gp_applications):
 *
 *     GET  /grant-portal/v1/review/applications              the queue
 *     GET  /grant-portal/v1/review/applications/{id}         one application
 *     PUT  /grant-portal/v1/review/applications/{id}/score   { scores }
 *     POST /grant-portal/v1/review/applications/{id}/notes   { body }
 *     POST /grant-portal/v1/review/applications/{id}/status  { action, message }
 *
 * All rules live in ReviewService; this class only translates
 * between HTTP and the service.
 */
final class ReviewEndpoint {

	/**
	 * Route base, after the namespace.
	 *
	 * @var string
	 */
	public const ROUTE = '/review/applications';

	/**
	 * The rules for reviewing.
	 *
	 * @var ReviewService
	 */
	private readonly ReviewService $review;

	/**
	 * Constructor.
	 *
	 * @param ReviewService $review The rules for reviewing.
	 */
	public function __construct( ReviewService $review ) {
		$this->review = $review;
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
		$namespace = RegistrationEndpoint::NAMESPACE;
		$item      = self::ROUTE . '/(?P<id>\d+)';
		$id        = array(
			'type'     => 'integer',
			'required' => true,
			'minimum'  => 1,
		);
		$allowed   = array( $this, 'can_review' );

		register_rest_route(
			$namespace,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'queue' ),
				'permission_callback' => $allowed,
				'args'                => array(
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
					'search'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'program'  => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'integer' ),
						'default' => array(),
					),
					'status'   => array(
						'type'    => 'array',
						'items'   => array(
							'type' => 'string',
							'enum' => ApplicationRepository::reviewable_statuses(),
						),
						'default' => array(),
					),
					'orderby'  => array(
						'type'    => 'string',
						'enum'    => ReviewService::SORTABLE,
						'default' => 'submitted',
					),
					'order'    => array(
						'type'    => 'string',
						'enum'    => array( 'asc', 'desc' ),
						'default' => 'desc',
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			$item,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'detail' ),
				'permission_callback' => $allowed,
				'args'                => array( 'id' => $id ),
			)
		);

		register_rest_route(
			$namespace,
			$item . '/score',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'score' ),
				'permission_callback' => $allowed,
				'args'                => array(
					'id'     => $id,
					'scores' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			$item . '/notes',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'note' ),
				'permission_callback' => $allowed,
				'args'                => array(
					'id'   => $id,
					'body' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			$item . '/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $allowed,
				'args'                => array(
					'id'      => $id,
					'action'  => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array_keys( $this->review->actions() ),
					),
					'message' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Only staff who review applications (reviewers, program managers, admins).
	 *
	 * @return true|WP_Error
	 */
	public function can_review(): bool|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Please log in.', 'grant-portal' ), array( 'status' => 401 ) );
		}

		if ( ! current_user_can( Roles::CAP_REVIEW ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Only reviewers can see applications.', 'grant-portal' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * One page of the queue. Totals also go in the standard
	 * X-WP-Total and X-WP-TotalPages headers.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public function queue( WP_REST_Request $request ): WP_REST_Response {
		$result = $this->review->queue(
			get_current_user_id(),
			array(
				'page'     => (int) $request['page'],
				'per_page' => (int) $request['per_page'],
				'search'   => (string) $request['search'],
				'programs' => (array) $request['program'],
				'statuses' => (array) $request['status'],
				'orderby'  => (string) $request['orderby'],
				'order'    => (string) $request['order'],
			)
		);

		$response = new WP_REST_Response( $result, 200 );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['pages'] );

		return $response;
	}

	/**
	 * One application.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function detail( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( $this->review->detail( get_current_user_id(), (int) $request['id'] ) );
	}

	/**
	 * Saves the current user's scores.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function score( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( $this->review->save_score( get_current_user_id(), (int) $request['id'], (array) $request['scores'] ) );
	}

	/**
	 * Adds an internal note.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function note( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( $this->review->add_note( get_current_user_id(), (int) $request['id'], (string) $request['body'] ) );
	}

	/**
	 * Changes the status.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function status( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond(
			$this->review->change_status( get_current_user_id(), (int) $request['id'], (string) $request['action'], (string) $request['message'] )
		);
	}

	/**
	 * Turns the service's result into a response (errors pass through).
	 *
	 * @param array<string, mixed>|WP_Error $result Service result.
	 * @return WP_REST_Response|WP_Error
	 */
	private function respond( array|WP_Error $result ): WP_REST_Response|WP_Error {
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}
}
