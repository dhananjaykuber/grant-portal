<?php
/**
 * Application meta fields.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Meta;

use GrantPortal\Applications\FormSchema;
use GrantPortal\PostTypes\Application;

/**
 * Registers the fields stored on each application.
 *
 * - One meta key per form field, taken from FormSchema: "summary" => "_gp_summary".
 * - A few keys the system fills in itself (program, requested total, submit time).
 *
 * Values are cleaned and checked by Applications\ApplicationValidator
 * before they are saved; this class only declares the keys and types.
 */
final class ApplicationMeta {

	/**
	 * Prefix of every application meta key.
	 *
	 * @var string
	 */
	public const PREFIX = '_gp_';

	/**
	 * ID of the program this application is for.
	 *
	 * @var string
	 */
	public const PROGRAM_ID = '_gp_program_id';

	/**
	 * Budget total in whole rupees, always calculated on the server.
	 *
	 * @var string
	 */
	public const REQUESTED_AMOUNT = '_gp_requested_amount';

	/**
	 * When the application was submitted, "Y-m-d H:i:s" in the site's timezone.
	 *
	 * @var string
	 */
	public const SUBMITTED_AT = '_gp_submitted_at';

	/**
	 * Message from staff to the applicant, e.g. what to change (Needs revision)
	 * or why it was declined. Shown on the applicant's dashboard and form.
	 *
	 * @var string
	 */
	public const FEEDBACK = '_gp_feedback';

	/**
	 * Average of all reviewers' totals (out of 100). Kept up to date by
	 * Review\ReviewService, so the queue can sort by score in the database.
	 *
	 * @var string
	 */
	public const AVERAGE_SCORE = '_gp_average_score';

	/**
	 * Number of reviews, kept with AVERAGE_SCORE.
	 *
	 * @var string
	 */
	public const REVIEW_COUNT = '_gp_review_count';

	/**
	 * Amount awarded, in whole rupees. A copy of the row in the awards
	 * table (the ledger), kept on the post for quick display in lists.
	 *
	 * @var string
	 */
	public const AWARDED_AMOUNT = '_gp_awarded_amount';

	/**
	 * Staff member who started the review (user ID), and when.
	 *
	 * @var string
	 */
	public const REVIEW_STARTED_BY = '_gp_review_started_by';

	/**
	 * When the review was started ("Y-m-d H:i:s", site time).
	 *
	 * @var string
	 */
	public const REVIEW_STARTED_AT = '_gp_review_started_at';

	/**
	 * Staff member who last changed the status (user ID), so open screens
	 * can say who made the change.
	 *
	 * @var string
	 */
	public const STATUS_CHANGED_BY = '_gp_status_changed_by';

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
	 * Meta key for a form field: "summary" => "_gp_summary".
	 *
	 * @param string $field Field name from FormSchema.
	 * @return string
	 */
	public static function key( string $field ): string {
		return self::PREFIX . $field;
	}

	/**
	 * Hooks the meta registration into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
	}

	/**
	 * Registers every application field.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		$this->register_key( self::PROGRAM_ID, 'integer', __( 'Program this application is for.', 'grant-portal' ) );
		$this->register_key( self::REQUESTED_AMOUNT, 'integer', __( 'Total amount requested, in rupees.', 'grant-portal' ) );
		$this->register_key( self::SUBMITTED_AT, 'string', __( 'When the application was submitted.', 'grant-portal' ) );
		$this->register_key( self::FEEDBACK, 'string', __( 'Message from staff to the applicant.', 'grant-portal' ) );
		$this->register_key( self::AVERAGE_SCORE, 'number', __( 'Average review score, out of 100.', 'grant-portal' ) );
		$this->register_key( self::REVIEW_COUNT, 'integer', __( 'Number of reviews.', 'grant-portal' ) );
		$this->register_key( self::AWARDED_AMOUNT, 'integer', __( 'Amount awarded, in rupees.', 'grant-portal' ) );
		$this->register_key( self::REVIEW_STARTED_BY, 'integer', __( 'Staff member who started the review.', 'grant-portal' ) );
		$this->register_key( self::REVIEW_STARTED_AT, 'string', __( 'When the review was started.', 'grant-portal' ) );
		$this->register_key( self::STATUS_CHANGED_BY, 'integer', __( 'Staff member who last changed the status.', 'grant-portal' ) );

		foreach ( $this->schema->fields() as $name => $field ) {
			$this->register_key( self::key( $name ), $this->meta_type( (string) $field['type'] ), (string) $field['label'] );
		}
	}

	/**
	 * Only users who can edit the application can change its fields.
	 *
	 * @param bool   $allowed  Whether the user can edit the field (ignored).
	 * @param string $meta_key Meta key being edited.
	 * @param int    $post_id  Application ID.
	 * @return bool
	 */
	public function can_edit( $allowed, $meta_key, $post_id ): bool {
		return current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * Registers one meta key.
	 *
	 * @param string $key         Meta key.
	 * @param string $type        string, integer, boolean or array.
	 * @param string $description Description.
	 * @return void
	 */
	private function register_key( string $key, string $type, string $description ): void {
		register_post_meta(
			Application::POST_TYPE,
			$key,
			array(
				'type'          => $type,
				'description'   => $description,
				'single'        => true,
				'auth_callback' => array( $this, 'can_edit' ),
			)
		);
	}

	/**
	 * Meta type for a form field type.
	 *
	 * @param string $field_type Field type from FormSchema.
	 * @return string
	 */
	private function meta_type( string $field_type ): string {
		return match ( $field_type ) {
			'number'   => 'integer',
			'checkbox' => 'boolean',
			'budget'   => 'array',
			'file'     => 'object',
			default    => 'string',
		};
	}
}
