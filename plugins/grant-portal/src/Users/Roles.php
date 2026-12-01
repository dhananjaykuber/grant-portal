<?php
/**
 * User roles and capabilities.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Users;

/**
 * Creates the Grant Portal roles and decides what each one can do.
 *
 * | Role            | Programs        | Applications                 |
 * |-----------------|-----------------|------------------------------|
 * | Applicant       | view (public)   | submit their own (front end) |
 * | Reviewer        | -               | read and review all          |
 * | Program Manager | create, manage  | read, review, award, delete  |
 * | Administrator   | everything      | everything                   |
 *
 * Roles are saved in the database, so they are created once, on activation.
 */
final class Roles {

	/**
	 * Applicant role key.
	 *
	 * @var string
	 */
	public const APPLICANT = 'gp_applicant';

	/**
	 * Reviewer role key.
	 *
	 * @var string
	 */
	public const REVIEWER = 'gp_reviewer';

	/**
	 * Program manager role key.
	 *
	 * @var string
	 */
	public const PROGRAM_MANAGER = 'gp_program_manager';

	/**
	 * Can start and submit applications.
	 *
	 * @var string
	 */
	public const CAP_SUBMIT = 'submit_gp_applications';

	/**
	 * Can score applications and leave internal notes.
	 *
	 * @var string
	 */
	public const CAP_REVIEW = 'review_gp_applications';

	/**
	 * Can approve or decline funding.
	 *
	 * @var string
	 */
	public const CAP_AWARD = 'award_gp_applications';

	/**
	 * WordPress core capabilities our roles use. Administrators already
	 * have these, so they must never be removed from them.
	 *
	 * @var string[]
	 */
	private const CORE_CAPS = array( 'read', 'upload_files' );

	/**
	 * Creates (or refreshes) every role, and gives administrators all capabilities.
	 *
	 * @return void
	 */
	public function add_roles(): void {
		foreach ( $this->get_roles() as $role => $data ) {
			// add_role() never updates an existing role, so remove it first.
			remove_role( $role );
			add_role( $role, $data['label'], array_fill_keys( $data['caps'], true ) );
		}

		$administrator = get_role( 'administrator' );

		if ( null !== $administrator ) {
			foreach ( $this->get_program_manager_caps() as $cap ) {
				$administrator->add_cap( $cap );
			}
		}
	}

	/**
	 * Removes every role and the administrator's extra capabilities.
	 * Used when the plugin is uninstalled.
	 *
	 * @return void
	 */
	public function remove_roles(): void {
		foreach ( array_keys( $this->get_roles() ) as $role ) {
			remove_role( $role );
		}

		$administrator = get_role( 'administrator' );

		if ( null !== $administrator ) {
			foreach ( $this->get_program_manager_caps() as $cap ) {
				// Only remove our own capabilities, never WordPress core ones.
				if ( in_array( $cap, self::CORE_CAPS, true ) ) {
					continue;
				}

				$administrator->remove_cap( $cap );
			}
		}
	}

	/**
	 * Every role with its label and capabilities.
	 *
	 * @return array<string, array{label: string, caps: string[]}>
	 */
	private function get_roles(): array {
		return array(
			self::APPLICANT       => array(
				'label' => __( 'Applicant', 'grant-portal' ),
				'caps'  => array( 'read', self::CAP_SUBMIT ),
			),
			self::REVIEWER        => array(
				'label' => __( 'Reviewer', 'grant-portal' ),
				'caps'  => array_merge( array( 'read', self::CAP_REVIEW ), $this->get_application_read_caps() ),
			),
			self::PROGRAM_MANAGER => array(
				'label' => __( 'Program Manager', 'grant-portal' ),
				'caps'  => $this->get_program_manager_caps(),
			),
		);
	}

	/**
	 * Everything a program manager can do.
	 *
	 * @return string[]
	 */
	private function get_program_manager_caps(): array {
		return array_merge(
			self::CORE_CAPS,
			array( self::CAP_REVIEW, self::CAP_AWARD ),
			$this->get_program_caps(),
			$this->get_application_read_caps(),
			array(
				'delete_gp_applications',
				'delete_others_gp_applications',
				'delete_private_gp_applications',
				'delete_published_gp_applications',
			)
		);
	}

	/**
	 * Full control over programs.
	 * Names follow WordPress's pattern for capability_type "gp_program".
	 *
	 * @return string[]
	 */
	private function get_program_caps(): array {
		return array(
			'edit_gp_programs',
			'edit_others_gp_programs',
			'edit_private_gp_programs',
			'edit_published_gp_programs',
			'publish_gp_programs',
			'read_private_gp_programs',
			'delete_gp_programs',
			'delete_others_gp_programs',
			'delete_private_gp_programs',
			'delete_published_gp_programs',
		);
	}

	/**
	 * Seeing every application in wp-admin.
	 *
	 * WordPress uses "edit" capabilities to show the admin list, so reviewers
	 * need them to open applications. Status changes, scores and awards are
	 * still limited by CAP_REVIEW and CAP_AWARD in later steps.
	 *
	 * @return string[]
	 */
	private function get_application_read_caps(): array {
		return array(
			'edit_gp_applications',
			'edit_others_gp_applications',
			'edit_private_gp_applications',
			'edit_published_gp_applications',
			'read_private_gp_applications',
		);
	}
}
