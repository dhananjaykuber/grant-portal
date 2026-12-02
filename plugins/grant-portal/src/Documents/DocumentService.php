<?php
/**
 * Document upload rules.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Documents;

use finfo;
use GrantPortal\Applications\ApplicationRepository;
use GrantPortal\Applications\ApplicationService;
use GrantPortal\Applications\FormSchema;
use GrantPortal\PostTypes\Application;
use GrantPortal\Users\Roles;
use WP_Error;

/**
 * The rules for application documents:
 *
 * - upload(), remove(): only the applicant, only while they can still
 *   edit the application. One file per document; a new upload replaces it.
 * - Files must really be PDF, JPG or PNG: the type is read from the file's
 *   contents, not trusted from its name. Up to the field's max_size.
 * - download(): the applicant, or staff who review applications.
 * - Deleting an application deletes its files too.
 */
final class DocumentService {

	/**
	 * Real file types allowed for each extension.
	 *
	 * @var array<string, string>
	 */
	private const MIME_TYPES = array(
		'pdf'  => 'application/pdf',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
	);

	/**
	 * Ownership and editing rules for applications.
	 *
	 * @var ApplicationService
	 */
	private readonly ApplicationService $applications;

	/**
	 * Reads and saves application data.
	 *
	 * @var ApplicationRepository
	 */
	private readonly ApplicationRepository $repository;

	/**
	 * Keeps the files.
	 *
	 * @var DocumentStorage
	 */
	private readonly DocumentStorage $storage;

	/**
	 * Document fields and their limits.
	 *
	 * @var FormSchema
	 */
	private readonly FormSchema $schema;

	/**
	 * Constructor.
	 *
	 * @param ApplicationService    $applications Ownership and editing rules.
	 * @param ApplicationRepository $repository   Reads and saves application data.
	 * @param DocumentStorage       $storage      Keeps the files.
	 * @param FormSchema            $schema       Document fields and limits.
	 */
	public function __construct( ApplicationService $applications, ApplicationRepository $repository, DocumentStorage $storage, FormSchema $schema ) {
		$this->applications = $applications;
		$this->repository   = $repository;
		$this->storage      = $storage;
		$this->schema       = $schema;
	}

	/**
	 * Hooks file clean-up into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'before_delete_post', array( $this, 'delete_files' ) );
	}

	/**
	 * Uploads a document, replacing any earlier file for the same field.
	 *
	 * @param int                  $user_id        Current user ID.
	 * @param int                  $application_id Application ID.
	 * @param string               $field          Document field name.
	 * @param array<string, mixed> $file           One entry of $_FILES.
	 * @return array<string, mixed>|WP_Error The document's public details.
	 */
	public function upload( int $user_id, int $application_id, string $field, array $file ): array|WP_Error {
		$error = $this->applications->check_owner( $user_id, $application_id )
			?? $this->applications->check_editable( $application_id )
			?? $this->check_field( $field );

		if ( null !== $error ) {
			return $error;
		}

		$extension = $this->check_file( $file, $field );

		if ( is_wp_error( $extension ) ) {
			return $extension;
		}

		$stored = $this->storage->store( (string) $file['tmp_name'], $extension );

		if ( is_wp_error( $stored ) ) {
			return new WP_Error( $stored->get_error_code(), $stored->get_error_message(), array( 'status' => 500 ) );
		}

		// One file per document: remove the one it replaces.
		$this->remove_file( $application_id, $field );

		$document = new StoredDocument(
			$stored,
			sanitize_file_name( (string) $file['name'] ),
			self::MIME_TYPES[ $extension ],
			(int) $file['size'],
			current_time( 'mysql' )
		);

		$this->repository->save_document( $application_id, $field, $document );

		return $document->to_public( DocumentUrls::download( $application_id, $field ) );
	}

	/**
	 * Removes a document.
	 *
	 * @param int    $user_id        Current user ID.
	 * @param int    $application_id Application ID.
	 * @param string $field          Document field name.
	 * @return true|WP_Error
	 */
	public function remove( int $user_id, int $application_id, string $field ): bool|WP_Error {
		$error = $this->applications->check_owner( $user_id, $application_id )
			?? $this->applications->check_editable( $application_id )
			?? $this->check_field( $field );

		if ( null !== $error ) {
			return $error;
		}

		$this->remove_file( $application_id, $field );

		return true;
	}

