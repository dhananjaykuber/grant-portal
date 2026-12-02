<?php
/**
 * Application service.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Applications;

use GrantPortal\Documents\DocumentUrls;
use GrantPortal\Documents\StoredDocument;
use GrantPortal\Domain\ApplicationStatus;
use GrantPortal\Domain\Budget;
use GrantPortal\Domain\Deadline;
use GrantPortal\Domain\Money;
use GrantPortal\Meta\ProgramMeta;
use GrantPortal\PostTypes\Program;
use GrantPortal\Users\Registration;
use WP_Error;

/**
 * The rules for applying:
 *
 * - start():      one application per program per applicant; starting again
 *                 opens the existing one. Only while the program is open.
 * - get():        only the applicant can see their application.
 * - save_draft(): only while the status allows editing (Draft, Needs revision).
 * - submit():     every field complete, budget within the maximum award,
 *                 before the deadline, and only allowed status changes.
 *
 * Errors are WP_Error with an HTTP status in their data, ready for the REST API.
 * Field errors are in data['errors'], keyed by field name.
 */
final class ApplicationService {

	/**
	 * Reads and saves applications.
	 *
	 * @var ApplicationRepository
	 */
	private readonly ApplicationRepository $repository;

	/**
	 * Cleans and checks values.
	 *
	 * @var ApplicationValidator
	 */
	private readonly ApplicationValidator $validator;

	/**
	 * Constructor.
	 *
	 * @param ApplicationRepository $repository Reads and saves applications.
	 * @param ApplicationValidator  $validator  Cleans and checks values.
	 */
	public function __construct( ApplicationRepository $repository, ApplicationValidator $validator ) {
		$this->repository = $repository;
		$this->validator  = $validator;
	}

	/**
	 * Starts an application for a program, or returns the applicant's existing one.
	 *
	 * @param int $user_id    Applicant ID.
	 * @param int $program_id Program ID.
	 * @return array<string, mixed>|WP_Error The application (see to_array()).
	 */
	public function start( int $user_id, int $program_id ): array|WP_Error {
		if ( ! $this->is_published_program( $program_id ) ) {
			return $this->error( 'grant_portal_no_program', __( 'This program could not be found.', 'grant-portal' ), 404 );
		}

		$existing = $this->repository->find_for_applicant( $user_id, $program_id );

		if ( null !== $existing ) {
			return $this->to_array( $existing );
		}

		if ( ! $this->is_open( $program_id ) ) {
			return $this->error( 'grant_portal_closed', __( 'Applications for this program are closed.', 'grant-portal' ), 409 );
		}

		// Start with the organisation name from the applicant's account.
		$id = $this->repository->create_draft(
			$user_id,
			$program_id,
			array( 'org_name' => (string) get_user_meta( $user_id, Registration::ORGANISATION_META, true ) )
		);

		if ( is_wp_error( $id ) ) {
			return $this->error( 'grant_portal_not_created', __( 'Your application could not be started. Please try again.', 'grant-portal' ), 500 );
		}

		return $this->to_array( $id );
	}

	/**
	 * Returns an application to its applicant.
	 *
	 * @param int $user_id        Current user ID.
	 * @param int $application_id Application ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get( int $user_id, int $application_id ): array|WP_Error {
		$error = $this->check_owner( $user_id, $application_id );

		return $error ?? $this->to_array( $application_id );
	}

	/**
	 * Saves some fields of a draft. Only light checks (lengths, formats).
	 *
	 * @param int                  $user_id        Current user ID.
	 * @param int                  $application_id Application ID.
	 * @param array<string, mixed> $input          Submitted values, keyed by field name.
	 * @return array<string, mixed>|WP_Error
	 */
	public function save_draft( int $user_id, int $application_id, array $input ): array|WP_Error {
		$error = $this->check_owner( $user_id, $application_id ) ?? $this->check_editable( $application_id );

		if ( null !== $error ) {
			return $error;
		}

		$values = $this->validator->clean( $input );
		$errors = $this->validator->validate( $values, ApplicationValidator::DRAFT, $this->max_award( $application_id ) );

		if ( $errors ) {
			return $this->invalid( $errors );
		}

		$this->repository->save_values( $application_id, $values );

		if ( array_key_exists( 'budget_lines', $values ) ) {
			$this->repository->save_requested_amount( $application_id, Budget::from_array( $values['budget_lines'] )->total()->amount() );
		}

		return $this->to_array( $application_id );
	}

