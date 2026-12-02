<?php
/**
 * Review rules.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Review;

use GrantPortal\Applications\ApplicationRepository;
use GrantPortal\Awards\AwardService;
use GrantPortal\Database\Lock;
use GrantPortal\Applications\ApplicationService;
use GrantPortal\Applications\FormSchema;
use GrantPortal\Domain\ApplicationStatus;
use GrantPortal\Domain\Money;
use GrantPortal\Meta\ApplicationMeta;
use GrantPortal\Meta\ProgramMeta;
use GrantPortal\PostTypes\Application;
use GrantPortal\PostTypes\Program;
use GrantPortal\Users\Roles;
use WP_Error;

/**
 * The rules for reviewing applications:
 *
 * - queue():          every submitted application (never drafts), for reviewers.
 * - detail():         one application with its answers, documents, scores and notes.
 * - save_score():     each reviewer scores once per application (and can update it),
 *                     until it is awarded or declined. Everyone sees all scores.
 * - add_note():       internal notes, never shown to applicants.
 * - change_status():  Start review (reviewers), Request changes and Decline (managers).
 * - award():          Award (managers): takes the amount from the program's budget.
 *                     Every status change is checked with ApplicationStatus::can_transition_to()
 *                     and recorded as a system note.
 *
 * Scores and decisions run under a lock on the application (Database\Lock):
 * if two people act at the same moment, the second waits, re-reads the
 * status, and is refused if the first already changed it. Such errors carry
 * 'stale' => true, so the screen can reload the application.
 *
 * Errors are WP_Error with an HTTP status, ready for the REST API.
 */
final class ReviewService {

	/**
	 * Reads application data.
	 *
	 * @var ApplicationRepository
	 */
	private readonly ApplicationRepository $applications;

	/**
	 * Formats an application's answers and documents.
	 *
	 * @var ApplicationService
	 */
	private readonly ApplicationService $application_service;

	/**
	 * Reviewers' scores.
	 *
	 * @var ScoreRepository
	 */
	private readonly ScoreRepository $scores;

	/**
	 * Internal notes.
	 *
	 * @var NoteRepository
	 */
	private readonly NoteRepository $notes;

	/**
	 * Form steps and field labels.
	 *
	 * @var FormSchema
	 */
	private readonly FormSchema $schema;

	/**
	 * Program budgets and awards.
	 *
	 * @var AwardService
	 */
	private readonly AwardService $awards;

	/**
	 * One change per application at a time.
	 *
	 * @var Lock
	 */
	private readonly Lock $lock;

	/**
	 * Constructor.
	 *
	 * @param ApplicationRepository $applications        Reads application data.
	 * @param ApplicationService    $application_service Formats answers and documents.
	 * @param ScoreRepository       $scores              Reviewers' scores.
	 * @param NoteRepository        $notes               Internal notes.
	 * @param FormSchema            $schema              Form steps and labels.
	 * @param AwardService          $awards              Program budgets and awards.
	 * @param Lock                  $lock                Database locks.
	 */
	public function __construct( ApplicationRepository $applications, ApplicationService $application_service, ScoreRepository $scores, NoteRepository $notes, FormSchema $schema, AwardService $awards, Lock $lock ) {
		$this->applications        = $applications;
		$this->application_service = $application_service;
		$this->scores              = $scores;
		$this->notes               = $notes;
		$this->schema              = $schema;
		$this->awards              = $awards;
		$this->lock                = $lock;
	}

