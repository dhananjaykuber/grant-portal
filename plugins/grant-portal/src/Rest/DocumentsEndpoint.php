<?php
/**
 * Documents REST API endpoints.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Rest;

use GrantPortal\Documents\DocumentService;
use GrantPortal\Users\Roles;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 *     POST   /grant-portal/v1/applications/{id}/documents/{field}   upload (multipart, "file")
 *     DELETE /grant-portal/v1/applications/{id}/documents/{field}   remove
 *     GET    /grant-portal/v1/applications/{id}/documents/{field}   open the file
 *
 * All rules live in DocumentService; this class only translates
 * between HTTP and the service, and sends the file.
 */
final class DocumentsEndpoint {

	/**
	 * The rules for documents.
	 *
	 * @var DocumentService
	 */
	private readonly DocumentService $documents;

	/**
	 * Constructor.
	 *
	 * @param DocumentService $documents The rules for documents.
	 */
	public function __construct( DocumentService $documents ) {
		$this->documents = $documents;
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
		$args = array(
			'id'    => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 1,
			),
			'field' => array(
				'type'     => 'string',
				'required' => true,
				'pattern'  => '^[a-z_]+$',
			),
		);

		register_rest_route(
			RegistrationEndpoint::NAMESPACE,
			ApplicationsEndpoint::ROUTE . '/(?P<id>\d+)/documents/(?P<field>[a-z_]+)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload' ),
					'permission_callback' => array( $this, 'can_change' ),
					'args'                => $args,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove' ),
					'permission_callback' => array( $this, 'can_change' ),
					'args'                => $args,
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'download' ),
					'permission_callback' => array( $this, 'can_view' ),
					'args'                => $args,
				),
			)
		);
	}

	/**
	 * Uploading and removing: logged-in applicants only.
	 *
	 * @return true|WP_Error
	 */
	public function can_change(): bool|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Please log in.', 'grant-portal' ), array( 'status' => 401 ) );
		}

		if ( ! current_user_can( Roles::CAP_SUBMIT ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Only applicant accounts can upload documents.', 'grant-portal' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Opening: logged-in applicants or reviewers (DocumentService checks which application).
	 *
	 * @return true|WP_Error
	 */
	public function can_view(): bool|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Please log in.', 'grant-portal' ), array( 'status' => 401 ) );
		}

		if ( ! current_user_can( Roles::CAP_SUBMIT ) && ! current_user_can( Roles::CAP_REVIEW ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You cannot open this document.', 'grant-portal' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Uploads a document.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$file = $request->get_file_params()['file'] ?? null;

		if ( ! is_array( $file ) ) {
			return new WP_Error( 'grant_portal_no_file', __( 'Please choose a file to upload.', 'grant-portal' ), array( 'status' => 400 ) );
		}

		$result = $this->documents->upload( get_current_user_id(), (int) $request['id'], (string) $request['field'], $file );

		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 201 );
	}

	/**
	 * Removes a document.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->documents->remove( get_current_user_id(), (int) $request['id'], (string) $request['field'] );

		return is_wp_error( $result ) ? $result : new WP_REST_Response( array( 'deleted' => true ), 200 );
	}

	/**
	 * Sends the file to the browser, or returns an error.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_Error Only returns on errors; otherwise sends the file and stops.
	 */
	public function download( WP_REST_Request $request ): WP_Error {
		$document = $this->documents->download( get_current_user_id(), (int) $request['id'], (string) $request['field'] );

		if ( is_wp_error( $document ) ) {
			return $document;
		}

		nocache_headers();
		header( 'Content-Type: ' . $document['type'] );
		header( 'Content-Length: ' . (string) filesize( $document['path'] ) );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $document['name'] ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a private file after the permission check.
		readfile( $document['path'] );
		exit;
	}
}