	/**
	 * Saves any last changes, checks everything, then submits.
	 *
	 * @param int                  $user_id        Current user ID.
	 * @param int                  $application_id Application ID.
	 * @param array<string, mixed> $input          Last changes, keyed by field name.
	 * @return array<string, mixed>|WP_Error
	 */
	public function submit( int $user_id, int $application_id, array $input = array() ): array|WP_Error {
		$saved = $this->save_draft( $user_id, $application_id, $input );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		if ( ! $this->is_open( $this->repository->program_id( $application_id ) ) ) {
			return $this->error( 'grant_portal_closed', __( 'The deadline for this program has passed.', 'grant-portal' ), 409 );
		}

		$status = $this->repository->status( $application_id );

		if ( null === $status || ! $status->can_transition_to( ApplicationStatus::Submitted ) ) {
			return $this->error( 'grant_portal_locked', __( 'This application cannot be submitted.', 'grant-portal' ), 409 );
		}

		// Full check of everything stored, not just this request's values.
		$errors = $this->validator->validate(
			$this->repository->get_values( $application_id ),
			ApplicationValidator::SUBMIT,
			$this->max_award( $application_id )
		);

		if ( $errors ) {
			return $this->invalid( $errors, __( 'Some parts of your application are missing or need fixing.', 'grant-portal' ) );
		}

		$this->repository->set_status( $application_id, ApplicationStatus::Submitted );
		$this->repository->mark_submitted_now( $application_id );

		/**
		 * Fires after an application is submitted (e.g. to email the applicant).
		 *
		 * @param int $application_id Application ID.
		 * @param int $user_id        Applicant ID.
		 */
		do_action( 'grant_portal_application_submitted', $application_id, $user_id );

		return $this->to_array( $application_id );
	}

	/**
	 * Summaries of all the applicant's applications, for their dashboard.
	 *
	 * @param int $user_id Applicant ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_for_applicant( int $user_id ): array {
		return array_map(
			fn( int $id ): array => $this->summary( $id ),
			$this->repository->for_applicant( $user_id )
		);
	}

	/**
	 * What the dashboard shows about one application, and what the
	 * applicant can do next (continue, make changes, or view).
	 *
	 * @param int $id Application ID.
	 * @return array<string, mixed>
	 */
	private function summary( int $id ): array {
		$status     = $this->repository->status( $id ) ?? ApplicationStatus::Draft;
		$program_id = $this->repository->program_id( $id );
		$deadline   = Deadline::from_meta( (string) get_post_meta( $program_id, ProgramMeta::DEADLINE, true ) );
		$requested  = new Money( $this->repository->requested_amount( $id ) );
		$submitted  = $this->repository->submitted_at( $id );
		$awarded    = $this->repository->awarded_amount( $id );
		$editable   = $status->is_editable_by_applicant();
		$open       = $this->is_open( $program_id );

		$action = match ( true ) {
			$editable && $open && ApplicationStatus::NeedsRevision === $status => __( 'Make changes', 'grant-portal' ),
			$editable && $open                                                  => __( 'Continue', 'grant-portal' ),
			default                                                             => __( 'View', 'grant-portal' ),
		};

		return array(
			'id'           => $id,
			'title'        => $this->repository->project_title( $id ),
			'program'      => array(
				'title' => get_the_title( $program_id ),
				'url'   => (string) get_permalink( $program_id ),
			),
			'status'       => $status->value,
			'status_label' => $status->label(),
			'requested'    => $requested->is_zero() ? '' : $requested->format(),
			'awarded'      => ApplicationStatus::Awarded === $status && $awarded > 0 ? ( new Money( $awarded ) )->format() : '',
			'updated'      => (string) get_the_modified_date( (string) get_option( 'date_format' ), $id ),
			'submitted'    => '' === $submitted ? '' : (string) wp_date( (string) get_option( 'date_format' ), (int) strtotime( get_gmt_from_date( $submitted ) . ' UTC' ) ),
			'deadline'     => null === $deadline ? null : array(
				'label' => $deadline->label(),
				'state' => $deadline->state()->value,
				'date'  => $deadline->format_date(),
			),
			// Draft that missed the deadline: say so, rather than offering "Continue".
			'missed'       => $editable && ! $open,
			'feedback'     => $this->feedback_for( $id, $status ),
			'action'       => array(
				'label'   => $action,
				'url'     => ApplyPage::url_for( $program_id ),
				// Continue / Make changes is the main thing to do; View is not.
				'primary' => $editable && $open,
			),
		);
	}

