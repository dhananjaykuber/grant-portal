<?php
/**
 * Emails to applicants about decisions.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Notifications;

use GrantPortal\Applications\ApplicationRepository;
use GrantPortal\Applications\DashboardPage;
use GrantPortal\Domain\ApplicationStatus;
use GrantPortal\Domain\Money;

/**
 * Emails the applicant when staff make a decision:
 *
 * - Awarded:        congratulations, with the amount.
 * - Needs revision: what to change, and a link to make the changes.
 * - Declined:       the outcome, with the reason if one was given.
 *
 * Listens to grant_portal_application_status_changed (fired by
 * Review\ReviewService), so it never needs to know how decisions are made.
 * Plain-text emails through wp_mail(), so any SMTP plugin can send them.
 */
final class DecisionEmails {

	/**
	 * Reads application data.
	 *
	 * @var ApplicationRepository
	 */
	private readonly ApplicationRepository $applications;

	/**
	 * Constructor.
	 *
	 * @param ApplicationRepository $applications Reads application data.
	 */
	public function __construct( ApplicationRepository $applications ) {
		$this->applications = $applications;
	}

	/**
	 * Hooks into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'grant_portal_application_status_changed', array( $this, 'send' ), 10, 4 );
	}

	/**
	 * Sends the email for a decision (other status changes send nothing).
	 *
	 * @param int               $application_id Application ID.
	 * @param ApplicationStatus $from           Previous status.
	 * @param ApplicationStatus $to             New status.
	 * @param string            $message        Message to the applicant ('' if none).
	 * @return void
	 */
	public function send( int $application_id, ApplicationStatus $from, ApplicationStatus $to, string $message ): void {
		$applicant = get_userdata( $this->applications->applicant_id( $application_id ) );

		if ( ! $applicant || ! is_email( $applicant->user_email ) ) {
			return;
		}

		$email = $this->build( $application_id, $to, $message, $applicant->display_name );

		if ( null === $email ) {
			return;
		}

		/**
		 * Filters a decision email before it is sent. Return null to skip it.
		 *
		 * @param array{subject: string, body: string}|null $email          Subject and plain-text body.
		 * @param int                                      $application_id Application ID.
		 * @param ApplicationStatus                        $to             New status.
		 */
		$email = apply_filters( 'grant_portal_decision_email', $email, $application_id, $to );

		if ( ! is_array( $email ) ) {
			return;
		}

		wp_mail( $applicant->user_email, $email['subject'], $email['body'] );
	}

	/**
	 * The subject and body for a decision, or null if it needs no email.
	 *
	 * @param int               $application_id Application ID.
	 * @param ApplicationStatus $to             New status.
	 * @param string            $message        Message from staff.
	 * @param string            $name           Applicant's name.
	 * @return array{subject: string, body: string}|null
	 */
	private function build( int $application_id, ApplicationStatus $to, string $message, string $name ): ?array {
		// Plain text: turn entities such as &#8217; back into characters.
		$plain   = static fn( string $text ): string => html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$project = $plain( $this->applications->project_title( $application_id ) );
		$program = $plain( get_the_title( $this->applications->program_id( $application_id ) ) );
		$site    = $plain( (string) get_bloginfo( 'name' ) );

		$lines = match ( $to ) {
			ApplicationStatus::Awarded       => array(
				/* translators: 1: Project title, 2: Program name. */
				'subject' => sprintf( __( 'Your application "%1$s" has been awarded', 'grant-portal' ), $project ),
				'intro'   => sprintf(
					/* translators: 1: Project title, 2: Program name, 3: Amount awarded. */
					__( 'Congratulations! Your application "%1$s" to %2$s has been awarded %3$s.', 'grant-portal' ),
					$project,
					$program,
					( new Money( $this->applications->awarded_amount( $application_id ) ) )->format()
				),
				'label'   => __( 'Message from the review team:', 'grant-portal' ),
				'next'    => __( 'We will be in touch about the next steps.', 'grant-portal' ),
			),
			ApplicationStatus::NeedsRevision => array(
				/* translators: %s: Project title. */
				'subject' => sprintf( __( 'Changes needed to your application "%s"', 'grant-portal' ), $project ),
				'intro'   => sprintf(
					/* translators: 1: Project title, 2: Program name. */
					__( 'The review team has asked for some changes to your application "%1$s" to %2$s.', 'grant-portal' ),
					$project,
					$program
				),
				'label'   => __( 'What to change:', 'grant-portal' ),
				'next'    => __( 'Please make the changes and submit your application again from your dashboard.', 'grant-portal' ),
			),
			ApplicationStatus::Declined      => array(
				/* translators: %s: Project title. */
				'subject' => sprintf( __( 'An update on your application "%s"', 'grant-portal' ), $project ),
				'intro'   => sprintf(
					/* translators: 1: Project title, 2: Program name. */
					__( 'Thank you for applying to %2$s. After careful review, we are unable to fund "%1$s" this time.', 'grant-portal' ),
					$project,
					$program
				),
				'label'   => __( 'Message from the review team:', 'grant-portal' ),
				'next'    => __( 'We encourage you to apply to future programs.', 'grant-portal' ),
			),
			default                          => null,
		};

		if ( null === $lines ) {
			return null;
		}

		$body = array(
			/* translators: %s: Applicant's name. */
			sprintf( __( 'Hello %s,', 'grant-portal' ), $name ),
			'',
			$lines['intro'],
		);

		if ( '' !== $message ) {
			array_push( $body, '', $lines['label'], $message );
		}

		array_push(
			$body,
			'',
			$lines['next'],
			/* translators: %s: Dashboard URL. */
			sprintf( __( 'Your dashboard: %s', 'grant-portal' ), DashboardPage::url() ),
			'',
			/* translators: %s: Site name. */
			sprintf( __( '— The %s team', 'grant-portal' ), $site )
		);

		return array(
			'subject' => '[' . $site . '] ' . $lines['subject'],
			'body'    => implode( "\n", $body ),
		);
	}
}