	/**
	 * Hooks into WordPress: history notes and clean-up.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'grant_portal_application_submitted', array( $this, 'note_submitted' ) );
		add_action( 'before_delete_post', array( $this, 'delete_review_data' ) );
	}

	/**
	 * The actions staff can take, the status each leads to, and who may use it.
	 *
	 * @return array<string, array{label: string, status: ApplicationStatus, capability: string, message: string}>
	 *         message: 'none', 'optional' or 'required' (message to the applicant).
	 */
	public function actions(): array {
		return array(
			'start_review'    => array(
				'label'      => __( 'Start review', 'grant-portal' ),
				'status'     => ApplicationStatus::UnderReview,
				'capability' => Roles::CAP_REVIEW,
				'message'    => 'none',
			),
			'award'           => array(
				'label'      => __( 'Award', 'grant-portal' ),
				'status'     => ApplicationStatus::Awarded,
				'capability' => Roles::CAP_AWARD,
				'message'    => 'optional',
			),
			'request_changes' => array(
				'label'      => __( 'Request changes', 'grant-portal' ),
				'status'     => ApplicationStatus::NeedsRevision,
				'capability' => Roles::CAP_AWARD,
				'message'    => 'required',
			),
			'decline'         => array(
				'label'      => __( 'Decline', 'grant-portal' ),
				'status'     => ApplicationStatus::Declined,
				'capability' => Roles::CAP_AWARD,
				'message'    => 'optional',
			),
		);
	}

	/**
	 * Sort options for the queue.
	 *
	 * @var string[]
	 */
	public const SORTABLE = array( 'submitted', 'requested', 'score', 'title' );

	/**
	 * One page of the queue, plus what the screen needs around it:
	 * totals for paging, counts per status, and the filter options.
	 *
	 * @param int                  $user_id Current user ID.
	 * @param array<string, mixed> $query   page, per_page, search, programs, statuses, orderby, order.
	 * @return array<string, mixed>
	 */
	public function queue( int $user_id, array $query ): array {
		$found = $this->applications->search_reviewable(
			array(
				'page'     => max( 1, (int) ( $query['page'] ?? 1 ) ),
				'per_page' => min( 100, max( 1, (int) ( $query['per_page'] ?? 20 ) ) ),
				'search'   => trim( (string) ( $query['search'] ?? '' ) ),
				'programs' => array_map( 'intval', (array) ( $query['programs'] ?? array() ) ),
				'statuses' => array_map( 'strval', (array) ( $query['statuses'] ?? array() ) ),
				'orderby'  => in_array( $query['orderby'] ?? '', self::SORTABLE, true ) ? (string) $query['orderby'] : 'submitted',
				'order'    => 'asc' === ( $query['order'] ?? '' ) ? 'asc' : 'desc',
			)
		);

		// The current user's own scores for this page: one query.
		$mine = $this->scores->totals_by_reviewer( $user_id, $found['ids'] );

		return array(
			'items'    => array_map( fn( int $id ): array => $this->queue_row( $id, $mine[ $id ] ?? null ), $found['ids'] ),
			'total'    => $found['total'],
			'pages'    => $found['pages'],
			'counts'   => $this->applications->count_by_status(),
			'programs' => $this->program_options(),
			'statuses' => array_map(
				static fn( string $status ): array => array(
					'value' => $status,
					'label' => ApplicationStatus::from( $status )->label(),
				),
				ApplicationRepository::reviewable_statuses()
			),
		);
	}

	/**
	 * One row of the queue. Uses only post data and meta, which
	 * search_reviewable() has already loaded: no extra queries.
	 *
	 * @param int        $id   Application ID.
	 * @param float|null $mine The current user's total, if they scored it.
	 * @return array<string, mixed>
	 */
	private function queue_row( int $id, ?float $mine ): array {
		$status     = $this->applications->status( $id ) ?? ApplicationStatus::Submitted;
		$program_id = $this->applications->program_id( $id );
		$requested  = new Money( $this->applications->requested_amount( $id ) );
		$submitted  = $this->applications->submitted_at( $id );
		$average    = $this->applications->review_average( $id );
		$awarded    = $this->applications->awarded_amount( $id );
		$started    = $this->applications->review_started( $id );

		return array(
			'id'                => $id,
			'title'             => $this->title( $id ),
			'organisation'      => (string) get_post_meta( $id, ApplicationMeta::key( 'org_name' ), true ),
			'applicant'         => $this->user_name( $this->applications->applicant_id( $id ) ),
			'program'           => array(
				'id'    => $program_id,
				'title' => get_the_title( $program_id ),
			),
			'requested'         => array(
				'amount'    => $requested->amount(),
				'formatted' => $requested->format(),
			),
			'submitted'         => array(
				'date'      => $submitted,
				'formatted' => $this->format_date( $submitted, false ),
			),
			'status'            => $status->value,
			'status_label'      => $status->label(),
			'awarded'           => $awarded > 0 ? ( new Money( $awarded ) )->format() : null,
			'review_started_by' => null === $started ? null : $this->user_name( $started['user_id'] ),
			'score'             => array(
				'average' => $average['average'],
				'count'   => $average['count'],
				'mine'    => $mine,
			),
		);
	}