	/**
	 * Finds a document for someone allowed to open it.
	 *
	 * @param int    $user_id        Current user ID.
	 * @param int    $application_id Application ID.
	 * @param string $field          Document field name.
	 * @return array{path: string, name: string, type: string}|WP_Error
	 */
	public function download( int $user_id, int $application_id, string $field ): array|WP_Error {
		$not_found = new WP_Error( 'grant_portal_not_found', __( 'Document not found.', 'grant-portal' ), array( 'status' => 404 ) );

		if ( ! $this->repository->exists( $application_id ) || null !== $this->check_field( $field ) ) {
			return $not_found;
		}

		$is_owner = $this->repository->applicant_id( $application_id ) === $user_id;

		if ( ! $is_owner && ! user_can( $user_id, Roles::CAP_REVIEW ) ) {
			return $not_found;
		}

		$document = $this->repository->get_document( $application_id, $field );
		$path     = null === $document ? null : $this->storage->path( $document->file() );

		if ( null === $document || null === $path ) {
			return $not_found;
		}

		return array(
			'path' => $path,
			'name' => $document->name(),
			'type' => $document->type(),
		);
	}

	/**
	 * Deletes an application's files when the application itself is deleted.
	 *
	 * @param int $post_id Post being deleted.
	 * @return void
	 */
	public function delete_files( int $post_id ): void {
		if ( Application::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		foreach ( $this->repository->document_fields() as $field ) {
			$this->remove_file( $post_id, $field );
		}
	}

	/**
	 * Deletes a field's stored file and its details.
	 *
	 * @param int    $application_id Application ID.
	 * @param string $field          Document field name.
	 * @return void
	 */
	private function remove_file( int $application_id, string $field ): void {
		$document = $this->repository->get_document( $application_id, $field );

		if ( null !== $document ) {
			$this->storage->delete( $document->file() );
			$this->repository->delete_document( $application_id, $field );
		}
	}

	/**
	 * Null if the field is a document field, otherwise a "not found" error.
	 *
	 * @param string $field Field name.
	 * @return WP_Error|null
	 */
	private function check_field( string $field ): ?WP_Error {
		if ( 'file' !== ( $this->schema->fields()[ $field ]['type'] ?? '' ) ) {
			return new WP_Error( 'grant_portal_unknown_document', __( 'Unknown document.', 'grant-portal' ), array( 'status' => 404 ) );
		}

		return null;
	}

	/**
	 * Checks an upload: no upload error, not too large, really an allowed type.
	 *
	 * @param array<string, mixed> $file  One entry of $_FILES.
	 * @param string               $field Document field name.
	 * @return string|WP_Error The file's extension, e.g. "pdf".
	 */
	private function check_file( array $file, string $field ): string|WP_Error {
		$settings = $this->schema->fields()[ $field ];
		$max_size = (int) $settings['max_size'];
		$error    = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );

		/* translators: %s: Maximum file size, e.g. "5 MB". */
		$too_large = sprintf( __( 'This file is too large. The limit is %s.', 'grant-portal' ), size_format( $max_size ) );

		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error || (int) ( $file['size'] ?? 0 ) > $max_size ) {
			return $this->invalid( $field, $too_large );
		}

		if ( UPLOAD_ERR_OK !== $error || empty( $file['tmp_name'] ) ) {
			return $this->invalid( $field, __( 'The file could not be uploaded. Please try again.', 'grant-portal' ) );
		}

		$extension = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		$real_type = ( new finfo( FILEINFO_MIME_TYPE ) )->file( (string) $file['tmp_name'] );

		// The name must end in an allowed extension AND the contents must match it.
		if ( ! in_array( $extension, (array) $settings['accept'], true ) || ( self::MIME_TYPES[ $extension ] ?? '' ) !== $real_type ) {
			return $this->invalid( $field, __( 'Please upload a PDF, JPG or PNG file.', 'grant-portal' ) );
		}

		return $extension;
	}

	/**
	 * A 422 error with the message shown under the document field.
	 *
	 * @param string $field   Document field name.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private function invalid( string $field, string $message ): WP_Error {
		return new WP_Error(
			'grant_portal_invalid_document',
			$message,
			array(
				'status' => 422,
				'errors' => array( $field => $message ),
			)
		);
	}
}
