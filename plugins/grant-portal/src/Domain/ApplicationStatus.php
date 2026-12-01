<?php
/**
 * Application status enum.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Domain;

/**
 * Every status an application can be in, and the allowed changes between them.
 *
 *     Draft ──► Submitted ──► UnderReview ──┬──► Awarded   (final)
 *                   ▲                       ├──► Declined  (final)
 *                   └──── NeedsRevision ◄───┘
 *
 * The string value is the post status saved in the database.
 * Post status keys must be 20 characters or less.
 */
enum ApplicationStatus: string {

	case Draft         = 'gp_draft';
	case Submitted     = 'gp_submitted';
	case UnderReview   = 'gp_under_review';
	case NeedsRevision = 'gp_needs_revision';
	case Awarded       = 'gp_awarded';
	case Declined      = 'gp_declined';

	/**
	 * Human-readable name, e.g. "Under review".
	 *
	 * @return string
	 */
	public function label(): string {
		return match ( $this ) {
			self::Draft         => __( 'Draft', 'grant-portal' ),
			self::Submitted     => __( 'Submitted', 'grant-portal' ),
			self::UnderReview   => __( 'Under review', 'grant-portal' ),
			self::NeedsRevision => __( 'Needs revision', 'grant-portal' ),
			self::Awarded       => __( 'Awarded', 'grant-portal' ),
			self::Declined      => __( 'Declined', 'grant-portal' ),
		};
	}

	/**
	 * Singular/plural label for status counts in wp-admin,
	 * e.g. "Submitted (1)" / "Submitted (3)".
	 *
	 * @return array<string|int, string|null>
	 */
	public function label_count(): array {
		return match ( $this ) {
			/* translators: %s: Number of applications. */
			self::Draft         => _n_noop( 'Draft <span class="count">(%s)</span>', 'Draft <span class="count">(%s)</span>', 'grant-portal' ),
			/* translators: %s: Number of applications. */
			self::Submitted     => _n_noop( 'Submitted <span class="count">(%s)</span>', 'Submitted <span class="count">(%s)</span>', 'grant-portal' ),
			/* translators: %s: Number of applications. */
			self::UnderReview   => _n_noop( 'Under review <span class="count">(%s)</span>', 'Under review <span class="count">(%s)</span>', 'grant-portal' ),
			/* translators: %s: Number of applications. */
			self::NeedsRevision => _n_noop( 'Needs revision <span class="count">(%s)</span>', 'Needs revision <span class="count">(%s)</span>', 'grant-portal' ),
			/* translators: %s: Number of applications. */
			self::Awarded       => _n_noop( 'Awarded <span class="count">(%s)</span>', 'Awarded <span class="count">(%s)</span>', 'grant-portal' ),
			/* translators: %s: Number of applications. */
			self::Declined      => _n_noop( 'Declined <span class="count">(%s)</span>', 'Declined <span class="count">(%s)</span>', 'grant-portal' ),
		};
	}

	/**
	 * Statuses this one is allowed to change to.
	 *
	 * @return self[]
	 */
	public function allowed_transitions(): array {
		return match ( $this ) {
			self::Draft         => array( self::Submitted ),
			self::Submitted     => array( self::UnderReview ),
			self::UnderReview   => array( self::NeedsRevision, self::Awarded, self::Declined ),
			self::NeedsRevision => array( self::Submitted ),
			self::Awarded,
			self::Declined      => array(),
		};
	}

	/**
	 * Whether this status may change to $next.
	 *
	 * @param self $next The status to change to.
	 * @return bool
	 */
	public function can_transition_to( self $next ): bool {
		return in_array( $next, $this->allowed_transitions(), true );
	}

	/**
	 * Whether this is a final status that can never change.
	 *
	 * @return bool
	 */
	public function is_final(): bool {
		return array() === $this->allowed_transitions();
	}

	/**
	 * Whether the applicant can still edit the application.
	 *
	 * @return bool
	 */
	public function is_editable_by_applicant(): bool {
		return self::Draft === $this || self::NeedsRevision === $this;
	}
}