	/**
	 * Every program, for the queue's Program filter.
	 *
	 * @return array<int, array{value: int, label: string}>
	 */
	private function program_options(): array {
		$programs = get_posts(
			array(
				'post_type'      => Program::POST_TYPE,
				'post_status'    => array( 'publish', 'private', 'draft' ),
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Programs are few; this fills the filter dropdown.
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		return array_map(
			static fn( \WP_Post $program ): array => array(
				'value' => $program->ID,
				'label' => $program->post_title,
			),
			$programs
		);
	}

	/**
	 * Everything the workspace shows about one application.
	 *
	 * @param int $user_id        Current user ID.
	 * @param int $application_id Application ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function detail( int $user_id, int $application_id ): array|WP_Error {
		$error = $this->check_reviewable( $application_id );

		if ( null !== $error ) {
			return $error;
		}

		$status     = $this->applications->status( $application_id ) ?? ApplicationStatus::Submitted;
		$program_id = $this->applications->program_id( $application_id );
		$applicant  = get_userdata( $this->applications->applicant_id( $application_id ) );
		$requested  = new Money( $this->applications->requested_amount( $application_id ) );
		$max_award  = new Money( absint( get_post_meta( $program_id, ProgramMeta::MAX_AWARD, true ) ) );
		$reviews    = $this->reviews( $application_id );
		$mine       = $this->my_review( $application_id, $user_id );
		$award      = $this->awards->award_for( $application_id );
		$started    = $this->applications->review_started( $application_id );

		return array(
			'id'               => $application_id,
			'title'            => $this->title( $application_id ),
			'status'           => $status->value,
			'status_label'     => $status->label(),
			'applicant'        => array(
				'name'  => $applicant ? $applicant->display_name : '',
				'email' => $applicant ? $applicant->user_email : '',
			),
			'program'          => array(
				'id'        => $program_id,
				'title'     => get_the_title( $program_id ),
				'url'       => (string) get_permalink( $program_id ),
				'max_award' => $max_award->format(),
			),
			'requested'        => $requested->format(),
			'requested_amount' => $requested->amount(),
			'submitted'        => $this->format_date( $this->applications->submitted_at( $application_id ) ),
			'award'            => null === $award ? null : array(
				'amount'    => $award['amount'],
				'formatted' => ( new Money( $award['amount'] ) )->format(),
				'by'        => $this->user_name( $award['awarded_by'] ),
				'date'      => $this->format_date( $award['created_at'] ),
			),
			'budget'           => $this->awards->budget( $program_id )->to_array(),
			'review_started'   => null === $started ? null : array(
				'by'   => $this->user_name( $started['user_id'] ),
				'date' => $this->format_date( $started['at'] ),
			),
			'steps'            => $this->steps(),
			'values'           => $this->application_service->to_array( $application_id )['values'],
			'feedback'         => $this->applications->feedback( $application_id ),
			'rubric'           => Rubric::for_program( $program_id )->to_array(),
			'can_score'        => $this->can_score( $status ),
			'my_scores'        => $mine['scores'] ?? null,
			'reviews'          => $reviews,
			'average'          => $reviews ? round( array_sum( array_column( $reviews, 'total' ) ) / count( $reviews ), 1 ) : null,
			'notes'            => $this->notes_for( $application_id ),
			'actions'          => $this->allowed_actions( $user_id, $status ),
		);
	}

	/**
	 * Saves the current user's scores.
	 *
	 * @param int                  $user_id        Reviewer's user ID.
	 * @param int                  $application_id Application ID.
	 * @param array<string, mixed> $input          Score per criterion.
	 * @return array<string, mixed>|WP_Error The updated detail().
	 */
	public function save_score( int $user_id, int $application_id, array $input ): array|WP_Error {
		return $this->locked( $application_id, fn() => $this->save_score_now( $user_id, $application_id, $input ) );
	}

	/**
	 * Saves the scores (called while holding the application's lock).
	 *
	 * @param int                  $user_id        Reviewer's user ID.
	 * @param int                  $application_id Application ID.
	 * @param array<string, mixed> $input          Score per criterion.
	 * @return array<string, mixed>|WP_Error
	 */
	private function save_score_now( int $user_id, int $application_id, array $input ): array|WP_Error {
		$error = $this->check_reviewable( $application_id );

		if ( null !== $error ) {
			return $error;
		}

		$status = $this->applications->status( $application_id ) ?? ApplicationStatus::Submitted;

		if ( ! $this->can_score( $status ) ) {
			return new WP_Error(
				'grant_portal_locked',
				__( 'Scores cannot be changed once a decision has been made.', 'grant-portal' ),
				array(
					'status' => 409,
					'stale'  => true,
				)
			);
		}

		$rubric = Rubric::for_program( $this->applications->program_id( $application_id ) );
		$scores = $rubric->clean( $input );
		$errors = $rubric->validate( $scores );

		if ( $errors ) {
			return new WP_Error(
				'grant_portal_invalid',
				__( 'Please score every criterion.', 'grant-portal' ),
				array(
					'status' => 422,
					'errors' => $errors,
				)
			);
		}

		$this->scores->save( $application_id, $user_id, $scores, $rubric->total( $scores ) );
		$this->refresh_average( $application_id );

		return $this->detail( $user_id, $application_id );
	}

	/**
	 * Adds an internal note.
	 *
	 * @param int    $user_id        Author's user ID.
	 * @param int    $application_id Application ID.
	 * @param string $body           Note text.
	 * @return array<string, mixed>|WP_Error The application's notes.
	 */
	public function add_note( int $user_id, int $application_id, string $body ): array|WP_Error {
		$error = $this->check_reviewable( $application_id );

		if ( null !== $error ) {
			return $error;
		}

		$body = trim( sanitize_textarea_field( $body ) );

		if ( '' === $body || mb_strlen( $body ) > 5000 ) {
			return new WP_Error(
				'grant_portal_invalid',
				__( 'Please write a note of up to 5,000 characters.', 'grant-portal' ),
				array(
					'status' => 422,
					'errors' => array( 'body' => __( 'Please write a note of up to 5,000 characters.', 'grant-portal' ) ),
				)
			);
		}

		$this->notes->add( $application_id, $user_id, $body );

		return array( 'notes' => $this->notes_for( $application_id ) );
	}

	/**
	 * Moves the application to a new status (Start review, Request changes, Decline).
	 *
	 * @param int    $user_id        Current user ID.
	 * @param int    $application_id Application ID.
	 * @param string $action         Key from actions().
	 * @param string $message        Message to the applicant (for Request changes / Decline).
	 * @return array<string, mixed>|WP_Error The updated detail().
	 */
	public function change_status( int $user_id, int $application_id, string $action, string $message = '' ): array|WP_Error {
		if ( 'award' === $action ) {
			return new WP_Error( 'grant_portal_use_award', __( 'Awards need an amount. Use the award endpoint.', 'grant-portal' ), array( 'status' => 400 ) );
		}

		return $this->locked( $application_id, fn() => $this->change_status_now( $user_id, $application_id, $action, $message ) );
	}

	/**
	 * Changes the status (called while holding the application's lock).
	 *
	 * @param int    $user_id        Current user ID.
	 * @param int    $application_id Application ID.
	 * @param string $action         Key from actions().
	 * @param string $message        Message to the applicant.
	 * @return array<string, mixed>|WP_Error
	 */
	private function change_status_now( int $user_id, int $application_id, string $action, string $message ): array|WP_Error {
		$checked = $this->check_action( $user_id, $application_id, $action );

		if ( is_wp_error( $checked ) ) {
			return $checked;
		}

		[ $current, $definition ] = $checked;

		$message = trim( sanitize_textarea_field( $message ) );

		if ( 'required' === $definition['message'] && '' === $message ) {
			return new WP_Error(
				'grant_portal_invalid',
				__( 'Please tell the applicant what to change.', 'grant-portal' ),
				array(
					'status' => 422,
					'errors' => array( 'message' => __( 'Please tell the applicant what to change.', 'grant-portal' ) ),
				)
			);
		}

		$this->record_change( $user_id, $application_id, $current, $definition, $message );

		return $this->detail( $user_id, $application_id );
	}

	/**
	 * Awards the application: takes the amount from its program's budget,
	 * then moves it to Awarded.
	 *
	 * @param int    $user_id        Current user ID.
	 * @param int    $application_id Application ID.
	 * @param int    $amount         Whole rupees.
	 * @param string $message        Optional message to the applicant.
	 * @return array<string, mixed>|WP_Error The updated detail().
	 */
	public function award( int $user_id, int $application_id, int $amount, string $message = '' ): array|WP_Error {
		return $this->locked( $application_id, fn() => $this->award_now( $user_id, $application_id, $amount, $message ) );
	}

	/**
	 * Awards the application (called while holding the application's lock).
	 *
	 * @param int    $user_id        Current user ID.
	 * @param int    $application_id Application ID.
	 * @param int    $amount         Whole rupees.
	 * @param string $message        Optional message to the applicant.
	 * @return array<string, mixed>|WP_Error
	 */
	private function award_now( int $user_id, int $application_id, int $amount, string $message ): array|WP_Error {
		$checked = $this->check_action( $user_id, $application_id, 'award' );

		if ( is_wp_error( $checked ) ) {
			return $checked;
		}

		[ $current, $definition ] = $checked;

		$taken = $this->awards->take_from_budget( $application_id, $this->applications->program_id( $application_id ), $amount, $user_id );

		if ( is_wp_error( $taken ) ) {
			return $taken;
		}

		$this->applications->save_awarded_amount( $application_id, $amount );

		$this->record_change(
			$user_id,
			$application_id,
			$current,
			$definition,
			trim( sanitize_textarea_field( $message ) ),
			/* translators: %s: Amount awarded. */
			sprintf( __( 'Amount awarded: %s', 'grant-portal' ), ( new Money( $amount ) )->format() )
		);

		return $this->detail( $user_id, $application_id );
	}

	/**
	 * Runs a change while holding the application's lock.
	 *
	 * @param int                                         $application_id Application ID.
	 * @param callable(): (array<string, mixed>|WP_Error) $change         The change.
	 * @return array<string, mixed>|WP_Error
	 */
	private function locked( int $application_id, callable $change ): array|WP_Error {
		return $this->lock->run( 'application_' . $application_id, $change );
	}

	/**
	 * Checks that this user may take this action on this application now.
	 *
	 * @param int    $user_id        Current user ID.
	 * @param int    $application_id Application ID.
	 * @param string $action         Key from actions().
	 * @return array{0: ApplicationStatus, 1: array<string, mixed>}|WP_Error Current status and the action.
	 */
	private function check_action( int $user_id, int $application_id, string $action ): array|WP_Error {
		$error = $this->check_reviewable( $application_id );

		if ( null !== $error ) {
			return $error;
		}

		$definition = $this->actions()[ $action ] ?? null;

		if ( null === $definition ) {
			return new WP_Error( 'grant_portal_unknown_action', __( 'Unknown action.', 'grant-portal' ), array( 'status' => 400 ) );
		}

		if ( ! user_can( $user_id, $definition['capability'] ) ) {
			return new WP_Error( 'grant_portal_forbidden', __( 'You are not allowed to do this.', 'grant-portal' ), array( 'status' => 403 ) );
		}

		$current = $this->applications->status( $application_id ) ?? ApplicationStatus::Submitted;
		$target  = $definition['status'];

		if ( ! $current->can_transition_to( $target ) ) {
			return new WP_Error(
				'grant_portal_invalid_transition',
				/* translators: 1: Current status, 2: Status it cannot move to. */
				sprintf( __( 'This application is now "%1$s", so it cannot be moved to "%2$s".', 'grant-portal' ), $current->label(), $target->label() ),
				array(
					'status' => 409,
					'stale'  => true,
				)
			);
		}

		return array( $current, $definition );
	}

	/**
	 * Saves a status change: the new status, the message to the applicant,
	 * a history note, and the grant_portal_application_status_changed action.
	 *
	 * @param int                  $user_id        Staff member.
	 * @param int                  $application_id Application ID.
	 * @param ApplicationStatus    $current        Status before.
	 * @param array<string, mixed> $definition     The action (from actions()).
	 * @param string               $message        Message to the applicant ('' if none).
	 * @param string               $extra          Extra history line (e.g. the amount).
	 * @return void
	 */
	private function record_change( int $user_id, int $application_id, ApplicationStatus $current, array $definition, string $message, string $extra = '' ): void {
		$target = $definition['status'];

		$this->applications->set_status( $application_id, $target );
		$this->applications->save_status_changed_by( $application_id, $user_id );

		if ( ApplicationStatus::UnderReview === $target ) {
			$this->applications->save_review_started( $application_id, $user_id );
		}

		if ( 'none' !== $definition['message'] ) {
			$this->applications->save_feedback( $application_id, $message );
		}

		$history = sprintf(
			/* translators: 1: Staff member's name, 2: New status. */
			__( '%1$s changed the status to "%2$s".', 'grant-portal' ),
			$this->user_name( $user_id ),
			$target->label()
		);

		if ( '' !== $extra ) {
			$history .= "\n" . $extra;
		}

		if ( '' !== $message ) {
			/* translators: %s: Message sent to the applicant. */
			$history .= "\n" . sprintf( __( 'Message to the applicant: %s', 'grant-portal' ), $message );
		}

		$this->notes->add( $application_id, $user_id, $history, true );

		/**
		 * Fires after staff change an application's status (e.g. to email the applicant).
		 *
		 * @param int               $application_id Application ID.
		 * @param ApplicationStatus $from           Previous status.
		 * @param ApplicationStatus $to             New status.
		 * @param string            $message        Message to the applicant ('' if none).
		 * @param int               $user_id        Staff member who made the change.
		 */
		do_action( 'grant_portal_application_status_changed', $application_id, $current, $target, $message, $user_id );
	}

	/**
	 * Recalculates the application's saved average score and review count,
	 * which the queue sorts by.
	 *
	 * @param int $application_id Application ID.
	 * @return void
	 */
	public function refresh_average( int $application_id ): void {
		$average = $this->scores->average_for( $application_id );

		$this->applications->save_review_average( $application_id, $average['average'], $average['count'] );
	}

	/**
	 * Records submissions (and resubmissions) in the history.
	 *
	 * @param int $application_id Application ID.
	 * @return void
	 */
	public function note_submitted( int $application_id ): void {
		$this->notes->add( $application_id, 0, __( 'The applicant submitted the application.', 'grant-portal' ), true );

		// The applicant changed the status, not staff.
		$this->applications->save_status_changed_by( $application_id, 0 );
	}

	/**
	 * Deletes an application's scores and notes when it is deleted.
	 *
	 * @param int $post_id Post being deleted.
	 * @return void
	 */
	public function delete_review_data( int $post_id ): void {
		if ( Application::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		$this->scores->delete_for_application( $post_id );
		$this->notes->delete_for_application( $post_id );
		$this->awards->delete_for_application( $post_id );
	}

	/**
	 * Null if staff may review it (it exists and is not a draft), otherwise "not found".
	 *
	 * @param int $application_id Application ID.
	 * @return WP_Error|null
	 */
	private function check_reviewable( int $application_id ): ?WP_Error {
		$status = $this->applications->exists( $application_id ) ? $this->applications->status( $application_id ) : null;

		if ( null === $status || ApplicationStatus::Draft === $status ) {
			return new WP_Error( 'grant_portal_not_found', __( 'Application not found.', 'grant-portal' ), array( 'status' => 404 ) );
		}

		return null;
	}

	/**
	 * Scores can change until a decision is made (awarded or declined).
	 *
	 * @param ApplicationStatus $status Current status.
	 * @return bool
	 */
	private function can_score( ApplicationStatus $status ): bool {
		return ! $status->is_final();
	}

	/**
	 * The actions this user can take now.
	 *
	 * @param int               $user_id User ID.
	 * @param ApplicationStatus $status  Current status.
	 * @return array<int, array{key: string, label: string, message: string}>
	 */
	private function allowed_actions( int $user_id, ApplicationStatus $status ): array {
		$allowed = array();

		foreach ( $this->actions() as $key => $definition ) {
			if ( user_can( $user_id, $definition['capability'] ) && $status->can_transition_to( $definition['status'] ) ) {
				$allowed[] = array(
					'key'     => $key,
					'label'   => $definition['label'],
					'message' => $definition['message'],
				);
			}
		}

		return $allowed;
	}

	/**
	 * Every reviewer's scores, with their names.
	 *
	 * @param int $application_id Application ID.
	 * @return array<int, array<string, mixed>>
	 */
	private function reviews( int $application_id ): array {
		return array_map(
			fn( array $review ): array => array(
				'reviewer' => $this->user_name( $review['reviewer_id'] ),
				'scores'   => $review['scores'],
				'total'    => $review['total'],
				'updated'  => $this->format_date( $review['updated_at'] ),
			),
			$this->scores->for_application( $application_id )
		);
	}

	/**
	 * The current user's own review, if they have scored it.
	 *
	 * @param int $application_id Application ID.
	 * @param int $user_id        User ID.
	 * @return array<string, mixed>|null
	 */
	private function my_review( int $application_id, int $user_id ): ?array {
		foreach ( $this->scores->for_application( $application_id ) as $review ) {
			if ( $review['reviewer_id'] === $user_id ) {
				return $review;
			}
		}

		return null;
	}

	/**
	 * Notes with author names and readable dates.
	 *
	 * @param int $application_id Application ID.
	 * @return array<int, array<string, mixed>>
	 */
	private function notes_for( int $application_id ): array {
		return array_map(
			fn( array $note ): array => array(
				'id'        => $note['id'],
				'author'    => $note['author_id'] ? $this->user_name( $note['author_id'] ) : __( 'System', 'grant-portal' ),
				'body'      => $note['body'],
				'is_system' => $note['is_system'],
				'created'   => $this->format_date( $note['created_at'] ),
			),
			$this->notes->for_application( $application_id )
		);
	}

	/**
	 * Form steps with each field's label and type, so the workspace can
	 * show the answers in the same order as the applicant saw them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function steps(): array {
		$steps = array();

		foreach ( $this->schema->steps() as $key => $step ) {
			$fields = array();

			foreach ( $step['fields'] as $name => $field ) {
				$fields[] = array(
					'name'    => $name,
					'label'   => $field['label'],
					'type'    => $field['type'],
					'options' => $field['options'] ?? null,
				);
			}

			if ( $fields ) {
				$steps[] = array(
					'key'    => $key,
					'label'  => $step['label'],
					'fields' => $fields,
				);
			}
		}

		return $steps;
	}

	/**
	 * Project title, or a placeholder.
	 *
	 * @param int $application_id Application ID.
	 * @return string
	 */
	private function title( int $application_id ): string {
		$title = $this->applications->project_title( $application_id );

		return '' !== $title ? $title : __( 'Untitled application', 'grant-portal' );
	}

	/**
	 * A user's display name ('' if the user no longer exists).
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private function user_name( int $user_id ): string {
		$user = get_userdata( $user_id );

		return $user ? $user->display_name : '';
	}

	/**
	 * A stored "Y-m-d H:i:s" (site time) date, in the site's formats.
	 *
	 * @param string $date      Stored date.
	 * @param bool   $with_time Whether to include the time.
	 * @return string
	 */
	private function format_date( string $date, bool $with_time = true ): string {
		if ( '' === $date ) {
			return '';
		}

		$format = (string) get_option( 'date_format' ) . ( $with_time ? ', ' . get_option( 'time_format' ) : '' );

		return (string) wp_date( $format, (int) strtotime( get_gmt_from_date( $date ) . ' UTC' ) );
	}
}
