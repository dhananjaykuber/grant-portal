<?php
/**
 * Application repository.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Applications;

use GrantPortal\Documents\StoredDocument;
use GrantPortal\Domain\ApplicationStatus;
use GrantPortal\Meta\ApplicationMeta;
use GrantPortal\PostTypes\Application;
use WP_Error;

/**
 * Reads and saves applications. The only class that talks to the
 * database (posts and post meta) about applications.
 *
 * It does not check rules or permissions: ApplicationService does that.
 */
final class ApplicationRepository {

	/**
	 * Form fields.
	 *
	 * @var FormSchema
	 */
	private readonly FormSchema $schema;

	/**
	 * Constructor.
	 *
	 * @param FormSchema $schema Form fields.
	 */
	public function __construct( FormSchema $schema ) {
		$this->schema = $schema;
	}

	/**
	 * All of an applicant's applications, most recently changed first.
	 *
	 * @param int $user_id Applicant ID.
	 * @return int[] Application IDs.
	 */
	public function for_applicant( int $user_id ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Application::POST_TYPE,
					'post_status'    => array_map( static fn( ApplicationStatus $status ): string => $status->value, ApplicationStatus::cases() ),
					'author'         => $user_id,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'fields'         => 'ids',
					'posts_per_page' => 100,
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * Every application staff can review (everything except drafts),
	 * most recently changed first.
	 *
	 * @return int[] Application IDs.
	 */
	public function reviewable(): array {
		$statuses = array_filter(
			ApplicationStatus::cases(),
			static fn( ApplicationStatus $status ): bool => ApplicationStatus::Draft !== $status
		);

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Application::POST_TYPE,
					'post_status'    => array_values( array_map( static fn( ApplicationStatus $status ): string => $status->value, $statuses ) ),
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'fields'         => 'ids',
					'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Staff queue: loaded once, then paged in the browser.
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * Staff's message to the applicant ('' if none).
	 *
	 * @param int $id Application ID.
	 * @return string
	 */
	public function feedback( int $id ): string {
		return (string) get_post_meta( $id, ApplicationMeta::FEEDBACK, true );
	}

	/**
	 * Saves staff's message to the applicant.
	 *
	 * @param int    $id      Application ID.
	 * @param string $message Message ('' removes it).
	 * @return void
	 */
	public function save_feedback( int $id, string $message ): void {
		if ( '' === $message ) {
			delete_post_meta( $id, ApplicationMeta::FEEDBACK );
			return;
		}

		update_post_meta( $id, ApplicationMeta::FEEDBACK, $message );
	}

	/**
	 * The project title the applicant typed ('' until set).
	 *
	 * @param int $id Application ID.
	 * @return string
	 */
	public function project_title( int $id ): string {
		return (string) get_post_meta( $id, ApplicationMeta::key( 'title' ), true );
	}

	/**
	 * When it was submitted, "Y-m-d H:i:s" in the site's timezone ('' if not yet).
	 *
	 * @param int $id Application ID.
	 * @return string
	 */
	public function submitted_at( int $id ): string {
		return (string) get_post_meta( $id, ApplicationMeta::SUBMITTED_AT, true );
	}

	/**
	 * The applicant's application for a program, if they have one.
	 *
	 * @param int $user_id    Applicant ID.
	 * @param int $program_id Program ID.
	 * @return int|null Application ID.
	 */
	public function find_for_applicant( int $user_id, int $program_id ): ?int {
		$ids = get_posts(
			array(
				'post_type'      => Application::POST_TYPE,
				'post_status'    => array_map( static fn( ApplicationStatus $status ): string => $status->value, ApplicationStatus::cases() ),
				'author'         => $user_id,
				'meta_key'       => ApplicationMeta::PROGRAM_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One applicant's posts only: small.
				'meta_value'     => $program_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One applicant's posts only: small.
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);

		return $ids ? (int) $ids[0] : null;
	}

	/**
	 * Creates a new draft application.
	 *
	 * @param int                  $user_id    Applicant ID.
	 * @param int                  $program_id Program ID.
	 * @param array<string, mixed> $values     Starting values, keyed by field name.
	 * @return int|WP_Error Application ID.
	 */
	public function create_draft( int $user_id, int $program_id, array $values = array() ): int|WP_Error {
		$id = wp_insert_post(
			array(
				'post_type'   => Application::POST_TYPE,
				'post_status' => ApplicationStatus::Draft->value,
				'post_author' => $user_id,
				'post_title'  => $this->title_for( '', $program_id ),
				'meta_input'  => array( ApplicationMeta::PROGRAM_ID => $program_id ),
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$this->save_values( $id, $values );

		return $id;
	}

	/**
	 * Whether the ID is an application.
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	public function exists( int $id ): bool {
		return Application::POST_TYPE === get_post_type( $id );
	}

	/**
	 * The applicant (post author).
	 *
	 * @param int $id Application ID.
	 * @return int
	 */
	public function applicant_id( int $id ): int {
		return (int) get_post_field( 'post_author', $id );
	}

	/**
	 * The program it is for.
	 *
	 * @param int $id Application ID.
	 * @return int
	 */
	public function program_id( int $id ): int {
		return absint( get_post_meta( $id, ApplicationMeta::PROGRAM_ID, true ) );
	}

	/**
	 * Current status, or null if it is not one of ours.
	 *
	 * @param int $id Application ID.
	 * @return ApplicationStatus|null
	 */
	public function status( int $id ): ?ApplicationStatus {
		return ApplicationStatus::tryFrom( (string) get_post_status( $id ) );
	}

	/**
	 * Every form field's stored value, keyed by field name.
	 *
	 * @param int $id Application ID.
	 * @return array<string, mixed>
	 */
	public function get_values( int $id ): array {
		$values = array();

		foreach ( $this->schema->fields() as $name => $field ) {
			$value = get_post_meta( $id, ApplicationMeta::key( $name ), true );

			$values[ $name ] = match ( $field['type'] ) {
				'number'   => (int) $value,
				'checkbox' => (bool) $value,
				'budget'   => is_array( $value ) ? $value : array(),
				'file'     => is_array( $value ) ? $value : array(),
				default    => (string) $value,
			};
		}

		return $values;
	}

	/**
	 * Saves clean values. Only the given fields change.
	 *
	 * @param int                  $id     Application ID.
	 * @param array<string, mixed> $values Clean values, keyed by field name.
	 * @return void
	 */
	public function save_values( int $id, array $values ): void {
		foreach ( $values as $name => $value ) {
			update_post_meta( $id, ApplicationMeta::key( (string) $name ), $value );
		}

		// Keep the post title in step with the project title, for the admin list.
		if ( array_key_exists( 'title', $values ) ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => $this->title_for( (string) $values['title'], $this->program_id( $id ) ),
				)
			);
		}
	}

	/**
	 * Names of the document fields, e.g. "tax_certificate".
	 *
	 * @return string[]
	 */
	public function document_fields(): array {
		return array_keys( array_filter( $this->schema->fields(), static fn( array $field ): bool => 'file' === $field['type'] ) );
	}

	/**
	 * The document uploaded for a field, if any.
	 *
	 * @param int    $id    Application ID.
	 * @param string $field Document field name.
	 * @return StoredDocument|null
	 */
	public function get_document( int $id, string $field ): ?StoredDocument {
		return StoredDocument::from_array( get_post_meta( $id, ApplicationMeta::key( $field ), true ) );
	}

	/**
	 * Saves a document's details for a field.
	 *
	 * @param int            $id       Application ID.
	 * @param string         $field    Document field name.
	 * @param StoredDocument $document The document.
	 * @return void
	 */
	public function save_document( int $id, string $field, StoredDocument $document ): void {
		update_post_meta( $id, ApplicationMeta::key( $field ), $document->to_array() );
	}

	/**
	 * Removes a document's details from a field.
	 *
	 * @param int    $id    Application ID.
	 * @param string $field Document field name.
	 * @return void
	 */
	public function delete_document( int $id, string $field ): void {
		delete_post_meta( $id, ApplicationMeta::key( $field ) );
	}

	/**
	 * Saves the budget total.
	 *
	 * @param int $id     Application ID.
	 * @param int $amount Total in whole rupees.
	 * @return void
	 */
	public function save_requested_amount( int $id, int $amount ): void {
		update_post_meta( $id, ApplicationMeta::REQUESTED_AMOUNT, $amount );
	}

	/**
	 * The budget total.
	 *
	 * @param int $id Application ID.
	 * @return int
	 */
	public function requested_amount( int $id ): int {
		return absint( get_post_meta( $id, ApplicationMeta::REQUESTED_AMOUNT, true ) );
	}

	/**
	 * Changes the status.
	 *
	 * @param int               $id     Application ID.
	 * @param ApplicationStatus $status New status.
	 * @return void
	 */
	public function set_status( int $id, ApplicationStatus $status ): void {
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => $status->value,
			)
		);
	}

	/**
	 * Records when the application was submitted (site timezone).
	 *
	 * @param int $id Application ID.
	 * @return void
	 */
	public function mark_submitted_now( int $id ): void {
		update_post_meta( $id, ApplicationMeta::SUBMITTED_AT, current_time( 'mysql' ) );
	}

	/**
	 * Admin list title: the project title, or a placeholder until it is set.
	 *
	 * @param string $project_title Project title.
	 * @param int    $program_id    Program ID.
	 * @return string
	 */
	private function title_for( string $project_title, int $program_id ): string {
		if ( '' !== $project_title ) {
			return $project_title;
		}

		/* translators: %s: Program name. */
		return sprintf( __( 'Application for %s', 'grant-portal' ), get_the_title( $program_id ) );
	}
}