	/**
	 * Everything the form needs about an application.
	 *
	 * @param int $id Application ID.
	 * @return array<string, mixed>
	 */
	public function to_array( int $id ): array {
		$status     = $this->repository->status( $id ) ?? ApplicationStatus::Draft;
		$program_id = $this->repository->program_id( $id );
		$max_award  = $this->max_award( $id );
		$requested  = new Money( $this->repository->requested_amount( $id ) );
		$deadline   = Deadline::from_meta( (string) get_post_meta( $program_id, ProgramMeta::DEADLINE, true ) );

		return array(
			'id'               => $id,
			'status'           => $status->value,
			'status_label'     => $status->label(),
			'editable'         => $status->is_editable_by_applicant(),
			'program'          => array(
				'id'        => $program_id,
				'title'     => get_the_title( $program_id ),
				'url'       => (string) get_permalink( $program_id ),
				'max_award' => array(
					'amount'    => $max_award->amount(),
					'formatted' => $max_award->format(),
				),
				'deadline'  => null === $deadline ? '' : $deadline->format_date(),
				'is_open'   => $this->is_open( $program_id ),
			),
			'requested_amount' => array(
				'amount'    => $requested->amount(),
				'formatted' => $requested->format(),
			),
			'values'           => $this->public_values( $id ),
			'feedback'         => $this->feedback_for( $id, $status ),
		);
	}

	/**
	 * Staff's message, shown to the applicant only while it matters:
	 * what to change (Needs revision), why it was declined, or a note with an award.
	 *
	 * @param int               $id     Application ID.
	 * @param ApplicationStatus $status Current status.
	 * @return string
	 */
	private function feedback_for( int $id, ApplicationStatus $status ): string {
		$shown = array( ApplicationStatus::NeedsRevision, ApplicationStatus::Declined, ApplicationStatus::Awarded );

		return in_array( $status, $shown, true ) ? $this->repository->feedback( $id ) : '';
	}

	/**
	 * Stored values for the browser: documents become their safe details
	 * and a download link (never the stored file name), or null.
	 *
	 * @param int $id Application ID.
	 * @return array<string, mixed>
	 */
	private function public_values( int $id ): array {
		$values = $this->repository->get_values( $id );

		foreach ( $this->repository->document_fields() as $field ) {
			$document         = StoredDocument::from_array( $values[ $field ] ?? null );
			$values[ $field ] = $document?->to_public( DocumentUrls::download( $id, $field ) );
		}

		return $values;
	}

	/**
	 * Null if the user owns the application, otherwise a "not found" error
	 * (never "forbidden", so nobody learns which applications exist).
	 *
	 * @param int $user_id        Current user ID.
	 * @param int $application_id Application ID.
	 * @return WP_Error|null
	 */
	public function check_owner( int $user_id, int $application_id ): ?WP_Error {
		if ( ! $this->repository->exists( $application_id ) || $this->repository->applicant_id( $application_id ) !== $user_id ) {
			return $this->error( 'grant_portal_not_found', __( 'Application not found.', 'grant-portal' ), 404 );
		}

		return null;
	}

	/**
	 * Null if the applicant may still edit, otherwise an error.
	 *
	 * @param int $application_id Application ID.
	 * @return WP_Error|null
	 */
	public function check_editable( int $application_id ): ?WP_Error {
		$status = $this->repository->status( $application_id );

		if ( null === $status || ! $status->is_editable_by_applicant() ) {
			return $this->error( 'grant_portal_locked', __( 'This application can no longer be edited.', 'grant-portal' ), 409 );
		}

		return null;
	}

	/**
	 * Whether the post is a published program.
	 *
	 * @param int $program_id Program ID.
	 * @return bool
	 */
	private function is_published_program( int $program_id ): bool {
		return Program::POST_TYPE === get_post_type( $program_id ) && 'publish' === get_post_status( $program_id );
	}

	/**
	 * Whether the program is published and its deadline has not passed.
	 *
	 * @param int $program_id Program ID.
	 * @return bool
	 */
	private function is_open( int $program_id ): bool {
		if ( ! $this->is_published_program( $program_id ) ) {
			return false;
		}

		$deadline = Deadline::from_meta( (string) get_post_meta( $program_id, ProgramMeta::DEADLINE, true ) );

		return null !== $deadline && ! $deadline->is_closed();
	}

	/**
	 * The program's maximum award for an application.
	 *
	 * @param int $application_id Application ID.
	 * @return Money
	 */
	private function max_award( int $application_id ): Money {
		$program_id = $this->repository->program_id( $application_id );

		return new Money( absint( get_post_meta( $program_id, ProgramMeta::MAX_AWARD, true ) ) );
	}

	/**
	 * A 422 error with messages per field.
	 *
	 * @param array<string, string> $errors  Messages keyed by field name.
	 * @param string                $message Message for the whole form.
	 * @return WP_Error
	 */
	private function invalid( array $errors, string $message = '' ): WP_Error {
		return new WP_Error(
			'grant_portal_invalid',
			'' !== $message ? $message : __( 'Please fix the highlighted fields below.', 'grant-portal' ),
			array(
				'status' => 422,
				'errors' => $errors,
			)
		);
	}

	/**
	 * An error with an HTTP status.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
